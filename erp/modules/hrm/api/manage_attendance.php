<?php
/**
 * DICO ERP - HRM Absensi API
 *
 * GET  ?action=day&date=YYYY-MM-DD       daftar karyawan + absensi & cuti pada tanggal itu
 * GET  ?action=recap&month=YYYY-MM       rekap bulanan per karyawan + estimasi nominal
 * POST {action:"save_day", date, rows:[{employee_id, status, lembur, keterangan}]}
 *      status: "hadir" | "terlambat" | "tidak_masuk" | "" (kosong = hapus catatan, dianggap hadir)
 *
 * Tanggal yang sudah masuk periode payroll final/dibayar tidak dapat diubah.
 * Hanya mode MySQL. Hanya untuk sesi login ERP dengan role Superadmin atau HRM.
 */
require __DIR__ . '/db.php';
require __DIR__ . '/payroll_rules.php';

$method = hrm_require_method(array('GET', 'POST'));
$USER_ID = pr_require_staff();

const AT_STATUSES = array('hadir', 'terlambat', 'tidak_masuk');
const AT_LEAVE_LABEL = array('izin' => 'Izin', 'sakit' => 'Sakit', 'tahunan' => 'Cuti Tahunan');

function at_valid_date($d)
{
    return is_string($d) && hrm_valid_date($d) && (int) substr($d, 0, 4) >= 2000 && (int) substr($d, 0, 4) <= 2100;
}

if ($method === 'GET') {
    $action = isset($_GET['action']) ? (string) $_GET['action'] : 'day';

    if ($action === 'day') {
        $date = isset($_GET['date']) ? (string) $_GET['date'] : date('Y-m-d');
        if (!at_valid_date($date)) {
            hrm_fail(400, 'Tanggal tidak valid.');
        }
        $data = pr_db(function (PDO $pdo) use ($date) {
            // Karyawan aktif + siapa pun yang sudah punya catatan pada tanggal ini.
            $st = $pdo->prepare("SELECT e.id, e.nik, e.nama_lengkap, e.jabatan, e.departemen, e.status_aktif, a.status, a.lembur, a.keterangan, a.updated_at, a.created_at "
                . "FROM hrm_employees e LEFT JOIN hrm_attendance a ON a.employee_id = e.id AND a.tanggal = ? "
                . "WHERE e.status_aktif IN ('Aktif', 'Cuti') OR a.id IS NOT NULL ORDER BY e.nama_lengkap");
            $st->execute(array($date));
            $leaves = pr_leave_map($pdo, $date, $date);
            $rows = array();
            foreach ($st->fetchAll() as $r) {
                $eid = (int) $r['id'];
                $lv = isset($leaves[$eid][$date]) ? $leaves[$eid][$date] : null;
                $rows[] = array(
                    'employee_id' => $eid, 'nik' => $r['nik'], 'nama_lengkap' => $r['nama_lengkap'],
                    'jabatan' => (string) $r['jabatan'], 'departemen' => (string) $r['departemen'], 'status_karyawan' => $r['status_aktif'],
                    'status' => $r['status'] !== null ? $r['status'] : '',
                    'lembur' => (int) $r['lembur'] === 1,
                    'keterangan' => (string) $r['keterangan'],
                    'cuti' => $lv, 'cuti_label' => $lv ? AT_LEAVE_LABEL[$lv] : null,
                );
            }
            $lock = pr_locked_period_for($pdo, $date);
            return array(
                'date' => $date,
                'weekday' => (int) date('N', strtotime($date)),
                'locked' => $lock ? array('periode' => pr_label($lock['periode']), 'status' => $lock['status']) : null,
                'rules' => pr_rules(),
                'rows' => $rows,
            );
        });
        hrm_ok('Absensi tanggal ' . $date . '.', $data);
    }

    if ($action === 'recap') {
        $month = isset($_GET['month']) ? (string) $_GET['month'] : date('Y-m');
        if (!pr_valid_month($month)) {
            hrm_fail(400, 'Bulan tidak valid (format YYYY-MM).');
        }
        $start = $month . '-01';
        $end = date('Y-m-t', strtotime($start));
        $data = pr_db(function (PDO $pdo) use ($month, $start, $end) {
            $counts = pr_attendance_counts($pdo, $start, $end);
            $emps = $pdo->query("SELECT id, nik, nama_lengkap, jabatan, status_aktif FROM hrm_employees ORDER BY nama_lengkap")->fetchAll();
            $rows = array();
            $tot = array('lembur' => 0.0, 'potongan' => 0.0);
            foreach ($emps as $e) {
                $eid = (int) $e['id'];
                if (!isset($counts[$eid]) && !in_array($e['status_aktif'], array('Aktif', 'Cuti'), true)) {
                    continue; // nonaktif tanpa data bulan ini
                }
                $c = isset($counts[$eid]) ? $counts[$eid] : array('hadir' => 0, 'terlambat' => 0, 'tidak_masuk' => 0, 'lembur' => 0, 'izin' => 0, 'cuti_lain' => 0, 'dicatat' => 0);
                $amt = pr_attendance_amounts($c);
                $potongan = round($amt['potongan_terlambat'] + $amt['potongan_tidak_masuk'] + $amt['potongan_izin'], 2);
                $tot['lembur'] += $amt['lembur'];
                $tot['potongan'] += $potongan;
                $rows[] = array_merge(array('employee_id' => $eid, 'nik' => $e['nik'], 'nama_lengkap' => $e['nama_lengkap'], 'jabatan' => (string) $e['jabatan'], 'status_karyawan' => $e['status_aktif']),
                    $c, array('nominal_lembur' => $amt['lembur'], 'nominal_potongan' => $potongan));
            }
            $pp = $pdo->prepare('SELECT id, status FROM hrm_payroll_periods WHERE periode = ?');
            $pp->execute(array($month));
            $period = $pp->fetch() ?: null;
            return array(
                'month' => $month, 'label' => pr_label($month), 'tgl_mulai' => $start, 'tgl_selesai' => $end,
                'hari_kerja' => count(pr_dates($start, $end, true)),
                'rules' => pr_rules(), 'rows' => $rows,
                'total' => array('lembur' => round($tot['lembur'], 2), 'potongan' => round($tot['potongan'], 2)),
                'payroll' => $period ? array('id' => (int) $period['id'], 'status' => $period['status']) : null,
            );
        });
        hrm_ok('Rekap absensi ' . pr_label($month) . '.', $data);
    }

    hrm_fail(400, 'Action tidak dikenali.');
}

