<?php
require_once __DIR__ . '/config/database.php';
$sqls = [
    "ALTER TABLE event_registrations ADD COLUMN IF NOT EXISTS instansi VARCHAR(255) NULL AFTER no_hp",
    "ALTER TABLE event_registrations ADD COLUMN IF NOT EXISTS jenis_pendaftar VARCHAR(100) NULL AFTER instansi",
];
foreach ($sqls as $sql) {
    $r = mysqli_query($koneksi, $sql);
    echo $r ? "OK: $sql\n" : "ERR: ".mysqli_error($koneksi)."\n";
}
