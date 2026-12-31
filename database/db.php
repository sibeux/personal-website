<?php

// Disable raw mysqli exception output to avoid leaking sensitive info in production
mysqli_report(MYSQLI_REPORT_OFF);

// Optional root .env loader (no external dependencies)
$envConfig = [];
$envPath = dirname(__DIR__) . '/.env';
if (is_file($envPath) && is_readable($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines)) {
        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            [$envKey, $envVal] = explode('=', $line, 2);
            $envKey = trim($envKey);
            $envVal = trim($envVal);
            $valLen = strlen($envVal);
            if ($valLen >= 2 && (($envVal[0] === '"' && $envVal[$valLen - 1] === '"') || ($envVal[0] === "'" && $envVal[$valLen - 1] === "'"))) {
                $envVal = substr($envVal, 1, -1);
            }
            $envConfig[$envKey] = $envVal;
        }
    }
}

// Optional local config file (DO NOT commit to git)
$localConfigPath = __DIR__ . '/config.local.php';
$localConfigRaw = is_file($localConfigPath) ? require $localConfigPath : [];
$localConfig = is_array($localConfigRaw) ? $localConfigRaw : [];

$resolveDbSetting = static function (string $envKey, string $localKey, string $default = '') use ($envConfig, $localConfig): string {
    $fromEnv = getenv($envKey);
    if ($fromEnv !== false && $fromEnv !== '') {
        return (string) $fromEnv;
    }
    if (isset($_ENV[$envKey]) && $_ENV[$envKey] !== '') {
        return (string) $_ENV[$envKey];
    }
    if (isset($envConfig[$envKey]) && $envConfig[$envKey] !== '') {
        return (string) $envConfig[$envKey];
    }
    if (isset($localConfig[$localKey]) && $localConfig[$localKey] !== '') {
        return (string) $localConfig[$localKey];
    }
    return $default;
};

if (!defined('HOST')) {
    define('HOST', $resolveDbSetting('DB_HOST', 'host', 'localhost'));
}
if (!defined('SIBEUX')) {
    define('SIBEUX', $resolveDbSetting('DB_USER', 'user', ''));
}
if (!defined('pass')) {
    define('pass', $resolveDbSetting('DB_PASS', 'pass', ''));
}
if (!defined('DB')) {
    define('DB', $resolveDbSetting('DB_NAME', 'db', ''));
}

$db = null;

if (SIBEUX === '' || DB === '') {
    error_log('Database configuration is missing.');
} else {
    $conn = new mysqli(HOST, SIBEUX, pass, DB);

    if ($conn->connect_errno) {
        error_log('Database connection failed (' . $conn->connect_errno . '): ' . $conn->connect_error);
    } else {
        $conn->set_charset('utf8mb4');
        $db = $conn;
    }
}
