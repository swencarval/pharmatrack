<?php
declare(strict_types=1);

$dbHost = getenv('PHARMATRACK_DB_HOST') ?: '127.0.0.1';
$dbName = getenv('PHARMATRACK_DB_NAME') ?: 'pharmatrack';
$dbUsername = getenv('PHARMATRACK_DB_USER') ?: 'root';
$dbPassword = getenv('PHARMATRACK_DB_PASSWORD');

if ($dbPassword === false) {
    $dbPassword = '';
}

$dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbName);

$pdo = new PDO($dsn, $dbUsername, $dbPassword, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);