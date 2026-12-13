<?php
/**
 * DICO ERP - HRM Payroll API
 *
 * GET  ?action=periods                 daftar periode + ringkasan (periode draft dihitung ulang otomatis)
 * GET  ?action=detail&id=N             detail periode + rincian (periode draft dihitung ulang otomatis)
 * GET  ?action=accounts                akun aset & beban (untuk dialog pembayaran)
 * POST {action:"create", periode:"YYYY-MM", catatan}         buat periode draft + hitung rincian
 * POST {action:"sync", id}                                  hitung ulang periode draft (manual)
 * POST {action:"update_item", item_id, tunjangan, potongan_lain, keterangan}   (draft)
 * POST {action:"finalize", id}                              kunci periode (draft -> final)
 * POST {action:"reopen", id}                                buka kembali (final -> draft)
 * POST {action:"pay", id, tgl_bayar, akun_beban_id, akun_kas_id}   tandai dibayar + catat ke Finance
 * POST {action:"delete", id}                                hapus periode draft
 *
 * Komponen otomatis (lihat payroll_rules.php): gaji pokok dari Data Karyawan,
 * lembur / terlambat / tidak masuk dari Absensi, izin dari Pengajuan Cuti.
 * Hanya mode MySQL. Hanya untuk sesi login ERP dengan role Superadmin atau HRM.
 */
require __DIR__ . '/db.php';
require __DIR__ . '/payroll_rules.php';

$method = hrm_require_method(array('GET', 'POST'));
$PR_USER_ID = pr_require_staff();

/* ---------- Helper ---------- */

/** Angka uang dari input: >= 0, maksimal 2 desimal. Null bila tidak valid. */
function pr_money($v)
{
    if ($v === null || $v === '') {
        return 0.0;
    }
    if (is_int($v) || is_float($v)) {
        $v = (string) $v;
    }
    if (!is_string($v) || !preg_match('/^\d{1,10}(\.\d{1,2})?$/', trim($v))) {
        return null;
    }
    $f = (float) trim($v);
    return $f > PR_MAX_MONEY ? null : round($f, 2);
}

function pr_calc(array $it)
{
    $pendapatan = round((float) $it['gaji_pokok'] + (float) $it['tunjangan'] + (float) $it['lembur'], 2);
    $potongan = round((float) $it['potongan_terlambat'] + (float) $it['potongan_tidak_masuk'] + (float) $it['potongan_izin'] + (float) $it['potongan_lain'], 2);
    return array($pendapatan, $potongan, round($pendapatan - $potongan, 2));
}

function pr_period(PDO $pdo, $id, $forUpdate = false)
{
    $st = $pdo->prepare('SELECT * FROM hrm_payroll_periods WHERE id = ?' . ($forUpdate ? ' FOR UPDATE' : ''));
    $st->execute(array($id));
    $p = $st->fetch();
    if (!$p) {
        hrm_fail(404, 'Periode payroll tidak ditemukan.');
    }
    return $p;
}

function pr_require_status(array $p, $status, $msg)
{
    if ($p['status'] !== $status) {
        hrm_fail(409, $msg);
    }
}

function pr_period_out(array $p)
{
    return array(
        'id' => (int) $p['id'],
        'periode' => $p['periode'],
        'label' => pr_label($p['periode']),
        'tgl_mulai' => $p['tgl_mulai'],
        'tgl_selesai' => $p['tgl_selesai'],
        'hari_kerja' => (int) $p['hari_kerja'],
        'status' => $p['status'],
        'catatan' => (string) $p['catatan'],
        'tgl_bayar' => $p['tgl_bayar'],
        'fin_transaction_id' => $p['fin_transaction_id'] !== null ? (int) $p['fin_transaction_id'] : null,
        'finalized_at' => $p['finalized_at'],
        'paid_at' => $p['paid_at'],
        'created_at' => $p['created_at'],
        'updated_at' => $p['updated_at'],
        'jumlah_karyawan' => isset($p['jumlah_karyawan']) ? (int) $p['jumlah_karyawan'] : null,
        'total_bersih' => isset($p['total_bersih']) ? (float) $p['total_bersih'] : null,
    );
}

