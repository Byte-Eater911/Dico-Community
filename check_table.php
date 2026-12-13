<?php
require_once __DIR__ . '/config/database.php';
$r = mysqli_query($koneksi, 'DESCRIBE event_registrations');
while ($row = mysqli_fetch_assoc($r)) {
    echo $row['Field'] . ' | ' . $row['Type'] . ' | ' . $row['Null'] . ' | ' . $row['Default'] . "\n";
}
