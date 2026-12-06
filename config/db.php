<?php
header('Content-Type: application/json; charset=utf-8');

date_default_timezone_set('Asia/Manila'); // otherwise XAMPP uses UTC and 'today' is wrong for 8 hrs/day

$host = 'localhost';
$dbname = 'classroom_finder';
$username = 'root';
$password = ''; // Default XAMPP MySQL password is empty

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_FOUND_ROWS => true, // rowCount() = matched rows, not only changed rows
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed. Is MySQL running and schema.sql imported?']);
    exit;
}