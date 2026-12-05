<?php
declare(strict_types=1);

// Use Railway environment variables when deployed.
// Fall back to local XAMPP settings during development.
$host = getenv('MYSQLHOST') ?: 'localhost';
$port = getenv('MYSQLPORT') ?: '3306';
$dbname = getenv('MYSQL_DATABASE') ?: (getenv('MYSQLDATABASE') ?: 'employee_attendance');
$dbUser = getenv('MYSQLUSER') ?: 'root';
$dbPassword = getenv('MYSQLPASSWORD') !== false
    ? getenv('MYSQLPASSWORD')
    : '';

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4",
        $dbUser,
        $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Please contact the administrator.');
}

/**
 * Returns the 32-byte AES-256 key from APP_ENCRYPTION_KEY.
 * The environment variable must contain base64-encoded key bytes.
 */
function app_encryption_key(): string {
    $encoded = getenv('APP_ENCRYPTION_KEY');

    if ($encoded === false || trim($encoded) === '') {
        throw new RuntimeException('APP_ENCRYPTION_KEY is not configured.');
    }

    $key = base64_decode(trim($encoded), true);

    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('APP_ENCRYPTION_KEY must be valid base64 encoding of exactly 32 bytes.');
    }

    return $key;
}
