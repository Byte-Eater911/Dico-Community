<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../../../config/database.php';
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['role_name']) || !in_array($_SESSION['role_name'], ['Superadmin', 'Event Manager'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method harus POST']);
    exit;
}
$id = (int)($_POST['id'] ?? 0);
$decision = $_POST['decision'] ?? '';
$note = trim($_POST['note'] ?? '');
$userId = (int)$_SESSION['user_id'];
if ($id <= 0 || !in_array($decision, ['disetujui', 'ditolak'], true) || ($decision === 'ditolak' && $note === '')) {
    echo json_encode(['success' => false, 'message' => 'Data keputusan tidak valid; catatan wajib saat menolak']);
    exit;
}
mysqli_begin_transaction($koneksi);
$stmt = mysqli_prepare($koneksi, "SELECT id, registration_id, status FROM ticket_refunds WHERE id = ? LIMIT 1 FOR UPDATE");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$refund = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!$refund || $refund['status'] !== 'menunggu') {
    mysqli_rollback($koneksi);
    echo json_encode(['success' => false, 'message' => 'Pengajuan tidak ditemukan atau sudah diputuskan']);
    exit;
}
$stmt = mysqli_prepare($koneksi, "UPDATE ticket_refunds SET status = ?, admin_note = ?, decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'menunggu'");
mysqli_stmt_bind_param($stmt, 'siii', $decision, $note, $userId, $id);
$ok = mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) === 1;
mysqli_stmt_close($stmt);
if (!$ok) {
    mysqli_rollback($koneksi);
    echo json_encode(['success' => false, 'message' => 'Gagal menyimpan keputusan refund']);
    exit;
}
mysqli_commit($koneksi);
echo json_encode(['success' => true, 'message' => 'Keputusan refund tersimpan']);
