<?php

// Disable raw mysqli exception output to avoid leaking sensitive info in production
mysqli_report(MYSQLI_REPORT_OFF);

// Optional local config file (DO NOT commit to git)
$localConfigPath = __DIR__ . '/config.local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];

if (!defined('HOST')) {
    define('HOST', getenv('DB_HOST') ?: ($localConfig['host'] ?? 'localhost'));
}
if (!defined('SIBEUX')) {
    define('SIBEUX', getenv('DB_USER') ?: ($localConfig['user'] ?? ''));
}
if (!defined('pass')) {
    define('pass', getenv('DB_PASS') ?: ($localConfig['pass'] ?? ''));
}
if (!defined('DB')) {
    define('DB', getenv('DB_NAME') ?: ($localConfig['db'] ?? ''));
}

if (SIBEUX === '' || DB === '') {
    error_log('Database configuration is missing.');
    http_response_code(500);
    exit('Tidak dapat terhubung ke database');
}

$db = new mysqli(HOST, SIBEUX, pass, DB);

if ($db->connect_errno) {
    error_log('Database connection failed (' . $db->connect_errno . '): ' . $db->connect_error);
    http_response_code(500);
    exit('Tidak dapat terhubung ke database');
}

$db->set_charset('utf8mb4');