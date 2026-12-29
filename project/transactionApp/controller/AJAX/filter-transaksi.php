<?php
session_start();
include '../../database/connection.php';
include '../../model/transaksi.php';

if (empty($_SESSION['login']) || empty($_SESSION['id_user'])) {
    http_response_code(401);
    exit('Unauthorized');
}

$id_user = (int) $_SESSION['id_user'];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function setAjaxTransaksi($db, $id_user, $type)
{
    $stmt = $db->prepare(
        'SELECT transaksi.* FROM transaksi
         JOIN customers ON transaksi.id_customer = customers.id_customer
         JOIN users ON customers.id_user = users.id_user
         WHERE users.id_user = ? AND type_transaksi LIKE ?'
    );
    if (!$stmt) {
        error_log('filter-transaksi prepare failed: ' . $db->error);
        http_response_code(500);
        exit('Internal server error');
    }

    $likeType = '%' . $type . '%';
    $stmt->bind_param('is', $id_user, $likeType);
    $stmt->execute();
    $result = $stmt->get_result();

    $index = 1;
    while ($row = $result->fetch_assoc()) {
        $transaksi = new Transaksi(
            $row['id_transaksi'],
            $row['id_customer'],
            $row['date_transaksi'],
            $row['name_transaksi'],
            $row['total_transaksi'],
            $row['type_transaksi']
        );

        $color_type = $row['type_transaksi'] === 'pemasukan' ? 'bg-green-300' : 'bg-red-300';
        $type_name = e(ucwords($transaksi->getTypeTransaksi()));
        $formatted_number = number_format((float) $transaksi->getTotalTransaksi(), 0, '', '.');
        $safe_name = e($transaksi->getNameTransaksi());
        $safe_date = e($transaksi->getDateTransaksi());
        $safe_id = (int) $transaksi->getIdTransaksi();
        $safe_type = e($transaksi->getTypeTransaksi());
        $safe_total = e($transaksi->getTotalTransaksi());

        echo "<tr>
                            <td class='pr-6'>{$safe_name}</td>
                            <td class='px-5'>{$safe_date}</td>
                            <td class='px-6' flex><div class='{$color_type} px-2 mx-1 rounded-md'>{$type_name}</div></td>
                            <td class='px-6'>Rp{$formatted_number}</td>
                            <td class='px-6 flex'>
                                <div class='bg-yellow-300 px-2 mx-1 rounded-md'><button class='edit' data-id='{$safe_id}'>Edit</button></div>
                                <div class='bg-red-500 px-2 mx-1 rounded-md'><button class='delete' data-id='{$safe_id}'
                            data-type='{$safe_type}'
                            data-total='{$safe_total}'>Delete</button></div>
                            </td>
                    </tr>";
        $index++;
    }
    $stmt->close();

    if ($index === 1) {
        echo "<tr>
                        <td class='pr-6'>No Data</td>
                        <td class='px-5'>No Data</td>
                        <td class='px-6'>No Data</td>
                        <td class='px-6'>No Data</td>
                        <td class='px-6'>No Data</td>
                    </tr>";
    }

    $db->close();
}

$filterType = $_GET['type'] ?? 'all';
switch ($filterType) {
    case 'all':
        setAjaxTransaksi($db, $id_user, 'pe');
        break;
    case 'pemasukan':
        setAjaxTransaksi($db, $id_user, 'pemasukan');
        break;
    case 'pengeluaran':
        setAjaxTransaksi($db, $id_user, 'pengeluaran');
        break;
    default:
        http_response_code(400);
        echo 'Invalid filter type';
        break;
}