function pr_item_out(array $r)
{
    $out = array('id' => (int) $r['id'], 'employee_id' => $r['employee_id'] !== null ? (int) $r['employee_id'] : null);
    foreach (array('nik', 'nama_lengkap', 'departemen', 'jabatan', 'keterangan') as $k) {
        $out[$k] = (string) $r[$k];
    }
    foreach (array('gaji_pokok', 'tunjangan', 'lembur', 'potongan_terlambat', 'potongan_tidak_masuk', 'potongan_izin', 'potongan_lain', 'total_pendapatan', 'total_potongan', 'gaji_bersih') as $k) {
        $out[$k] = (float) $r[$k];
    }
    foreach (array('hari_lembur', 'hari_terlambat', 'hari_tidak_masuk', 'hari_izin') as $k) {
        $out[$k] = (int) $r[$k];
    }
    return $out;
}

/**
 * Hitung ulang rincian periode draft dari data terkini:
 *  - karyawan Aktif/Cuti yang belum ada -> ditambahkan; yang sudah Nonaktif/terhapus -> dikeluarkan;
 *  - nama, jabatan, gaji pokok -> dari Data Karyawan;
 *  - lembur, terlambat, tidak masuk -> dari Absensi; izin -> dari Pengajuan Cuti;
 *  - tunjangan, potongan lain & keterangan (isian manual) dipertahankan.
 */
function pr_sync(PDO $pdo, array $p)
{
    $emps = $pdo->query("SELECT id, nik, nama_lengkap, departemen, jabatan, gaji_pokok FROM hrm_employees WHERE status_aktif IN ('Aktif', 'Cuti') ORDER BY nama_lengkap")->fetchAll();
    $counts = pr_attendance_counts($pdo, $p['tgl_mulai'], $p['tgl_selesai']);

    $existing = array();
    $st = $pdo->prepare('SELECT * FROM hrm_payroll_items WHERE period_id = ?');
    $st->execute(array($p['id']));
    foreach ($st->fetchAll() as $r) {
        $existing[$r['employee_id'] === null ? 'x' . $r['id'] : (int) $r['employee_id']] = $r;
    }

    $cols = 'nik = ?, nama_lengkap = ?, departemen = ?, jabatan = ?, gaji_pokok = ?, hari_lembur = ?, lembur = ?, hari_terlambat = ?, potongan_terlambat = ?, '
        . 'hari_tidak_masuk = ?, potongan_tidak_masuk = ?, hari_izin = ?, potongan_izin = ?, total_pendapatan = ?, total_potongan = ?, gaji_bersih = ?';
    $upd = $pdo->prepare('UPDATE hrm_payroll_items SET ' . $cols . ', updated_at = NOW() WHERE id = ?');
    $ins = $pdo->prepare('INSERT INTO hrm_payroll_items SET period_id = ?, employee_id = ?, tunjangan = 0, potongan_lain = 0, keterangan = \'\', created_at = NOW(), ' . $cols);
    $del = $pdo->prepare('DELETE FROM hrm_payroll_items WHERE id = ?');

    $added = 0;
    $updated = 0;
    $removed = 0;
    $warnings = array();
    $blank = array('terlambat' => 0, 'tidak_masuk' => 0, 'lembur' => 0, 'izin' => 0);
    foreach ($emps as $e) {
        $eid = (int) $e['id'];
        $c = isset($counts[$eid]) ? $counts[$eid] : $blank;
        $amt = pr_attendance_amounts($c);
        $it = isset($existing[$eid]) ? $existing[$eid] : array('tunjangan' => 0, 'potongan_lain' => 0);
        $it['gaji_pokok'] = round((float) $e['gaji_pokok'], 2);
        $it = array_merge($it, $amt);
        list($pend, $pot, $net) = pr_calc($it);
        $vals = array($e['nik'], $e['nama_lengkap'], (string) $e['departemen'], $e['jabatan'], $it['gaji_pokok'],
            $c['lembur'], $amt['lembur'], $c['terlambat'], $amt['potongan_terlambat'],
            $c['tidak_masuk'], $amt['potongan_tidak_masuk'], $c['izin'], $amt['potongan_izin'], $pend, $pot, $net);
        if (isset($existing[$eid])) {
            $vals[] = $existing[$eid]['id'];
            $upd->execute($vals);
            unset($existing[$eid]);
            $updated++;
        } else {
            $ins->execute(array_merge(array($p['id'], $eid), $vals));
            $added++;
        }
        if ($it['gaji_pokok'] <= 0) {
            $warnings[] = $e['nama_lengkap'] . ': gaji pokok belum diisi di Data Karyawan.';
        }
        if ($net < 0) {
            $warnings[] = $e['nama_lengkap'] . ': potongan melebihi pendapatan (gaji bersih ' . number_format($net, 0, ',', '.') . ').';
        }
    }
    // Sisa: karyawan yang sudah Nonaktif atau terhapus -> keluarkan dari periode draft.
    foreach ($existing as $r) {
        $del->execute(array($r['id']));
        $removed++;
    }
    if ($added || $removed) {
        $pdo->prepare('UPDATE hrm_payroll_periods SET updated_at = NOW() WHERE id = ?')->execute(array($p['id']));
    }
    return array('added' => $added, 'updated' => $updated, 'removed' => $removed, 'warnings' => $warnings);
}

