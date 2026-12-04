<?php
$host = 'localhost';
$port = '5432'; // Default PostgreSQL port
$db   = 'isp_database';
$user = 'postgres'; // Your PostgreSQL username (usually postgres)
$pass = '1234'; // Replace with your pgAdmin password

$dsn = "pgsql:host=$host;port=$port;dbname=$db";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
     // Uncomment the line below if you want to test the connection in your browser:
     // echo "Database connected successfully!";
} catch (\PDOException $e) {
     die("Database connection failed: " . $e->getMessage());
}
?>