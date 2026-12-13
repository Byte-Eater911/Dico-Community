<?php
require_once __DIR__ . '/config/database.php';
$sqls = [
    "ALTER TABLE event_registrations ADD COLUMN IF NOT EXISTS payment_proof VARCHAR(255) NULL AFTER total_bayar",
    "ALTER TABLE event_registrations ADD COLUMN IF NOT EXISTS customer_id INT NULL AFTER workshop_id",
    "CREATE INDEX IF NOT EXISTS idx_er_customer ON event_registrations(customer_id)",
];
foreach ($sqls as $sql) {
    $r = mysqli_query($koneksi, $sql);
    echo $r ? "OK: $sql\n" : "ERR: ".mysqli_error($koneksi)."\n";
}
