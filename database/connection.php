<?php
$configFile = __DIR__ . '/db_config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    error_log('Missing database/db_config.php - copy db_config.example.php and fill it in.');
    exit('Server configuration error. Please contact the administrator.');
}
$db = require $configFile;

// Keep PHP 8.1+ default (mysqli throws exceptions) - handlers rely on it to roll back.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($db['host'], $db['username'], $db['password'], $db['database'], (int) ($db['port'] ?? 3306));
} catch (mysqli_sql_exception $ex) {
    http_response_code(500);
    error_log('Database connection failed: ' . $ex->getMessage());
    exit('Unable to connect to the database. Please try again later.');
} finally {
    unset($db);
}
