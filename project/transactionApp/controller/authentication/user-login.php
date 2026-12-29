<?php
session_start();

include '../../database/connection.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['login' => 'false']);
    $db->close();
    exit;
}

$emailInput = trim($_POST['email'] ?? '');
$passwordInput = (string) ($_POST['password'] ?? '');

if ($query = $db->prepare('SELECT id_user, email, password FROM users WHERE email = ?')) {
    $query->bind_param('s', $emailInput);
    $query->execute();
    $query->store_result();
    if ($query->num_rows > 0) {
        $query->bind_result($id_user, $email, $hashedPassword);
        $query->fetch();
        if (password_verify($passwordInput, $hashedPassword)) {
            session_regenerate_id(true);
            $_SESSION['login'] = true;
            $_SESSION['id_user'] = (int) $id_user;

            // Only issue remember-me cookies when a server secret is configured
            if (isset($_POST['remember']) && REMEMBER_ME_SECRET !== '') {
                $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                $cookieOpts = [
                    'expires' => time() + (86400 * 7),
                    'path' => '/',
                    'secure' => $isSecure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ];

                setcookie('id_user', (string) $id_user, $cookieOpts);
                $hmac = hash_hmac('sha256', $id_user . '|' . $email, REMEMBER_ME_SECRET);
                setcookie('token', $hmac, $cookieOpts);
            }

            echo json_encode(['login' => 'true']);
        } else {
            echo json_encode(['login' => 'false']);
        }
    } else {
        echo json_encode(['login' => 'false']);
    }
    $query->close();
} else {
    error_log('user-login prepare failed: ' . $db->error);
    http_response_code(500);
    echo json_encode(['login' => 'false']);
}

$db->close();
