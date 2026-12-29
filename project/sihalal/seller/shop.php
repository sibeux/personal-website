<?php

include '../database/db.php';

$method = '';
$sql = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = $_POST['method'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $method = $_GET['method'] ?? '';
}

function changeNameShop($db)
{
    $nameShop = $_POST['name_shop'];
    $email = $_POST['email'];
        
    if (
        $stmt = $db->prepare('UPDATE user SET nama_toko = ? WHERE email_user = ?;')
    ) {
        $stmt->bind_param(
            'ss',
            $nameShop,
            $email
        );

        if ($stmt->execute()) {
            $response = ["status" => "success"];
        } else {
            error_log('seller shop update failed: ' . $stmt->error);
            http_response_code(500);
            $response = [
                "status" => "error",
                "message" => "Failed to execute the query."
            ];
        }

        $stmt->close();
        echo json_encode($response);
    } else {
        $response = ["status" => "failed"];
        echo json_encode($response);
    }
}

switch ($method) {
    case 'change_name_shop':
        changeNameShop($db);
        break;
    default:
        break;
}

$db->close();