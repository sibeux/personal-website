<?php

include '../database/db.php';

header('Content-Type: application/json');

$method = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = $_POST['method'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $method = $_GET['method'] ?? '';
}

function getOrder($db, $id_user)
{
    $id_user = (int) $id_user;
    // Explicitly exclude pass_user from returned columns
    $stmt = $db->prepare(
        'SELECT pesanan.*, produk.id_user as id_user_toko, produk.*,
            user.id_user, user.email_user, user.nama_user, user.nama_toko, user.deskripsi_toko, user.foto_user,
            (SELECT COUNT(*) FROM favorite WHERE favorite.id_produk = pesanan.id_produk AND favorite.id_user = ?) as is_favorite
        FROM pesanan
        JOIN produk ON produk.id_produk = pesanan.id_produk
        JOIN user ON produk.id_user = user.id_user
        WHERE user.id_user = ?
        ORDER BY pesanan.tanggal_pesanan DESC'
    );
    if (!$stmt) {
        error_log('seller order prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }

    $stmt->bind_param('ii', $id_user, $id_user);
    if (!$stmt->execute()) {
        error_log('seller order execute failed: ' . $stmt->error);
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

switch ($method) {
    case 'get_order':
        getOrder($db, $_GET['id_user'] ?? 0);
        break;
    default:
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid method']);
        break;
}

$db->close();