/* ---------- POST ---------- */
$in = hrm_json_body();
$action = isset($in['action']) ? (string) $in['action'] : '';

if ($action === 'save_day') {
    $date = isset($in['date']) ? (string) $in['date'] : '';
    if (!at_valid_date($date)) {
        hrm_validation_fail(422, array('date' => 'Tanggal tidak valid.'));
    }
    $rows = isset($in['rows']) && is_array($in['rows']) ? $in['rows'] : null;
    if ($rows === null || count($rows) > 1000) {
        hrm_fail(400, 'Data absensi tidak valid.');
    }
    $clean = array();
    $errors = array();
    foreach ($rows as $i => $r) {
        $eid = is_array($r) ? hrm_id(isset($r['employee_id']) ? $r['employee_id'] : null) : 0;
        if (!$eid) {
            $errors['rows.' . $i] = 'Karyawan tidak valid.';
            continue;
        }
        $status = isset($r['status']) ? (string) $r['status'] : '';
        if ($status !== '' && !in_array($status, AT_STATUSES, true)) {
            $errors['rows.' . $i] = 'Status kehadiran tidak valid.';
            continue;
        }
        $lembur = !empty($r['lembur']) && $r['lembur'] !== 'false' ? 1 : 0;
        if ($lembur && $status === 'tidak_masuk') {
            $errors['rows.' . $i] = 'Karyawan yang tidak masuk tidak dapat dicatat lembur.';
            continue;
        }
        if ($lembur && $status === '') {
            $status = 'hadir'; // lembur berarti hadir
        }
        $ket = trim((string) (isset($r['keterangan']) ? $r['keterangan'] : ''));
        if (hrm_len($ket) > 255) {
            $errors['rows.' . $i] = 'Keterangan maksimal 255 karakter.';
            continue;
        }
        $clean[$eid] = array('status' => $status, 'lembur' => $lembur, 'keterangan' => $ket);
    }
    if ($errors) {
        hrm_validation_fail(422, $errors);
    }

    $res = pr_db(function (PDO $pdo) use ($date, $clean, $USER_ID) {
        $pdo->beginTransaction();
        $lock = pr_locked_period_for($pdo, $date);
        if ($lock) {
            hrm_fail(409, 'Absensi tanggal ini sudah masuk payroll ' . pr_label($lock['periode']) . ' yang berstatus ' . $lock['status'] . '. Buka kembali periode payroll tersebut untuk mengubahnya.');
        }
        $leaves = pr_leave_map($pdo, $date, $date);
        foreach ($clean as $eid => $r) {
            if ($r['status'] !== '' && isset($leaves[$eid][$date])) {
                $nm = $pdo->prepare('SELECT nama_lengkap FROM hrm_employees WHERE id = ?');
                $nm->execute(array($eid));
                hrm_fail(422, $nm->fetchColumn() . ' sedang ' . AT_LEAVE_LABEL[$leaves[$eid][$date]] . ' (disetujui) pada tanggal ini, jadi absensinya tidak perlu dicatat.');
            }
        }
        if ($clean) {
            $ids = array_keys($clean);
            $chk = $pdo->prepare('SELECT id FROM hrm_employees WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $chk->execute($ids);
            $found = array_map('intval', $chk->fetchAll(PDO::FETCH_COLUMN));
            if (count($found) !== count($ids)) {
                hrm_fail(422, 'Sebagian karyawan tidak ditemukan. Muat ulang halaman.');
            }
        }
        $up = $pdo->prepare('INSERT INTO hrm_attendance (employee_id, tanggal, status, lembur, keterangan, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW()) '
            . 'ON DUPLICATE KEY UPDATE status = VALUES(status), lembur = VALUES(lembur), keterangan = VALUES(keterangan), updated_at = NOW()');
        $del = $pdo->prepare('DELETE FROM hrm_attendance WHERE employee_id = ? AND tanggal = ?');
        $saved = 0;
        $cleared = 0;
        foreach ($clean as $eid => $r) {
            if ($r['status'] === '') {
                $del->execute(array($eid, $date));
                $cleared += $del->rowCount();
            } else {
                $up->execute(array($eid, $date, $r['status'], $r['lembur'], $r['keterangan'], $USER_ID));
                $saved++;
            }
        }
        $pdo->commit();
        return array('saved' => $saved, 'cleared' => $cleared);
    });
    hrm_ok('Absensi ' . $date . ' disimpan (' . $res['saved'] . ' karyawan).', $res);
}

hrm_fail(400, 'Action tidak dikenali.');
