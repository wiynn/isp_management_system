<?php
// Database configuration from environment variables (with local defaults)
$host    = getenv('DB_HOST') ?: 'localhost';
$port    = getenv('DB_PORT') ?: '5432';
$db      = getenv('DB_NAME') ?: 'isp_database';
$user    = getenv('DB_USER') ?: 'postgres';
$pass    = getenv('DB_PASS') ?: '1234';
$sslmode = getenv('DB_SSLMODE') ?: 'prefer';

// Build PostgreSQL PDO connection string and options
$dsn = "pgsql:host=$host;port=$port;dbname=$db;sslmode=$sslmode";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    // Emulate prepares so Neon PgBouncer pooler never throws "cached plan must not change result type"
    PDO::ATTR_EMULATE_PREPARES   => true,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>