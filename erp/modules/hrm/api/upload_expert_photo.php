<?php
require __DIR__ . '/db.php';

hrm_require_method(array('POST'));

// Validasi file
if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
    hrm_fail(400, 'File tidak dikirim atau terjadi error upload.');
}

$file = $_FILES['photo'];
$maxSize = 2 * 1024 * 1024; // 2MB
$allowed = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');

// Cek ukuran
if ($file['size'] > $maxSize) {
    hrm_fail(413, 'Ukuran file terlalu besar. Maksimal 2MB.');
}

// Cek tipe MIME
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if (!in_array($mime, $allowed, true)) {
    hrm_fail(415, 'Format file tidak didukung. Gunakan JPEG, PNG, GIF, atau WebP.');
}

// Target folder
$uploadDir = __DIR__ . '/../../assets/images/experts';
if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0755, true)) {
        hrm_fail(500, 'Gagal membuat folder upload.');
    }
}

// Nama file original
$originalName = basename($file['name']);
$targetPath = $uploadDir . '/' . $originalName;

// Cek duplikat - skip jika sudah ada
if (file_exists($targetPath)) {
    // Return path tanpa upload ulang
    hrm_ok('File sudah ada. Gunakan file yang sudah ada.', array(
        'path' => 'modules/hrm/assets/images/experts/' . $originalName,
        'filename' => $originalName
    ));
    exit;
}

// Move file
if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    hrm_fail(500, 'Gagal menyimpan file ke server.');
}

// Chmod file
@chmod($targetPath, 0644);

hrm_ok('Foto expert berhasil diupload.', array(
    'path' => 'modules/hrm/assets/images/experts/' . $originalName,
    'filename' => $originalName
), 201);
