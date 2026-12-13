<?php
/**
 * DICO ERP - HRM Payroll & Absensi: aturan bersama.
 * Dipakai oleh manage_payroll.php dan manage_attendance.php (bukan endpoint).
 *
 * ATURAN GAJI (ubah angka di sini bila kebijakan berubah):
 *   - Terlambat            : potong Rp30.000 per hari terlambat
 *   - Lembur               : tambah Rp30.000 per hari lembur
 *   - Tidak masuk          : potong Rp60.000 per hari (tanpa izin)
 *   - Izin (disetujui)     : potong Rp60.000 per hari kerja izin (sama dengan tidak masuk)
 *   - Cuti Sakit/Tahunan yang disetujui tidak dipotong.
 *   - Tanggal tanpa catatan absensi dianggap hadir.
 */
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

const PR_TARIF_TERLAMBAT = 30000;
const PR_TARIF_LEMBUR = 30000;
const PR_TARIF_TIDAK_MASUK = 60000;
const PR_MAX_MONEY = 9999999999.99;
const PR_MONTHS = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');

function pr_rules()
{
    return array('terlambat' => PR_TARIF_TERLAMBAT, 'lembur' => PR_TARIF_LEMBUR, 'tidak_masuk' => PR_TARIF_TIDAK_MASUK, 'izin' => PR_TARIF_TIDAK_MASUK);
}

/** Wajib login ERP sebagai Superadmin / HRM. Mengembalikan user_id. */
function pr_require_staff()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['user_id']) || empty($_SESSION['is_staff'])) {
        hrm_fail(401, 'Sesi login tidak ditemukan. Silakan login kembali.');
    }
    $role = isset($_SESSION['role_name']) ? (string) $_SESSION['role_name'] : '';
    if (!in_array($role, array('Superadmin', 'HRM'), true)) {
        hrm_fail(403, 'Akses ditolak. Fitur ini hanya untuk HRM dan Superadmin.');
    }
    $uid = (int) $_SESSION['user_id'];
    session_write_close(); // sesi hanya dibaca; jangan kunci request lain
    if (hrm_config()['mode'] !== 'mysql') {
        hrm_fail(501, 'Fitur ini hanya tersedia pada mode MySQL (atur mode "mysql" di api/db.local.php).');
    }
    return $uid;
}

/** Jalankan fungsi DB; ubah error "tabel/kolom belum ada" menjadi pesan yang jelas. */
function pr_db(callable $fn)
{
    try {
        return $fn(hrm_get_pdo());
    } catch (PDOException $e) {
        $pdo = hrm_get_pdo();
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (in_array($e->getCode(), array('42S02', '42S22'), true)) {
            error_log('[HRM PAYROLL] Skema belum lengkap: ' . $e->getMessage());
            hrm_fail(500, 'Tabel payroll/absensi belum ada. Import database/dico_community.sql (bagian "HRM Payroll & Absensi") ke database dico_community.');
        }
        throw $e;
    }
}

function pr_label($periode)
{
    return PR_MONTHS[(int) substr($periode, 5, 2)] . ' ' . (int) substr($periode, 0, 4);
}

function pr_valid_month($m)
{
    return is_string($m) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $m, $x) && (int) $x[1] >= 2000 && (int) $x[1] <= 2100;
}

/** Daftar tanggal (Y-m-d) dari $start s.d. $end; $weekdaysOnly = hanya Senin-Jumat. */
function pr_dates($start, $end, $weekdaysOnly)
{
    $out = array();
    $d = new DateTime($start);
    $e = new DateTime($end);
    while ($d <= $e) {
        if (!$weekdaysOnly || (int) $d->format('N') <= 5) {
            $out[] = $d->format('Y-m-d');
        }
        $d->modify('+1 day');
    }
    return $out;
}

/**
 * Cuti disetujui per karyawan dalam rentang tanggal.
 * Mengembalikan [employee_id => [tanggal => 'izin'|'sakit'|'tahunan']].
 * Izin & tahunan hanya hari kerja (sesuai aturan manage_leaves.php); sakit semua hari.
 */
