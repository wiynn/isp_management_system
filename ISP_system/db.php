<?php
$host    = getenv('DB_HOST') ?: 'localhost';
$port    = getenv('DB_PORT') ?: '5432';
$db      = getenv('DB_NAME') ?: 'isp_database';
$user    = getenv('DB_USER') ?: 'postgres';
$pass    = getenv('DB_PASS') ?: '1234';
$sslmode = getenv('DB_SSLMODE') ?: 'prefer';

$dsn = "pgsql:host=$host;port=$port;dbname=$db;sslmode=$sslmode";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>
