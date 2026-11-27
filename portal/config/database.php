<?php

$host = getenv("GLS_DB_HOST");
$port = getenv("GLS_DB_PORT");
$dbname = getenv("GLS_DB_NAME");
$user = getenv("GLS_DB_USER");
$password = getenv("GLS_DB_PASSWORD");

if (!$host || !$port || !$dbname || !$user || !$password) {
    http_response_code(500);
    die(json_encode([
        "success" => false,
        "error" => "Database configuration is missing"
    ]));
}

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die(json_encode([
        "success" => false,
        "error" => "Database connection failed"
    ]));
}