<?php
require __DIR__ . '/db.php';

hrm_require_method(array('DELETE'));

$id = isset($_GET['id']) ? trim($_GET['id']) : '';

if (!$id) {
    hrm_fail(400, 'Parameter ID wajib disertakan.');
}

$cfg = hrm_config();

try {
    if ($cfg['mode'] === 'mysql') {
        $pdo = hrm_get_pdo();
        $stmt = $pdo->prepare('DELETE FROM experts WHERE id = ?');
        $stmt->execute(array($id));
        $count = $stmt->rowCount();
        
        if ($count === 0) {
            hrm_fail(404, 'Expert dengan ID tersebut tidak ditemukan.');
        }
        
        hrm_ok('Expert berhasil dihapus.');
    } else {
        // Mock mode
        hrm_guard_data_mode();
        $store = HrmMockStore::all('experts');
        $found = false;
        
        foreach ($store as $k => $row) {
            if ($row['id'] == $id) {
                unset($store[$k]);
                $found = true;
                break;
            }
        }
        
        if (!$found) {
            hrm_fail(404, 'Expert dengan ID tersebut tidak ditemukan (mock).');
        }
        
        HrmMockStore::set('experts', array_values($store));
        hrm_ok('Expert berhasil dihapus (mock).');
    }
} catch (Exception $e) {
    error_log('[HRM API] delete_expert error: ' . $e->getMessage());
    hrm_fail(500, 'Gagal menghapus expert: ' . $e->getMessage());
}
