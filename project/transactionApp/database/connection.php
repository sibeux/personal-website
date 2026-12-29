<?php

mysqli_report(MYSQLI_REPORT_OFF);

$localConfigPath = __DIR__ . '/config.local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];

if (!defined('HOST')) {
    define('HOST', getenv('CASHFLOW_DB_HOST') ?: getenv('DB_HOST') ?: ($localConfig['host'] ?? 'localhost'));
}
if (!defined('USER')) {
    define('USER', getenv('CASHFLOW_DB_USER') ?: getenv('DB_USER') ?: ($localConfig['user'] ?? ''));
}
if (!defined('pass')) {
    define('pass', getenv('CASHFLOW_DB_PASS') ?: getenv('DB_PASS') ?: ($localConfig['pass'] ?? ''));
}
if (!defined('DB')) {
    define('DB', getenv('CASHFLOW_DB_NAME') ?: getenv('DB_NAME') ?: ($localConfig['db'] ?? ''));
}
if (!defined('REMEMBER_ME_SECRET')) {
    define('REMEMBER_ME_SECRET', getenv('APP_SECRET') ?: ($localConfig['app_secret'] ?? ''));
}

if (USER === '' || DB === '') {
    error_log('transactionApp database configuration is missing.');
    http_response_code(500);
    exit('Tidak dapat terhubung ke database! Silahkan coba lagi nanti.');
}

$db = new mysqli(HOST, USER, pass, DB);

if ($db->connect_errno) {
    error_log('transactionApp DB connection failed (' . $db->connect_errno . '): ' . $db->connect_error);
    http_response_code(500);
    exit('Tidak dapat terhubung ke database! Silahkan coba lagi nanti.');
}

$db->set_charset('utf8mb4');
