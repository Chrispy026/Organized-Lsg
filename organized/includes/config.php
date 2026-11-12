<?php
/*
 * config.php – connects PHP to the MySQL database.
 *
 * Every page that needs data does:   require __DIR__ . '/includes/config.php';
 * After that, the variable $pdo is ready to use.
 *
 * PDO = "PHP Data Objects", PHP's standard way to talk to a database.
 *
 * These are XAMPP's default settings (user "root", empty password).
 * If your MySQL uses a different user/password, change them here.
 */

$DB_HOST = '127.0.0.1';
$DB_NAME = 'organized_lsg';
$DB_USER = 'root';
$DB_PASS = '';

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            // If a query fails, throw an error instead of failing silently.
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // fetch() returns rows like  $row['email']  (easy to read).
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Use REAL prepared statements (important for security, see login.php).
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    // Show a friendly message, never the raw error (it can reveal passwords/paths).
    http_response_code(500);
    exit('Cannot connect to the database. Is MySQL running, and did you import database.sql?');
}
