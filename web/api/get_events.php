<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';

if (!$koneksi) {
    echo json_encode(['success' => false, 'message' => 'Database tidak terhubung']);
    exit;
}

$sql = "SELECT w.*, c.nama_kategori,
               COALESCE(rc.registered_count, 0) AS registered_count
        FROM workshops w
        LEFT JOIN workshop_categories c ON w.category_id = c.id
        LEFT JOIN (
            SELECT er.workshop_id, COUNT(*) AS registered_count
            FROM event_registrations er
            LEFT JOIN ticket_refunds tr ON tr.registration_id = er.id AND tr.status = 'disetujui'
            WHERE er.status_pembayaran IN ('berhasil', 'menunggu') AND tr.id IS NULL
            GROUP BY er.workshop_id
        ) rc ON rc.workshop_id = w.id
        WHERE w.status != 'draft'
        ORDER BY w.tgl_mulai DESC";

$result = mysqli_query($koneksi, $sql);

if (!$result) {
    echo json_encode(['success' => false, 'message' => mysqli_error($koneksi)]);
    exit;
}

$events = [];

while ($row = mysqli_fetch_assoc($result)) {
    $tglMulai = new DateTime($row['tgl_mulai']);
    $tglSelesai = new DateTime($row['tgl_selesai']);
    
    $lokasi = $row['lokasi'] ?? '';
    $isOnline = (bool)preg_match('/(online|zoom|gmeet|google meet|youtube)/i', $lokasi);

    if (!empty($row['gambar_url'])) {
        $filename = basename($row['gambar_url']);
 HEAD
        $poster = 'assets/uploads/events/' . $filename;

        $poster = '../assets/uploads/events/' . $filename;
 1e7a021 (fix mobile layout & event poster)
    } else {
        $poster = 'assets/images/poster-workshop.png';
    }

    $events[] = [
        'id' => (string)$row['id'],
        'featured' => true,
        'type' => strtolower($row['tipe_event'] ?? 'workshop'),
        'title' => $row['judul'],
        'date' => $tglMulai->format('Y-m-d'),
        'time' => $tglMulai->format('H.i') . ' - ' . $tglSelesai->format('H.i') . ' WIB',
        'mode' => $isOnline ? 'online' : 'offline',
        'venue' => $lokasi,
        'price' => (float)$row['harga'],
        'capacity' => (int)$row['kapasitas'],
        'registeredCount' => (int)$row['registered_count'],
        'remainingCapacity' => max(0, (int)$row['kapasitas'] - (int)$row['registered_count']),
        'regDeadline' => $tglMulai->format('Y-m-d\TH:i'),
        'category' => $row['nama_kategori'] ?? 'General',
        'icon' => 'fa-lightbulb',
        'speaker' => [
            'name' => $row['pembawa_materi'] ?? 'Panitia DICO',
            'role' => 'Pembicara',
            'bio' => 'Pendiri: ' . ($row['pendiri_event'] ?? 'DICO Community')
        ],
        'poster' => $poster,
        'banner' => null,
        'description' => array_filter(explode("\n", $row['deskripsi'] ?? '')),
        'status' => $row['status']
    ];
}

echo json_encode([
    'success' => true,
    'data' => $events
]);
