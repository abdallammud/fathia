<?php
/**
 * Database connection (mysqli, procedural).
 * Require this once at the top of any script that touches the database.
 * Exposes a single global connection resource: $conn
 */

require_once __DIR__ . '/config.php';

// Throw exceptions on mysqli errors so we fail loudly during development.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    mysqli_set_charset($conn, 'utf8mb4');
} catch (mysqli_sql_exception $e) {
    if (APP_ENV === 'development') {
        die('Database connection failed: ' . $e->getMessage());
    }
    die('We are unable to reach the database right now. Please try again later.');
}
