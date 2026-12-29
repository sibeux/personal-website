<?php

include './database/db.php';

$method = '';
$sql = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = $_POST['method'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $method = $_GET['method'] ?? '';
}

function addCart($db)
{
    if (
        $stmt = $db->prepare('INSERT INTO `keranjang` (`id_keranjang`, `id_produk`, `id_user`) VALUES (NULL, ?, ?);')
    ) {
        $id_produk = $_POST['id_produk'];
        $id_user = $_POST['id_user'];

        $stmt->bind_param(
            'ii',
            $id_produk,
            $id_user
        );

        if ($stmt->execute()) {
            $response = ["status" => "success"];
        } else {
            error_log('sihalal cart query failed: ' . $stmt->error);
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
        echo 'Could not prepare statement!';
    }
}

function deleteCart($db)
{
    if (
        $stmt = $db->prepare('DELETE FROM `keranjang` WHERE `id_keranjang` = ?;')
    ) {
        $id_keranjang = $_POST['id_cart'];

        $stmt->bind_param(
            'i',
            $id_keranjang
        );

        if ($stmt->execute()) {
            $response = ["status" => "success"];
        } else {
            error_log('sihalal cart query failed: ' . $stmt->error);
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
        echo 'Could not prepare statement!';
    }
}

function readCart($db)
{
    $id_user = (int) ($_GET['id_user'] ?? 0);
    $stmt = $db->prepare(
        'SELECT keranjang.*, produk.nama_produk, produk.foto_produk_1, produk.harga_produk, produk.stok_produk
        FROM `keranjang`
        JOIN produk USING(id_produk)
        WHERE keranjang.id_user = ?'
    );
    if (!$stmt) {
        error_log('cart prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('i', $id_user);
    if (!$stmt->execute()) {
        error_log('cart execute failed: ' . $stmt->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        $stmt->close();
        return;
    }
    $result = $stmt->get_result();
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        array_walk_recursive($row, function (&$item) {
            if (is_string($item)) {
                $item = htmlentities($item, ENT_QUOTES, 'UTF-8');
            }
        });
        $rows[] = $row;
    }
    $stmt->close();
    echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

header('Content-Type: application/json');

switch ($method) {
    case 'add':
        addCart($db);
        break;
    case 'delete':
        deleteCart($db);
        break;
    case 'read':
        readCart($db);
        break;
    default:
        break;
}

$db->close();