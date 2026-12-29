<?php

include './database/db.php';

$method = '';
$sql = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = $_POST['method'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $method = $_GET['method'] ?? '';
}

function addFavorite($db)
{
    if (
        $stmt = $db->prepare('INSERT INTO `favorite` (`id_favorite`, `id_produk`, `id_user`) VALUES (NULL, ?, ?);')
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
            error_log('sihalal favorite query failed: ' . $stmt->error);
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

function deleteFavorite($db)
{
    if (
        $stmt = $db->prepare('DELETE FROM `favorite` WHERE `id_produk` = ? AND `id_user` = ?;')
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
            error_log('sihalal favorite query failed: ' . $stmt->error);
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

function readFavorite($db)
{
    $id_user = (int) ($_GET['id_user'] ?? 0);
    $stmt = $db->prepare(
        "SELECT p.*, alamat.kota, shhalal.*,
            COALESCE(AVG(r.bintang_rating), 0) as rating_produk,
            SUM(r.pesan_rating is NOT NULL) as jumlah_ulasan,
            count(r.id_produk) as jumlah_rating,
            (SELECT COUNT(*)
            FROM pesanan
            WHERE pesanan.id_produk = p.id_produk
            AND (pesanan.status_pesanan = 'selesai' OR pesanan.status_pesanan = 'ulas')
            ) AS jumlah_terjual
        FROM favorite
        JOIN produk p ON p.id_produk = favorite.id_produk
        JOIN shhalal USING(id_shhalal)
        LEFT JOIN rating r ON p.id_produk = r.id_produk
        JOIN alamat ON alamat.id_user = p.id_user
        WHERE favorite.id_user = ?
        GROUP BY p.id_produk
        ORDER BY favorite.id_favorite DESC"
    );
    if (!$stmt) {
        error_log('favorite prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('i', $id_user);
    if (!$stmt->execute()) {
        error_log('favorite execute failed: ' . $stmt->error);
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
        addFavorite($db);
        break;
    case 'delete':
        deleteFavorite($db);
        break;
    case 'read':
        readFavorite($db);
        break;
    default:
        break;
}

$db->close();