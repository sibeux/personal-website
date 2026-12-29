<?php

include './database/db.php';

header('Content-Type: application/json');

$method = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = $_POST['method'] ?? '';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $method = $_GET['method'] ?? '';
}

function outputJsonFromStmt($stmt)
{
    if (!$stmt->execute()) {
        error_log('search execute failed: ' . $stmt->error);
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

function searchProduct($db)
{
    $search_terms = trim($_GET['search'] ?? '');
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    if ($search_terms === '') {
        echo json_encode([]);
        return;
    }

    $keywords = array_values(array_filter(preg_split('/\s+/', $search_terms)));
    $keywords = array_slice($keywords, 0, 10);

    $match_conditions = [];
    $levenshtein_conditions = [];
    $typo_parts = [];
    $kategori_parts = [];

    $params = [];
    $types = '';

    // Select-list params first
    $params[] = $search_terms;
    $types .= 's';

    foreach ($keywords as $keyword) {
        $typo_parts[] = 'Levenshtein(?, p.nama_produk) + Levenshtein(?, p.deskripsi_produk)';
        $params[] = $keyword;
        $params[] = $keyword;
        $types .= 'ss';
    }

    $params[] = $search_terms;
    $types .= 's';

    foreach ($keywords as $keyword) {
        $kategori_parts[] = 'Levenshtein(?, s.kategori_shhalal)';
        $params[] = $keyword;
        $types .= 's';
    }

    // WHERE-clause params
    foreach ($keywords as $keyword) {
        $match_conditions[] = 'MATCH(p.nama_produk, p.deskripsi_produk) AGAINST (? IN NATURAL LANGUAGE MODE)';
        $params[] = $keyword;
        $types .= 's';

        $match_conditions[] = 'MATCH(s.kategori_shhalal) AGAINST (? IN NATURAL LANGUAGE MODE)';
        $params[] = $keyword;
        $types .= 's';
    }

    foreach ($keywords as $keyword) {
        $levenshtein_conditions[] = 'Levenshtein(?, p.nama_produk) < 5';
        $params[] = $keyword;
        $types .= 's';

        $levenshtein_conditions[] = 'Levenshtein(?, p.deskripsi_produk) < 5';
        $params[] = $keyword;
        $types .= 's';

        $levenshtein_conditions[] = 'Levenshtein(?, s.kategori_shhalal) < 5';
        $params[] = $keyword;
        $types .= 's';
    }

    $params[] = $offset;
    $types .= 'i';

    $match_query = implode(' OR ', $match_conditions);
    $levenshtein_query = implode(' OR ', $levenshtein_conditions);

    $sql = "SELECT p.*, alamat.kota, s.*,
        MATCH(p.nama_produk, p.deskripsi_produk) AGAINST (? IN NATURAL LANGUAGE MODE) AS relevance,
        (" . implode(' + ', $typo_parts) . ") AS typo_distance,
        MATCH(s.kategori_shhalal) AGAINST (? IN NATURAL LANGUAGE MODE) AS kategori_relevance,
        (" . implode(' + ', $kategori_parts) . ") AS kategori_distance,
        IFNULL(ulasan.jumlah_ulasan, 0) AS jumlah_ulasan,
        IFNULL(ulasan.jumlah_rating, 0) AS jumlah_rating,
        COALESCE(rating_avg.rating_produk, 0) AS rating_produk
    FROM produk p
    JOIN shhalal s ON p.id_shhalal = s.id_shhalal
    LEFT JOIN (
        SELECT r.id_produk,
            SUM(r.pesan_rating IS NOT NULL) AS jumlah_ulasan,
            COUNT(r.id_produk) AS jumlah_rating
        FROM rating r
        GROUP BY r.id_produk
    ) AS ulasan ON p.id_produk = ulasan.id_produk
    LEFT JOIN (
        SELECT r.id_produk,
            COALESCE(AVG(r.bintang_rating), 0) AS rating_produk
        FROM rating r
        GROUP BY r.id_produk
    ) AS rating_avg ON p.id_produk = rating_avg.id_produk
    JOIN alamat ON alamat.id_user = p.id_user
    WHERE ($match_query OR $levenshtein_query)
      AND (alamat.is_toko = 'true' AND p.is_ditampilkan = 'true' AND p.stok_produk != 0)
    ORDER BY kategori_relevance DESC, relevance DESC, kategori_distance, typo_distance
    LIMIT 10 OFFSET ?";

    $stmt = $db->prepare($sql);
    if (!$stmt) {
        error_log('search prepare failed: ' . $db->error);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
        return;
    }

    $stmt->bind_param($types, ...$params);
    outputJsonFromStmt($stmt);
}

function sortCategoryProduct($db)
{
    $offset = max(0, (int) ($_GET['offset'] ?? 0));
    $kategori = $_GET['kategori'] ?? 'Semua';

    $baseSql = "SELECT p.*, alamat.kota, s.*,
        IFNULL(ulasan.jumlah_ulasan, 0) AS jumlah_ulasan,
        IFNULL(ulasan.jumlah_rating, 0) AS jumlah_rating,
        COALESCE(rating_avg.rating_produk, 0) AS rating_produk
    FROM produk p
    JOIN shhalal s ON p.id_shhalal = s.id_shhalal
    LEFT JOIN (
        SELECT r.id_produk,
            SUM(r.pesan_rating IS NOT NULL) AS jumlah_ulasan,
            COUNT(r.id_produk) AS jumlah_rating
        FROM rating r
        GROUP BY r.id_produk
    ) AS ulasan ON p.id_produk = ulasan.id_produk
    LEFT JOIN (
        SELECT r.id_produk,
            COALESCE(AVG(r.bintang_rating), 0) AS rating_produk
        FROM rating r
        GROUP BY r.id_produk
    ) AS rating_avg ON p.id_produk = rating_avg.id_produk
    JOIN alamat ON alamat.id_user = p.id_user";

    if ($kategori === 'Semua') {
        $stmt = $db->prepare(
            $baseSql . " WHERE (alamat.is_toko = 'true' AND p.is_ditampilkan = 'true' AND p.stok_produk != 0)
            ORDER BY p.id_produk DESC LIMIT 10 OFFSET ?"
        );
        if (!$stmt) {
            error_log('search category prepare failed: ' . $db->error);
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
            return;
        }
        $stmt->bind_param('i', $offset);
    } else {
        $like = '%' . $kategori . '%';
        $stmt = $db->prepare(
            $baseSql . " WHERE s.kategori_shhalal LIKE ?
              AND (alamat.is_toko = 'true' AND p.is_ditampilkan = 'true' AND p.stok_produk != 0)
            ORDER BY p.id_produk DESC LIMIT 10 OFFSET ?"
        );
        if (!$stmt) {
            error_log('search category prepare failed: ' . $db->error);
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
            return;
        }
        $stmt->bind_param('si', $like, $offset);
    }

    outputJsonFromStmt($stmt);
}

switch ($method) {
    case 'search_product':
        searchProduct($db);
        break;
    case 'sort_category_product':
        sortCategoryProduct($db);
        break;
    default:
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid method']);
        break;
}

$db->close();
