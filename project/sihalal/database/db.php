<?php

mysqli_report(MYSQLI_REPORT_OFF);

$localConfigPath = __DIR__ . '/config.local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];

if (!defined('HOST')) {
    define('HOST', getenv('SIHALAL_DB_HOST') ?: getenv('DB_HOST') ?: ($localConfig['host'] ?? 'localhost'));
}
if (!defined('SIBEUX')) {
    define('SIBEUX', getenv('SIHALAL_DB_USER') ?: getenv('DB_USER') ?: ($localConfig['user'] ?? ''));
}
if (!defined('pass')) {
    define('pass', getenv('SIHALAL_DB_PASS') ?: getenv('DB_PASS') ?: ($localConfig['pass'] ?? ''));
}
if (!defined('DB')) {
    define('DB', getenv('SIHALAL_DB_NAME') ?: getenv('DB_NAME') ?: ($localConfig['db'] ?? ''));
}

if (SIBEUX === '' || DB === '') {
    error_log('Sihalal database configuration is missing.');
    http_response_code(500);
    header('Content-Type: application/json');
    exit(json_encode(['status' => 'error', 'message' => 'Tidak dapat terhubung ke database']));
}

$db = new mysqli(HOST, SIBEUX, pass, DB);

if ($db->connect_errno) {
    error_log('Sihalal DB connection failed (' . $db->connect_errno . '): ' . $db->connect_error);
    http_response_code(500);
    header('Content-Type: application/json');
    exit(json_encode(['status' => 'error', 'message' => 'Tidak dapat terhubung ke database']));
}

$db->set_charset('utf8mb4');