/** Hitung ulang satu periode bila masih draft (dalam transaksi). */
function pr_refresh_draft(PDO $pdo, $id)
{
    $pdo->beginTransaction();
    $p = pr_period($pdo, $id, true);
    $res = $p['status'] === 'draft' ? pr_sync($pdo, $p) : null;
    $pdo->commit();
    return $res;
}

function pr_detail(PDO $pdo, $id)
{
    $p = pr_period($pdo, $id);
    $st = $pdo->prepare('SELECT * FROM hrm_payroll_items WHERE period_id = ? ORDER BY nama_lengkap, id');
    $st->execute(array($id));
    $items = array_map('pr_item_out', $st->fetchAll());
    $sum = array('total_pendapatan' => 0.0, 'total_potongan' => 0.0, 'gaji_bersih' => 0.0);
    foreach ($items as $it) {
        foreach ($sum as $k => $v) {
            $sum[$k] = round($v + $it[$k], 2);
        }
    }
    $fin = null;
    if ($p['fin_transaction_id'] !== null) {
        $f = $pdo->prepare('SELECT id, kode_transaksi, tgl_transaksi FROM fin_transactions WHERE id = ?');
        $f->execute(array($p['fin_transaction_id']));
        $fin = $f->fetch() ?: null;
    }
    $out = pr_period_out($p);
    $out['jumlah_karyawan'] = count($items);
    $out['total_bersih'] = $sum['gaji_bersih'];
    return array('period' => $out, 'summary' => $sum, 'items' => $items, 'finance' => $fin, 'rules' => pr_rules());
}

/* ---------- GET ---------- */
if ($method === 'GET') {
    $action = isset($_GET['action']) ? (string) $_GET['action'] : 'periods';

    if ($action === 'periods') {
        $rows = pr_db(function (PDO $pdo) {
            foreach ($pdo->query("SELECT id FROM hrm_payroll_periods WHERE status = 'draft'")->fetchAll() as $d) {
                pr_refresh_draft($pdo, (int) $d['id']);
            }
            return $pdo->query('SELECT p.*, COUNT(i.id) AS jumlah_karyawan, COALESCE(SUM(i.gaji_bersih), 0) AS total_bersih '
                . 'FROM hrm_payroll_periods p LEFT JOIN hrm_payroll_items i ON i.period_id = p.id '
                . 'GROUP BY p.id ORDER BY p.periode DESC')->fetchAll();
        });
        hrm_ok('Daftar periode payroll.', array_map('pr_period_out', $rows), 200);
    }

    if ($action === 'detail') {
        $id = hrm_id(isset($_GET['id']) ? $_GET['id'] : null);
        if (!$id) {
            hrm_fail(400, 'ID periode tidak valid.');
        }
        hrm_ok('Detail periode payroll.', pr_db(function (PDO $pdo) use ($id) {
            $sync = pr_refresh_draft($pdo, $id);
            $d = pr_detail($pdo, $id);
            $d['warnings'] = $sync ? $sync['warnings'] : array();
            return $d;
        }));
    }

    if ($action === 'accounts') {
        $rows = pr_db(function (PDO $pdo) {
            return $pdo->query("SELECT id, kode_akun, nama_akun, tipe FROM fin_chart_of_accounts WHERE tipe IN ('aset', 'beban') ORDER BY kode_akun")->fetchAll();
        });
        hrm_ok('Daftar akun.', array_map(function ($r) {
            return array('id' => (int) $r['id'], 'kode_akun' => $r['kode_akun'], 'nama_akun' => $r['nama_akun'], 'tipe' => $r['tipe']);
        }, $rows));
    }

    hrm_fail(400, 'Action tidak dikenali.');
}

