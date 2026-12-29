<?php
session_start();
$_SESSION = [];
session_unset();
session_destroy();

$isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$cookieOpts = [
    'expires' => time() - 3600,
    'path' => '/',
    'secure' => $isSecure,
    'httponly' => true,
    'samesite' => 'Lax',
];

setcookie('id_user', '', $cookieOpts);
setcookie('token', '', $cookieOpts);

exit;
