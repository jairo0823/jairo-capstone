<?php
/**
 * Database Configuration Template
 * 
 * INSTRUCTIONS:
 * 1. Copy this file to config.php
 * 2. Update the values below with your actual database credentials
 * 3. Never commit config.php to version control
 */

// Database Credentials
$host = 'localhost';           // Database host (usually localhost)
$db   = 'xentromall';         // Database name
$user = 'your_username';      // Database username
$pass = 'your_password';      // Database password
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    error_log("Database Connection Error: " . $e->getMessage());
    die("Database connection failed. Please contact administrator.");
}

// Also create mysqli connection for files that use it
$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    error_log("MySQLi Connection Error: " . $conn->connect_error);
    die("Database connection failed. Please contact administrator.");
}

$conn->set_charset($charset);
?>