/* ---------- POST ---------- */
$in = hrm_json_body();
$action = isset($in['action']) ? (string) $in['action'] : '';

if ($action === 'create') {
    $periode = trim((string) (isset($in['periode']) ? $in['periode'] : ''));
    if (!pr_valid_month($periode)) {
        hrm_validation_fail(422, array('periode' => 'Periode harus berformat YYYY-MM, contoh 2026-12.'));
    }
    $catatan = trim((string) (isset($in['catatan']) ? $in['catatan'] : ''));
    if (hrm_len($catatan) > 255) {
        hrm_validation_fail(422, array('catatan' => 'Catatan maksimal 255 karakter.'));
    }
    $start = $periode . '-01';
    $end = date('Y-m-t', strtotime($start));
    $hk = count(pr_dates($start, $end, true));

    $res = pr_db(function (PDO $pdo) use ($periode, $start, $end, $hk, $catatan, $PR_USER_ID) {
        $dup = $pdo->prepare('SELECT id FROM hrm_payroll_periods WHERE periode = ?');
        $dup->execute(array($periode));
        if ($dup->fetch()) {
            hrm_fail(409, 'Periode ' . pr_label($periode) . ' sudah ada.');
        }
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO hrm_payroll_periods (periode, tgl_mulai, tgl_selesai, hari_kerja, status, catatan, created_by, created_at) VALUES (?, ?, ?, ?, \'draft\', ?, ?, NOW())')
            ->execute(array($periode, $start, $end, $hk, $catatan, $PR_USER_ID));
        $id = (int) $pdo->lastInsertId();
        $sync = pr_sync($pdo, pr_period($pdo, $id, true));
        $pdo->commit();
        return array('id' => $id, 'sync' => $sync);
    });
    hrm_ok('Periode ' . pr_label($periode) . ' dibuat dengan ' . $res['sync']['added'] . ' karyawan.', $res, 201);
}

$id = hrm_id(isset($in['id']) ? $in['id'] : null);

if ($action === 'sync') {
    if (!$id) {
        hrm_fail(400, 'ID periode tidak valid.');
    }
    $sync = pr_db(function (PDO $pdo) use ($id) {
        $pdo->beginTransaction();
        $p = pr_period($pdo, $id, true);
        pr_require_status($p, 'draft', 'Hanya periode berstatus draft yang dapat disinkronkan.');
        $r = pr_sync($pdo, $p);
        $pdo->commit();
        return $r;
    });
    hrm_ok('Perhitungan diperbarui: ' . $sync['added'] . ' ditambahkan, ' . $sync['updated'] . ' diperbarui, ' . $sync['removed'] . ' dikeluarkan.', $sync);
}

