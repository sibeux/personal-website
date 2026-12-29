<?php

include './database/db.php';

$method = '';
$sql = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = $_POST['method'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $method = $_GET['method'] ?? '';
}

function createReview($db)
{
    if (
        $stmt = $db->prepare('INSERT INTO `rating` (`id_rating`, `id_produk`, 
        `id_user`, `id_pesanan`, `bintang_rating`, `pesan_rating`, `tanggal_rating`)
        VALUES(NULL, ?, ?, ?, ?, ?, NOW());')
    ) {
        $id_produk = $_POST['id_produk'];
        $id_user = $_POST['id_user'];
        $id_pesanan = $_POST['id_pesanan'];
        $bintang_rating = $_POST['bintang_rating'];
        $pesan_rating = $_POST['pesan_rating'];

        $stmt->bind_param(
            'iiiis',
            $id_produk,
            $id_user,
            $id_pesanan,
            $bintang_rating,
            $pesan_rating
        );

        if ($stmt->execute()) {
            $response = ["status" => "success"];
        } else {
            error_log('sihalal review query failed: ' . $stmt->error);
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

function fetchReview($db, $id_user)
{
    $id_user = (int) $id_user;
    $stmt = $db->prepare(
        'SELECT rating.*, produk.nama_produk
        FROM `rating`
        JOIN produk USING(id_produk)
        WHERE rating.id_user = ?
        ORDER BY rating.id_rating DESC'
    );
    if (!$stmt) {
        error_log('review prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('i', $id_user);
    if (!$stmt->execute()) {
        error_log('review execute failed: ' . $stmt->error);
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
    case 'create_review':
        createReview($db);
        break;
    case 'fetch_review':
        fetchReview($db, $_GET['id_user'] ?? 0);
        break;
    default:
        break;
}

$db->close();