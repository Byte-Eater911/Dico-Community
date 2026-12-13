<?php

$host     = "sql304.infinityfree.com";
$username = "if0_43651562";
$password = "YIBHNhwDHki5LA9";
$db = "if0_43651562_dico_community";

$conn = new mysqli($host, $username, $password, $db);

if ($conn->connect_errno) {
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Koneksi database gagal.",
        "error"   => $conn->connect_error
    ]);

    exit;
}

$conn->set_charset("utf8");