if ($action === 'update_item') {
    $itemId = hrm_id(isset($in['item_id']) ? $in['item_id'] : null);
    if (!$itemId) {
        hrm_fail(400, 'ID rincian tidak valid.');
    }
    $errors = array();
    $vals = array();
    // Lembur, terlambat, tidak masuk & izin dihitung otomatis; hanya isian manual ini yang bisa diubah.
    $labels = array('tunjangan' => 'Tunjangan', 'potongan_lain' => 'Potongan lain');
    foreach ($labels as $k => $label) {
        $v = pr_money(isset($in[$k]) ? $in[$k] : 0);
        if ($v === null) {
            $errors[$k] = $label . ' harus angka tidak negatif (maksimal 2 desimal).';
        }
        $vals[$k] = $v;
    }
    $ket = trim((string) (isset($in['keterangan']) ? $in['keterangan'] : ''));
    if (hrm_len($ket) > 255) {
        $errors['keterangan'] = 'Keterangan maksimal 255 karakter.';
    }
    if ($errors) {
        hrm_validation_fail(422, $errors);
    }
    $item = pr_db(function (PDO $pdo) use ($itemId, $vals, $ket) {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT i.*, p.status AS period_status FROM hrm_payroll_items i JOIN hrm_payroll_periods p ON p.id = i.period_id WHERE i.id = ? FOR UPDATE');
        $st->execute(array($itemId));
        $it = $st->fetch();
        if (!$it) {
            hrm_fail(404, 'Rincian gaji tidak ditemukan.');
        }
        if ($it['period_status'] !== 'draft') {
            hrm_fail(409, 'Periode sudah dikunci. Buka kembali periode untuk mengubah rincian.');
        }
        $it = array_merge($it, $vals);
        list($pend, $pot, $net) = pr_calc($it);
        if ($net < 0) {
            hrm_validation_fail(422, array('potongan_lain' => 'Total potongan melebihi total pendapatan.'));
        }
        if ($pend > PR_MAX_MONEY) {
            hrm_validation_fail(422, array('tunjangan' => 'Total pendapatan terlalu besar.'));
        }
        $pdo->prepare('UPDATE hrm_payroll_items SET tunjangan = ?, potongan_lain = ?, keterangan = ?, total_pendapatan = ?, total_potongan = ?, gaji_bersih = ?, updated_at = NOW() WHERE id = ?')
            ->execute(array($vals['tunjangan'], $vals['potongan_lain'], $ket, $pend, $pot, $net, $itemId));
        $st = $pdo->prepare('SELECT * FROM hrm_payroll_items WHERE id = ?');
        $st->execute(array($itemId));
        $row = $st->fetch();
        $pdo->commit();
        return pr_item_out($row);
    });
    hrm_ok('Rincian gaji ' . $item['nama_lengkap'] . ' disimpan.', $item);
}

if ($action === 'finalize') {
    if (!$id) {
        hrm_fail(400, 'ID periode tidak valid.');
    }
    pr_db(function (PDO $pdo) use ($id) {
        $pdo->beginTransaction();
        $p = pr_period($pdo, $id, true);
        pr_require_status($p, 'draft', 'Hanya periode draft yang dapat difinalisasi.');
        $st = $pdo->prepare('SELECT COUNT(*) AS n, SUM(gaji_bersih < 0) AS neg FROM hrm_payroll_items WHERE period_id = ?');
        $st->execute(array($id));
        $c = $st->fetch();
        if ((int) $c['n'] === 0) {
            hrm_fail(422, 'Periode belum memiliki rincian gaji. Sinkronkan data karyawan terlebih dahulu.');
        }
        if ((int) $c['neg'] > 0) {
            hrm_fail(422, 'Ada gaji bersih bernilai negatif. Periksa potongan sebelum finalisasi.');
        }
        $pdo->prepare("UPDATE hrm_payroll_periods SET status = 'final', finalized_at = NOW(), updated_at = NOW() WHERE id = ?")->execute(array($id));
        $pdo->commit();
    });
    hrm_ok('Periode difinalisasi. Rincian gaji kini terkunci.', array('id' => $id));
}

if ($action === 'reopen') {
    if (!$id) {
        hrm_fail(400, 'ID periode tidak valid.');
    }
    pr_db(function (PDO $pdo) use ($id) {
        $pdo->beginTransaction();
        $p = pr_period($pdo, $id, true);
        pr_require_status($p, 'final', 'Hanya periode final (belum dibayar) yang dapat dibuka kembali.');
        $pdo->prepare("UPDATE hrm_payroll_periods SET status = 'draft', finalized_at = NULL, updated_at = NOW() WHERE id = ?")->execute(array($id));
        $pdo->commit();
    });
    hrm_ok('Periode dibuka kembali menjadi draft.', array('id' => $id));
}

