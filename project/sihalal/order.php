<?php

include './database/db.php';

$method = '';
$sql = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = $_POST['method'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $method = $_GET['method'] ?? '';
}

function respondJsonRows($stmt)
{
    if (!$stmt->execute()) {
        error_log('order execute failed: ' . $stmt->error);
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

function getOrderHistory($db, $id_user)
{
    $id_user = (int) $id_user;
    $stmt = $db->prepare(
        'SELECT pesanan.*, produk.id_user as id_user_toko, user.nama_user, user.nama_toko, produk.nama_produk, produk.foto_produk_1,
            (SELECT COUNT(*) FROM favorite WHERE favorite.id_produk = produk.id_produk AND favorite.id_user = ?) as is_favorite
        FROM `pesanan`
        JOIN produk USING(id_produk)
        JOIN user ON user.id_user = produk.id_user
        WHERE pesanan.id_user = ?
        ORDER BY pesanan.tanggal_pesanan DESC'
    );
    if (!$stmt) {
        error_log('order getOrderHistory prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('ii', $id_user, $id_user);
    respondJsonRows($stmt);
}

function getOrderHistoryCount($db, $id_user)
{
    $id_user = (int) $id_user;
    $stmt = $db->prepare(
        "SELECT
            (SELECT count(*)
             FROM `pesanan`
             WHERE pesanan.id_user = ? AND NOT status_pesanan = 'selesai' AND NOT status_pesanan = 'ulas'
             AND NOT status_pesanan = 'batal' AND NOT status_pesanan = 'batal_toko') as jumlah_pesanan,
            (SELECT count(*)
             FROM pesanan
             JOIN produk ON produk.id_produk = pesanan.id_produk
             JOIN user ON produk.id_user = user.id_user
             WHERE user.id_user = ? AND NOT status_pesanan = 'selesai' AND NOT status_pesanan = 'ulas'
             AND NOT status_pesanan = 'batal' AND NOT status_pesanan = 'batal_toko') as jumlah_pesanan_toko"
    );
    if (!$stmt) {
        error_log('order getOrderHistoryCount prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('ii', $id_user, $id_user);
    respondJsonRows($stmt);
}

function createOrder($db)
{
    if (
        $stmt = $db->prepare('INSERT INTO `pesanan` (`id_pesanan`, `no_pesanan`, 
        `id_user`, `id_produk`, `jumlah`, `pengiriman`, `nama_no_penerima`, 
        `alamat_penerima`, `subtotal_harga_barang`, `subtotal_pengiriman`, 
        `total_pembayaran`, `tanggal_pesanan`, `status_pesanan`)
        VALUES(NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?);')
    ) {
        $no_pesanan = $_POST['no_pesanan'];
        $id_user = $_POST['id_user'];
        $id_produk = $_POST['id_produk'];
        $jumlah = $_POST['jumlah'];
        $pengiriman = $_POST['pengiriman'];
        $nama_no_penerima = $_POST['nama_no_penerima'];
        $alamat_penerima = $_POST['alamat_penerima'];
        $subtotal_harga_barang = $_POST['subtotal_harga_barang'];
        $subtotal_pengiriman = $_POST['subtotal_pengiriman'];
        $total_pembayaran = $_POST['total_pembayaran'];
        $tanggal_pesanan = $_POST['tanggal_pesanan'];
        $status_pesanan = $_POST['status_pesanan'];

        $stmt->bind_param(
            'siiisssiiiss',
            $no_pesanan,
            $id_user,
            $id_produk,
            $jumlah,
            $pengiriman,
            $nama_no_penerima,
            $alamat_penerima,
            $subtotal_harga_barang,
            $subtotal_pengiriman,
            $total_pembayaran,
            $tanggal_pesanan,
            $status_pesanan
        );

        // kurangi stok produk
        // ** harusnya ini setelah seller mengonfirmasi pesanan
        // ** karena ada kemungkinan pembeli membatalkan pesanan
        if ($stmt->execute()) {
            if (
                $stmt = $db->prepare('UPDATE `produk` 
        SET `stok_produk` = GREATEST(`stok_produk` - ?, 0) 
        WHERE `id_produk` = ?;')
            ) {
                $stmt->bind_param(
                    'ii',
                    $jumlah,
                    $id_produk
                );

                if ($stmt->execute()) {
                    $response = ["status" => "success"];
                } else {
                    error_log('sihalal order query failed: ' . $stmt->error);
                    http_response_code(500);
                    $response = [
                        "status" => "error",
                        "message" => "Failed to execute the query."
                    ];
                }
            } else {
                $response = ["status" => "failed"];
                echo json_encode($response);
                echo 'Could not prepare statement!';
            }
        } else {
            error_log('sihalal order query failed: ' . $stmt->error);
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

function changeOrderStatus($db)
{
    if (
        $stmt = $db->prepare('UPDATE `pesanan` SET `status_pesanan` = ? WHERE `id_pesanan` = ?;')
    ) {
        $status_pesanan = $_POST['status_pesanan'];
        $id_pesanan = $_POST['id_pesanan'];

        $stmt->bind_param(
            'si',
            $status_pesanan,
            $id_pesanan
        );

        if ($stmt->execute()) {
            $response = ["status" => "success"];
        } else {
            error_log('sihalal order query failed: ' . $stmt->error);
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

header('Content-Type: application/json');

switch ($method) {
    case 'get_order_history':
        getOrderHistory($db, $_GET['id_user'] ?? 0);
        break;
    case 'get_order_history_count':
        getOrderHistoryCount($db, $_GET['id_user'] ?? 0);
        break;
    case 'create_order':
        createOrder($db);
        break;
    case 'change_order_status':
        changeOrderStatus($db);
        break;
    default:
        break;
}

$db->close();