<?php
require __DIR__ . '/db.php';

hrm_require_method(array('POST', 'PUT'));

$cfg = hrm_config();
$body = hrm_json_body();

$id = isset($body['id']) ? trim($body['id']) : '';
$nama = isset($body['nama']) ? trim($body['nama']) : '';
$role = isset($body['role']) ? trim($body['role']) : '';
$bio = isset($body['bio']) ? trim($body['bio']) : '';
$skills = isset($body['skills']) ? trim($body['skills']) : '';
$foto_url = isset($body['foto_url']) ? trim($body['foto_url']) : '';
$social_media = isset($body['social_media']) ? trim($body['social_media']) : '';

$errors = array();
if (!$nama) $errors['nama'] = 'Nama wajib diisi.';
if (!$role) $errors['role'] = 'Peran/Jabatan wajib diisi.';

if ($errors) {
    hrm_validation_fail(422, $errors);
}

$is_edit = !empty($id) && $_SERVER['REQUEST_METHOD'] === 'PUT';

try {
    if ($cfg['mode'] === 'mysql') {
        $pdo = hrm_get_pdo();
        
        if ($is_edit) {
            $stmt = $pdo->prepare('UPDATE experts SET nama = ?, role = ?, bio = ?, skills = ?, foto_url = ?, social_media = ?, updated_at = NOW() WHERE id = ?');
            $stmt->execute(array($nama, $role, $bio, $skills, $foto_url, $social_media, $id));
            $count = $stmt->rowCount();
            if ($count === 0) {
                hrm_fail(404, 'Expert dengan ID tersebut tidak ditemukan.');
            }
            hrm_ok('Data expert berhasil diperbarui.');
        } else {
            $stmt = $pdo->prepare('INSERT INTO experts (nama, role, bio, skills, foto_url, social_media) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute(array($nama, $role, $bio, $skills, $foto_url, $social_media));
            hrm_ok('Expert berhasil ditambahkan.', array('id' => $pdo->lastInsertId()), 201);
        }
    } else {
        // Mock mode
        hrm_guard_data_mode();
        
        if ($is_edit) {
            $store = HrmMockStore::all('experts');
            $found = false;
            foreach ($store as &$row) {
                if ($row['id'] == $id) {
                    $row['nama'] = $nama;
                    $row['role'] = $role;
                    $row['bio'] = $bio;
                    $row['skills'] = $skills;
                    $row['foto_url'] = $foto_url;
                    $row['social_media'] = $social_media;
                    $row['updated_at'] = date('Y-m-d H:i:s');
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                hrm_fail(404, 'Expert dengan ID tersebut tidak ditemukan (mock).');
            }
            HrmMockStore::set('experts', $store);
            hrm_ok('Data expert berhasil diperbarui (mock).');
        } else {
            $store = HrmMockStore::all('experts');
            $max_id = 0;
            foreach ($store as $row) {
                if (is_numeric($row['id']) && $row['id'] > $max_id) {
                    $max_id = (int)$row['id'];
                }
            }
            $new_id = $max_id + 1;
            $store[] = array(
                'id' => $new_id,
                'expert_id' => 'exp_' . $new_id,
                'nama' => $nama,
                'role' => $role,
                'bio' => $bio,
                'skills' => $skills,
                'foto_url' => $foto_url,
                'social_media' => $social_media,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            );
            HrmMockStore::set('experts', $store);
            hrm_ok('Expert berhasil ditambahkan (mock).', array('id' => $new_id), 201);
        }
    }
} catch (Exception $e) {
    error_log('[HRM API] save_expert error: ' . $e->getMessage());
    hrm_fail(500, 'Gagal menyimpan data expert: ' . $e->getMessage());
}
