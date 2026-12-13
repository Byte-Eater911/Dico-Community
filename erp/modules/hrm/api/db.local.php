<?php
/**
 * Konfigurasi lokal HRM (letakkan di erp/modules/hrm/api/db.local.php).
 * JANGAN di-commit ke Git. Mengaktifkan penyimpanan ke database MySQL.
 *
 * Kembali ke data sementara: ubah 'mode' menjadi 'mock' (atau hapus file ini).
 */
return array(
    'mode'  => 'mysql',
    'mysql' => array(
        'host' => 'sql304.infinityfree.com',
        'port' => 3306,            // bila bentrok, db.php otomatis mencoba 3307
        'name' => 'if0_43651562_dico_community',
        'user' => 'if0_43651562',
        'pass' => 'YIBHNhwDHki5LA9',              // isi bila MySQL kamu memakai password
    ),
);
