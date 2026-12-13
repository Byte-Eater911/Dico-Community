<?php
require_once __DIR__ . '/config/database.php';
$r = mysqli_query($koneksi, 'SELECT id, workshop_id, customer_id, nama_peserta, email_peserta, status_pembayaran, total_bayar, payment_proof FROM event_registrations');
$rows = [];
while ($row = mysqli_fetch_assoc($r)) {
    $rows[] = $row;
}
echo json_encode($rows, JSON_PRETTY_PRINT);
