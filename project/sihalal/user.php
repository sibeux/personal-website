<?php

include './database/db.php';

header('Content-Type: application/json');

$method = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = $_POST['method'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $method = $_GET['method'] ?? '';
} else {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    $db->close();
    exit;
}

function getUserData($db, $email)
{
    // Never return pass_user hash in public API responses
    $stmt = $db->prepare('SELECT id_user, email_user, nama_user, nama_toko, deskripsi_toko, foto_user FROM user WHERE email_user = ?');
    if (!$stmt) {
        error_log('user getUserData prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }

    $stmt->bind_param('s', $email);
    if (!$stmt->execute()) {
        error_log('user getUserData execute failed: ' . $stmt->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        $stmt->close();
        return;
    }

    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        array_walk_recursive($row, function (&$item) {
            if (is_string($item)) {
                $item = htmlentities($item, ENT_QUOTES, 'UTF-8');
            }
        });
        $data[] = $row;
    }
    $stmt->close();
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function changeUserData($db, $name, $photo, $email)
{
    $stmt = $db->prepare('UPDATE user SET nama_user = ?, foto_user = ? WHERE email_user = ?');
    if (!$stmt) {
        error_log('user changeUserData prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'failed']);
        return;
    }

    $stmt->bind_param('sss', $name, $photo, $email);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success']);
    } else {
        error_log('user changeUserData execute failed: ' . $stmt->error);
        http_response_code(500);
        echo json_encode(['status' => 'failed']);
    }
    $stmt->close();
}

switch ($method) {
    case 'get_user_data':
        getUserData($db, $_GET['email'] ?? '');
        break;
    case 'change_user_data':
        changeUserData($db, $_POST['name'] ?? '', $_POST['photo'] ?? '', $_POST['email'] ?? '');
        break;
    default:
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid method']);
        break;
}

$db->close();
