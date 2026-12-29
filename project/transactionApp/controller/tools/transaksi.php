<?php
session_start();
include '../../database/connection.php';

if (empty($_SESSION['login']) || empty($_SESSION['id_user'])) {
    http_response_code(401);
    exit('Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$id_user = (int) $_SESSION['id_user'];

function isValidType($type)
{
    return in_array($type, ['pemasukan', 'pengeluaran'], true);
}

function setNewTransaksi($db, $id_user)
{
    $name = trim($_POST['name'] ?? '');
    $date = trim($_POST['date'] ?? '');
    $total = (int) ($_POST['total'] ?? 0);
    $type = $_POST['type'] ?? '';

    if ($name === '' || $date === '' || $total < 0 || !isValidType($type)) {
        http_response_code(400);
        exit('Invalid input');
    }

    $db->begin_transaction();
    try {
        $stmt = $db->prepare(
            'INSERT INTO transaksi (id_transaksi, id_customer, date_transaksi, name_transaksi, total_transaksi, type_transaksi)
             VALUES (NULL, (SELECT id_customer FROM customers WHERE id_user = ?), ?, ?, ?, ?)'
        );
        if (!$stmt) {
            throw new RuntimeException($db->error);
        }
        $stmt->bind_param('issis', $id_user, $date, $name, $total, $type);
        $stmt->execute();
        $stmt->close();

        $delta = ($type === 'pemasukan') ? $total : -$total;
        $cash = $db->prepare(
            'UPDATE cash SET total_cash = total_cash + ? WHERE id_customer = (SELECT id_customer FROM customers WHERE id_user = ?)'
        );
        if (!$cash) {
            throw new RuntimeException($db->error);
        }
        $cash->bind_param('ii', $delta, $id_user);
        $cash->execute();
        $cash->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        error_log('setNewTransaksi failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Internal server error');
    }
}

function setUpdateTransaksi($db, $id_user, $data)
{
    $id_transaksi = (int) ($data['id'] ?? 0);
    $name = trim($data['name'] ?? '');
    $date = trim($data['date'] ?? '');
    $total = (int) ($data['total'] ?? 0);
    $type = $data['type'] ?? '';

    if ($id_transaksi <= 0 || $name === '' || $date === '' || $total < 0 || !isValidType($type)) {
        http_response_code(400);
        exit('Invalid input');
    }

    $db->begin_transaction();
    try {
        // Read existing record owned by the current user (never trust oldtotal/oldtype from client)
        $select = $db->prepare(
            'SELECT t.id_customer, t.total_transaksi, t.type_transaksi
             FROM transaksi t
             JOIN customers c ON t.id_customer = c.id_customer
             WHERE t.id_transaksi = ? AND c.id_user = ?
             FOR UPDATE'
        );
        if (!$select) {
            throw new RuntimeException($db->error);
        }
        $select->bind_param('ii', $id_transaksi, $id_user);
        $select->execute();
        $existing = $select->get_result()->fetch_assoc();
        $select->close();

        if (!$existing) {
            $db->rollback();
            http_response_code(404);
            exit('Transaction not found');
        }

        $oldSigned = ($existing['type_transaksi'] === 'pemasukan')
            ? (int) $existing['total_transaksi']
            : -(int) $existing['total_transaksi'];
        $newSigned = ($type === 'pemasukan') ? $total : -$total;
        $delta = $newSigned - $oldSigned;

        $stmt = $db->prepare(
            'UPDATE transaksi
             SET name_transaksi = ?, date_transaksi = ?, total_transaksi = ?, type_transaksi = ?
             WHERE id_transaksi = ? AND id_customer = ?'
        );
        if (!$stmt) {
            throw new RuntimeException($db->error);
        }
        $id_customer = (int) $existing['id_customer'];
        $stmt->bind_param('ssisii', $name, $date, $total, $type, $id_transaksi, $id_customer);
        $stmt->execute();
        $stmt->close();

        $cash = $db->prepare('UPDATE cash SET total_cash = total_cash + ? WHERE id_customer = ?');
        if (!$cash) {
            throw new RuntimeException($db->error);
        }
        $cash->bind_param('ii', $delta, $id_customer);
        $cash->execute();
        $cash->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        error_log('setUpdateTransaksi failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Internal server error');
    }
}

function setDeleteTransaksi($db, $id_user)
{
    $id_transaksi = (int) ($_POST['id'] ?? 0);
    if ($id_transaksi <= 0) {
        http_response_code(400);
        exit('Invalid input');
    }

    $db->begin_transaction();
    try {
        // Read existing record owned by the current user before deleting
        $select = $db->prepare(
            'SELECT t.id_customer, t.total_transaksi, t.type_transaksi
             FROM transaksi t
             JOIN customers c ON t.id_customer = c.id_customer
             WHERE t.id_transaksi = ? AND c.id_user = ?
             FOR UPDATE'
        );
        if (!$select) {
            throw new RuntimeException($db->error);
        }
        $select->bind_param('ii', $id_transaksi, $id_user);
        $select->execute();
        $existing = $select->get_result()->fetch_assoc();
        $select->close();

        if (!$existing) {
            $db->rollback();
            http_response_code(404);
            exit('Transaction not found');
        }

        $id_customer = (int) $existing['id_customer'];
        $oldSigned = ($existing['type_transaksi'] === 'pemasukan')
            ? (int) $existing['total_transaksi']
            : -(int) $existing['total_transaksi'];

        $stmt = $db->prepare('DELETE FROM transaksi WHERE id_transaksi = ? AND id_customer = ?');
        if (!$stmt) {
            throw new RuntimeException($db->error);
        }
        $stmt->bind_param('ii', $id_transaksi, $id_customer);
        $stmt->execute();
        $stmt->close();

        $cash = $db->prepare('UPDATE cash SET total_cash = total_cash - ? WHERE id_customer = ?');
        if (!$cash) {
            throw new RuntimeException($db->error);
        }
        $cash->bind_param('ii', $oldSigned, $id_customer);
        $cash->execute();
        $cash->close();

        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        error_log('setDeleteTransaksi failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Internal server error');
    }
}

$action = $_GET['action'] ?? '';
switch ($action) {
    case 'create':
        setNewTransaksi($db, $id_user);
        break;
    case 'update':
        setUpdateTransaksi($db, $id_user, $_POST);
        break;
    case 'delete':
        setDeleteTransaksi($db, $id_user);
        break;
    default:
        http_response_code(400);
        echo 'Invalid action';
        break;
}

$db->close();
