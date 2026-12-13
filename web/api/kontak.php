<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method harus POST']);
    exit;
}

$nama = trim($_POST['nama'] ?? '');
$email = trim($_POST['email'] ?? '');
$telepon = trim($_POST['telepon'] ?? '');
$subjek = trim($_POST['subjek'] ?? '');
$pesan = trim($_POST['pesan'] ?? '');
$tipe_kontak = trim($_POST['tipe_kontak'] ?? '');

// Debug log
error_log("DEBUG kontak.php: nama=$nama, email=$email, telepon=$telepon, tipe_kontak=$tipe_kontak");


// Compatibility fallback for cached/older frontend versions that omit tipe_kontak.
if ($tipe_kontak === '') {
    $tipe_kontak = $email !== '' ? 'email' : ($telepon !== '' ? 'whatsapp' : '');
}

$missing = [];
if ($nama === '') $missing[] = 'nama';
if ($subjek === '') $missing[] = 'keperluan';
if ($pesan === '') $missing[] = 'pesan';
if ($tipe_kontak === '') $missing[] = 'tipe kontak';
if ($missing) {
    echo json_encode(['success' => false, 'message' => 'Field wajib belum diisi: ' . implode(', ', $missing)]);
    exit;
}

if (mb_strlen($nama) < 3 || mb_strlen($pesan) < 10) {
    echo json_encode(['success' => false, 'message' => 'Nama minimal 3 karakter, pesan minimal 10 karakter']);
    exit;
}

// Validasi tipe kontak dan data terkait
if ($tipe_kontak === 'email') {
    if (!$email) {
        echo json_encode(['success' => false, 'message' => 'Email wajib diisi']);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Format email tidak valid']);
        exit;
    }
    $contact_data = $email;
} elseif ($tipe_kontak === 'whatsapp') {
    if (!$telepon) {
        echo json_encode(['success' => false, 'message' => 'Nomor WhatsApp wajib diisi']);
        exit;
    }
    if (!preg_match('/^(\+62|0)[0-9]{8,15}$/', preg_replace('/\s/', '', $telepon))) {
        echo json_encode(['success' => false, 'message' => 'Format nomor WhatsApp tidak valid']);
        exit;
    }
    $contact_data = $telepon;
} else {
    echo json_encode(['success' => false, 'message' => 'Tipe kontak tidak valid']);
    exit;
}

if (!$koneksi) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database tidak terhubung']);
    exit;
}

mysqli_begin_transaction($koneksi);

// Cari atau buat customer
$search_col = ($tipe_kontak === 'email') ? 'email' : 'no_hp';
$stmt = mysqli_prepare($koneksi, "SELECT id FROM crm_customers WHERE $search_col = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 's', $contact_data);
mysqli_stmt_execute($stmt);
$customer = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$customerId = null;
if ($customer) {
    $customerId = $customer['id'];
    error_log("DEBUG: Found existing customer ID=$customerId, tipe=$tipe_kontak");
    // Update kolom yang sesuai dengan tipe kontak
    if ($tipe_kontak === 'whatsapp') {
        $placeholderEmail = '-';
        $updateStmt = mysqli_prepare($koneksi, "UPDATE crm_customers SET email = ?, no_hp = ? WHERE id = ?");
        mysqli_stmt_bind_param($updateStmt, 'ssi', $placeholderEmail, $telepon, $customerId);
        $updateResult = mysqli_stmt_execute($updateStmt);
        if (!$updateResult) {
            mysqli_rollback($koneksi);
            mysqli_stmt_close($updateStmt);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Gagal memperbarui kontak customer']);
            exit;
        }
        mysqli_stmt_close($updateStmt);
    } elseif ($tipe_kontak === 'email') {
        $placeholderPhone = '-';
        $updateStmt = mysqli_prepare($koneksi, "UPDATE crm_customers SET email = ?, no_hp = ? WHERE id = ?");
        mysqli_stmt_bind_param($updateStmt, 'ssi', $email, $placeholderPhone, $customerId);
        $updateResult = mysqli_stmt_execute($updateStmt);
        if (!$updateResult) {
            mysqli_rollback($koneksi);
            mysqli_stmt_close($updateStmt);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Gagal memperbarui kontak customer']);
            exit;
        }
        mysqli_stmt_close($updateStmt);
    }
} else {
    error_log("DEBUG: Creating new customer, tipe=$tipe_kontak");
    $customerEmail = $tipe_kontak === 'email' ? $email : '-';
    $customerPhone = $tipe_kontak === 'whatsapp' ? $telepon : '-';
    error_log("DEBUG: New customer - email=$customerEmail, phone=$customerPhone");
    $stmt = mysqli_prepare($koneksi, "INSERT INTO crm_customers (nama, email, no_hp, password_hash, created_at) VALUES (?, ?, ?, ?, NOW())");
    $passwordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    mysqli_stmt_bind_param($stmt, 'ssss', $nama, $customerEmail, $customerPhone, $passwordHash);
    if (!mysqli_stmt_execute($stmt)) {
        mysqli_rollback($koneksi);
        mysqli_stmt_close($stmt);
        mysqli_rollback($koneksi);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Gagal menyimpan data customer']);
        exit;
    }
    $customerId = mysqli_insert_id($koneksi);
    mysqli_stmt_close($stmt);
}

$catatan = $pesan;
$userId = 1;

$stmt = mysqli_prepare($koneksi, "INSERT INTO crm_interactions (customer_id, user_id, tipe_kontak, catatan, tgl_interaksi) VALUES (?, ?, ?, ?, NOW())");
mysqli_stmt_bind_param($stmt, 'iiss', $customerId, $userId, $tipe_kontak, $catatan);

if (!mysqli_stmt_execute($stmt)) {
    mysqli_rollback($koneksi);
    mysqli_stmt_close($stmt);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal menyimpan pesan ke database']);
    exit;
}

mysqli_commit($koneksi);
mysqli_stmt_close($stmt);

echo json_encode([
    'success' => true,
    'message' => 'Pesan anda berhasil tersimpan. Tim DICO akan segera menghubungi anda melalui email atau WhatsApp dalam 1x24 jam.'
]);