function pr_leave_map(PDO $pdo, $start, $end)
{
    $st = $pdo->prepare("SELECT employee_id, tipe_cuti, tgl_mulai, tgl_selesai FROM hrm_leaves WHERE status = 'disetujui' AND tgl_mulai <= ? AND tgl_selesai >= ?");
    $st->execute(array($end, $start));
    $map = array();
    foreach ($st->fetchAll() as $l) {
        $a = max($l['tgl_mulai'], $start);
        $b = min($l['tgl_selesai'], $end);
        foreach (pr_dates($a, $b, $l['tipe_cuti'] !== 'sakit') as $d) {
            $eid = (int) $l['employee_id'];
            // Bila tumpang tindih, izin (dipotong) diutamakan agar tidak ada potongan yang hilang.
            if (!isset($map[$eid][$d]) || $l['tipe_cuti'] === 'izin') {
                $map[$eid][$d] = $l['tipe_cuti'];
            }
        }
    }
    return $map;
}

/**
 * Hitung rekap absensi + cuti per karyawan pada rentang tanggal.
 * Mengembalikan [employee_id => [hadir, terlambat, tidak_masuk, lembur, izin, cuti_lain, dicatat]].
 *  - Tanggal yang tertutup cuti disetujui: catatan absensi diabaikan (cuti yang berlaku)
 *  - tidak_masuk : status "tidak masuk"
 *  - izin        : hari kerja cuti Izin disetujui (dipotong sama seperti tidak masuk)
 *  - cuti_lain   : hari cuti Sakit/Tahunan disetujui (tidak dipotong)
 */
function pr_attendance_counts(PDO $pdo, $start, $end)
{
    $leaves = pr_leave_map($pdo, $start, $end);
    $blank = array('hadir' => 0, 'terlambat' => 0, 'tidak_masuk' => 0, 'lembur' => 0, 'izin' => 0, 'cuti_lain' => 0, 'dicatat' => 0);
    $out = array();
    foreach ($leaves as $eid => $days) {
        $out[$eid] = $blank;
        foreach ($days as $type) {
            $out[$eid][$type === 'izin' ? 'izin' : 'cuti_lain']++;
        }
    }
    $st = $pdo->prepare('SELECT employee_id, tanggal, status, lembur FROM hrm_attendance WHERE tanggal BETWEEN ? AND ?');
    $st->execute(array($start, $end));
    foreach ($st->fetchAll() as $r) {
        $eid = (int) $r['employee_id'];
        if (!isset($out[$eid])) {
            $out[$eid] = $blank;
        }
        if (isset($leaves[$eid][$r['tanggal']])) {
            continue; // hari cuti disetujui: yang berlaku cutinya, catatan absensi diabaikan
        }
        $out[$eid]['dicatat']++;
        if ($r['status'] === 'tidak_masuk') {
            $out[$eid]['tidak_masuk']++;
        } elseif ($r['status'] === 'terlambat') {
            $out[$eid]['terlambat']++;
        } else {
            $out[$eid]['hadir']++;
        }
        if ((int) $r['lembur'] === 1 && $r['status'] !== 'tidak_masuk') {
            $out[$eid]['lembur']++;
        }
    }
    return $out;
}

/** Nominal tambahan/potongan dari rekap absensi. */
function pr_attendance_amounts(array $c)
{
    return array(
        'lembur' => round($c['lembur'] * PR_TARIF_LEMBUR, 2),
        'potongan_terlambat' => round($c['terlambat'] * PR_TARIF_TERLAMBAT, 2),
        'potongan_tidak_masuk' => round($c['tidak_masuk'] * PR_TARIF_TIDAK_MASUK, 2),
        'potongan_izin' => round($c['izin'] * PR_TARIF_TIDAK_MASUK, 2),
    );
}

/** Periode payroll yang sudah dikunci (final/dibayar) dan mencakup tanggal ini, atau null. */
function pr_locked_period_for(PDO $pdo, $date)
{
    $st = $pdo->prepare("SELECT id, periode, status FROM hrm_payroll_periods WHERE status IN ('final', 'dibayar') AND tgl_mulai <= ? AND tgl_selesai >= ? LIMIT 1");
    $st->execute(array($date, $date));
    return $st->fetch() ?: null;
}
