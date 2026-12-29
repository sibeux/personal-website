<?php

include './database/db.php';

header('Content-Type: application/json');

function respondProductRows($stmt)
{
    if (!$stmt->execute()) {
        error_log('product execute failed: ' . $stmt->error);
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

function getProductScrollLeft($db, $sort)
{
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    if ($sort === 'recent') {
        $stmt = $db->prepare(
            "SELECT p.*, alamat.kota, shhalal.*,
                COALESCE(AVG(r.bintang_rating), 0) as rating_produk,
                SUM(r.pesan_rating is NOT NULL) as jumlah_ulasan,
                count(r.id_produk) as jumlah_rating
            FROM produk p
            JOIN shhalal USING(id_shhalal)
            LEFT JOIN rating r ON p.id_produk = r.id_produk
            JOIN alamat ON alamat.id_user = p.id_user
            WHERE alamat.is_toko = 'true' AND p.is_ditampilkan = 'true' AND p.stok_produk != 0
            GROUP BY p.id_produk
            ORDER BY p.id_produk DESC
            LIMIT 10 OFFSET ?"
        );
    } elseif ($sort === 'random') {
        $stmt = $db->prepare(
            "SELECT p.*, alamat.kota, shhalal.*,
                COALESCE(AVG(r.bintang_rating), 0) as rating_produk,
                SUM(r.pesan_rating is NOT NULL) as jumlah_ulasan,
                COUNT(r.id_produk) as jumlah_rating
            FROM produk p
            JOIN shhalal USING(id_shhalal)
            LEFT JOIN rating r ON p.id_produk = r.id_produk
            JOIN alamat ON alamat.id_user = p.id_user
            WHERE alamat.is_toko = 'true' AND p.is_ditampilkan = 'true' AND p.stok_produk != 0
            GROUP BY p.id_produk
            ORDER BY RAND()
            LIMIT 10 OFFSET ?"
        );
    } else {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid sort']);
        return;
    }

    if (!$stmt) {
        error_log('product scroll prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('i', $offset);
    respondProductRows($stmt);
}

function getUlasanProduct($db, $id_produk)
{
    $id_produk = (int) $id_produk;
    $stmt = $db->prepare(
        'SELECT r.*, user.nama_user, user.foto_user
        FROM rating r
        LEFT JOIN user ON r.id_user = user.id_user
        WHERE r.id_produk = ? AND pesan_rating IS NOT NULL
        ORDER BY r.tanggal_rating DESC'
    );
    if (!$stmt) {
        error_log('product ulasan prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('i', $id_produk);
    respondProductRows($stmt);
}

function getProductDetail($db, $id_produk)
{
    $id_produk = (int) $id_produk;
    $id_user = (int) ($_GET['id_user'] ?? 0);
    $stmt = $db->prepare(
        "SELECT p.*, alamat.kota, shhalal.*,
            COALESCE(AVG(r.bintang_rating), 0) as rating_produk,
            (SELECT count(*) FROM rating r WHERE r.id_produk = ? AND r.pesan_rating != '') as jumlah_ulasan,
            (SELECT count(*) FROM rating r WHERE r.id_produk = ?) as jumlah_rating,
            (SELECT COUNT(*) FROM favorite WHERE favorite.id_produk = p.id_produk AND favorite.id_user = ?) as is_favorite
        FROM produk p
        JOIN shhalal USING(id_shhalal)
        LEFT JOIN rating r ON p.id_produk = r.id_produk
        JOIN alamat ON alamat.id_user = p.id_user
        WHERE p.id_produk = ?"
    );
    if (!$stmt) {
        error_log('product detail prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('iiii', $id_produk, $id_produk, $id_user, $id_produk);
    respondProductRows($stmt);
}

function getShopInfo($db, $id_produk)
{
    $id_produk = (int) $id_produk;
    // Explicitly exclude pass_user and email_user
    $stmt = $db->prepare(
        "SELECT
            user.id_user, user.nama_user, user.nama_toko, user.deskripsi_toko, user.foto_user,
            alamat.kota,
            alamat.provinsi,
            (SELECT COUNT(*) FROM produk WHERE produk.id_user = user.id_user AND is_ditampilkan = 'true') AS total_produk,
            (SELECT AVG(rating.bintang_rating)
             FROM rating
             JOIN produk ON rating.id_produk = produk.id_produk
             WHERE produk.id_user = user.id_user) AS rata_rata_rating,
            (SELECT COUNT(*) FROM rating
             JOIN produk ON rating.id_produk = produk.id_produk
             WHERE produk.id_user = user.id_user) AS jumlah_rating
        FROM produk
        JOIN user ON produk.id_user = user.id_user
        JOIN alamat ON alamat.id_user = user.id_user
        WHERE produk.id_produk = ? AND alamat.is_toko = 'true'"
    );
    if (!$stmt) {
        error_log('product shop_info prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('i', $id_produk);
    respondProductRows($stmt);
}

function getUserProduct($db, $email)
{
    $stmt = $db->prepare(
        "SELECT produk.*, shhalal.*,
            COUNT(DISTINCT CASE WHEN r.pesan_rating IS NOT NULL AND r.pesan_rating != '' THEN r.id_rating ELSE NULL END) as jumlah_ulasan,
            COUNT(DISTINCT CASE WHEN pesanan.status_pesanan = 'ulas' OR pesanan.status_pesanan = 'selesai' THEN pesanan.id_pesanan ELSE NULL END) AS jumlah_terjual,
            (SELECT COUNT(*) FROM favorite WHERE favorite.id_produk = produk.id_produk) AS jumlah_favorite
        FROM produk
        JOIN shhalal USING (id_shhalal)
        LEFT JOIN rating r ON produk.id_produk = r.id_produk
        JOIN user ON produk.id_user = user.id_user
        LEFT JOIN pesanan ON pesanan.id_produk = produk.id_produk
        WHERE user.email_user = ?
        GROUP BY produk.id_produk
        ORDER BY produk.id_produk DESC"
    );
    if (!$stmt) {
        error_log('product user_product prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('s', $email);
    respondProductRows($stmt);
}

function getMerkshProduct($db, $category)
{
    $stmt = $db->prepare('SELECT * FROM shhalal WHERE kategori_shhalal = ? ORDER BY merek_shhalal ASC');
    if (!$stmt) {
        error_log('product merksh prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('s', $category);
    respondProductRows($stmt);
}

function getShopDashboardProduct($db, $method, $id_user)
{
    $id_user = (int) $id_user;
    if ($method === 'most_sold') {
        $stmt = $db->prepare(
            "SELECT p.*, alamat.kota, shhalal.*,
                COALESCE(AVG(r.bintang_rating), 0) as rating_produk,
                SUM(r.pesan_rating IS NOT NULL) as jumlah_ulasan,
                count(r.id_produk) as jumlah_rating,
                (SELECT COUNT(*) FROM favorite WHERE favorite.id_produk = p.id_produk AND favorite.id_user = ?) as is_favorite,
                (SELECT COUNT(*)
                 FROM pesanan
                 WHERE pesanan.id_produk = p.id_produk
                 AND (pesanan.status_pesanan = 'selesai' OR pesanan.status_pesanan = 'ulas')) AS jumlah_terjual
            FROM produk p
            JOIN shhalal USING(id_shhalal)
            LEFT JOIN rating r ON p.id_produk = r.id_produk
            JOIN alamat ON alamat.id_user = p.id_user
            WHERE alamat.is_toko = 'true' AND p.id_user = ?
            GROUP BY p.id_produk
            ORDER BY `jumlah_terjual` DESC LIMIT 10"
        );
    } elseif ($method === 'all_product_shop_dashboard') {
        $stmt = $db->prepare(
            "SELECT p.*, alamat.kota, shhalal.*,
                COALESCE(AVG(r.bintang_rating), 0) as rating_produk,
                SUM(r.pesan_rating IS NOT NULL) as jumlah_ulasan,
                count(r.id_produk) as jumlah_rating,
                (SELECT COUNT(*) FROM favorite WHERE favorite.id_produk = p.id_produk AND favorite.id_user = ?) as is_favorite,
                (SELECT COUNT(*)
                 FROM pesanan
                 WHERE pesanan.id_produk = p.id_produk
                 AND (pesanan.status_pesanan = 'selesai' OR pesanan.status_pesanan = 'ulas')) AS jumlah_terjual
            FROM produk p
            JOIN shhalal USING(id_shhalal)
            LEFT JOIN rating r ON p.id_produk = r.id_produk
            JOIN alamat ON alamat.id_user = p.id_user
            WHERE alamat.is_toko = 'true' AND p.id_user = ?
            GROUP BY p.id_produk
            ORDER BY p.id_produk DESC"
        );
    } else {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid method']);
        return;
    }

    if (!$stmt) {
        error_log('product dashboard prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }
    $stmt->bind_param('ii', $id_user, $id_user);
    respondProductRows($stmt);
}

$method = $_GET['method'] ?? '';
switch ($method) {
    case 'scroll_left':
        getProductScrollLeft($db, $_GET['sort'] ?? '');
        break;
    case 'get_ulasan':
        getUlasanProduct($db, $_GET['id_produk'] ?? 0);
        break;
    case 'get_product_detail':
        getProductDetail($db, $_GET['id_produk'] ?? 0);
        break;
    case 'shop_info':
        getShopInfo($db, $_GET['id_produk'] ?? 0);
        break;
    case 'user_product':
        getUserProduct($_GET['email'] ?? '');
        break;
    case 'merksh':
        getMerkshProduct($db, $_GET['category'] ?? '');
        break;
    case 'most_sold':
    case 'all_product_shop_dashboard':
        getShopDashboardProduct($db, $method, $_GET['id_user'] ?? 0);
        break;
    default:
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid method']);
        break;
}

$db->close();