if ($action === 'pay') {
    if (!$id) {
        hrm_fail(400, 'ID periode tidak valid.');
    }
    $tgl = trim((string) (isset($in['tgl_bayar']) ? $in['tgl_bayar'] : ''));
    $beban = hrm_id(isset($in['akun_beban_id']) ? $in['akun_beban_id'] : null);
    $kas = hrm_id(isset($in['akun_kas_id']) ? $in['akun_kas_id'] : null);
    $errors = array();
    if (!hrm_valid_date($tgl)) {
        $errors['tgl_bayar'] = 'Tanggal bayar tidak valid.';
    }
    if (!$beban) {
        $errors['akun_beban_id'] = 'Pilih akun beban gaji.';
    }
    if (!$kas) {
        $errors['akun_kas_id'] = 'Pilih akun kas/bank.';
    }
    if ($errors) {
        hrm_validation_fail(422, $errors);
    }
    $res = pr_db(function (PDO $pdo) use ($id, $tgl, $beban, $kas, $PR_USER_ID) {
        $acc = $pdo->prepare('SELECT id, tipe FROM fin_chart_of_accounts WHERE id IN (?, ?)');
        $acc->execute(array($beban, $kas));
        $types = array();
        foreach ($acc->fetchAll() as $a) {
            $types[(int) $a['id']] = $a['tipe'];
        }
        if (!isset($types[$beban]) || $types[$beban] !== 'beban') {
            hrm_validation_fail(422, array('akun_beban_id' => 'Akun beban tidak ditemukan atau bukan bertipe beban.'));
        }
        if (!isset($types[$kas]) || $types[$kas] !== 'aset') {
            hrm_validation_fail(422, array('akun_kas_id' => 'Akun kas/bank tidak ditemukan atau bukan bertipe aset.'));
        }

        $pdo->beginTransaction();
        $p = pr_period($pdo, $id, true);
        if ($p['status'] === 'dibayar') {
            hrm_fail(409, 'Periode ini sudah ditandai dibayar.');
        }
        pr_require_status($p, 'final', 'Finalisasi periode terlebih dahulu sebelum menandai dibayar.');
        $st = $pdo->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(gaji_bersih), 0) AS total FROM hrm_payroll_items WHERE period_id = ?');
        $st->execute(array($id));
        $s = $st->fetch();
        $total = round((float) $s['total'], 2);
        if ($total <= 0) {
            hrm_fail(422, 'Total gaji bersih nol. Tidak ada yang perlu dibayar.');
        }

        $kode = 'PAY-' . str_replace('-', '', $p['periode']) . '-' . strtoupper(bin2hex(random_bytes(3)));
        $desc = 'Pembayaran gaji periode ' . pr_label($p['periode']) . ' (' . (int) $s['n'] . ' karyawan)';
        $pdo->prepare("INSERT INTO fin_transactions (kode_transaksi, tgl_transaksi, deskripsi, sumber_modul, referensi_id, created_by) VALUES (?, ?, ?, 'hrm_payroll', ?, ?)")
            ->execute(array($kode, $tgl, $desc, $id, $PR_USER_ID));
        $tid = (int) $pdo->lastInsertId();
        $je = $pdo->prepare('INSERT INTO fin_journal_entries (transaction_id, account_id, tipe, nominal) VALUES (?, ?, ?, ?)');
        $je->execute(array($tid, $beban, 'debit', $total));
        $je->execute(array($tid, $kas, 'kredit', $total));
        $pdo->prepare("UPDATE hrm_payroll_periods SET status = 'dibayar', tgl_bayar = ?, fin_transaction_id = ?, paid_at = NOW(), updated_at = NOW() WHERE id = ?")
            ->execute(array($tgl, $tid, $id));
        $pdo->commit();
        return array('id' => $id, 'fin_transaction_id' => $tid, 'kode_transaksi' => $kode, 'total' => $total);
    });
    hrm_ok('Gaji ditandai dibayar dan tercatat di Finance (' . $res['kode_transaksi'] . ').', $res);
}

if ($action === 'delete') {
    if (!$id) {
        hrm_fail(400, 'ID periode tidak valid.');
    }
    pr_db(function (PDO $pdo) use ($id) {
        $pdo->beginTransaction();
        $p = pr_period($pdo, $id, true);
        pr_require_status($p, 'draft', 'Hanya periode draft yang dapat dihapus.');
        $pdo->prepare('DELETE FROM hrm_payroll_periods WHERE id = ?')->execute(array($id));
        $pdo->commit();
    });
    hrm_ok('Periode draft dihapus.', array('id' => $id));
}

hrm_fail(400, 'Action tidak dikenali.');
