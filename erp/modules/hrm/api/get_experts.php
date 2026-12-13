<?php
require __DIR__ . '/db.php';

hrm_require_method(array('GET'));

$cfg = hrm_config();

if ($cfg['mode'] === 'mysql') {
    try {
        $pdo = hrm_get_pdo();
        $stmt = $pdo->query('SELECT id, expert_id, nama, role, skills, foto_url, bio, social_media, created_at, updated_at FROM experts ORDER BY nama ASC');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        hrm_ok('Data expert berhasil diambil dari database.', $rows);
    } catch (Exception $e) {
        error_log('[HRM API] get_experts error: ' . $e->getMessage());
        hrm_fail(500, 'Gagal mengambil data expert: ' . $e->getMessage());
    }
} else {
    // Mock mode - data sementara
    hrm_guard_data_mode();
    $rows = HrmMockStore::all('experts');
    
    usort($rows, function ($a, $b) {
        return strcasecmp($a['nama'], $b['nama']);
    });
    
    hrm_ok(
        $rows ? 'Data expert (mock) berhasil diambil.' : 'Belum ada data expert (mock).',
        array_values($rows)
    );
}
