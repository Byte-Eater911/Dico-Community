<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../../../config/database.php';
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['role_name']) || !in_array($_SESSION['role_name'], ['Superadmin', 'Event Manager'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
    exit;
}
$sql = "SELECT tr.*, er.nama_peserta, er.email_peserta, er.total_bayar, er.workshop_id, w.judul AS workshop_judul
        FROM ticket_refunds tr
        JOIN event_registrations er ON er.id = tr.registration_id
        JOIN workshops w ON w.id = er.workshop_id
        ORDER BY FIELD(tr.status, 'menunggu', 'disetujui', 'ditolak'), tr.requested_at DESC";
$res = mysqli_query($koneksi, $sql);
if (!$res) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal memuat pengajuan refund']);
    exit;
}
$rows = [];
while ($row = mysqli_fetch_assoc($res)) $rows[] = $row;
echo json_encode(['success' => true, 'data' => $rows], JSON_UNESCAPED_UNICODE);
