<?php
/**
 * config.php
 * Database connection (PDO/MySQL) + session bootstrap.
 * Included at the top of every page.
 *
 * Update the four constants below to match your MySQL setup.
 */

const DB_HOST = 'localhost';
const DB_NAME = 'wayfare';
const DB_USER = 'root';
const DB_PASS = '';        // set your MySQL password here
const DB_CHARSET = 'utf8mb4';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    // In production, log this instead of exposing it to the user.
    die('Database connection failed: ' . $e->getMessage());
}

/** Small helper: true if a user is signed in */
function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}

/** Small helper: escape output for HTML */
function h(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}
