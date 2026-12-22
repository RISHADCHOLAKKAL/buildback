<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
if ($user['role'] === 'admin') {
    set_flash('error', 'Administrator accounts cannot start user chats.');
    redirect(BASE_URL . '/admin/dashboard.php');
}

$uid = (int)$user['id'];
$pdo = db();

$bookingId = (int)($_GET['booking_id'] ?? 0);
$driverId = (int)($_GET['driver_id'] ?? 0);
$materialId = (int)($_GET['material_id'] ?? 0);

// 1. Transport booking chat between requester/linked party and driver
if ($bookingId > 0) {
    $bStmt = $pdo->prepare(
        "SELECT tb.id, tb.booking_code, tb.requester_id, tb.driver_id, tb.transaction_id, tb.status,
                d.user_id AS driver_user_id, t.buyer_id AS tx_buyer_id, t.seller_id AS tx_seller_id
         FROM transport_bookings tb
         LEFT JOIN drivers d ON d.id = tb.driver_id
         LEFT JOIN transactions t ON t.id = tb.transaction_id
         WHERE tb.id = ? LIMIT 1"
    );
    $bStmt->execute([$bookingId]);
    $booking = $bStmt->fetch();

    if (!$booking) {
        set_flash('error', 'Transport booking not found.');
        redirect(BASE_URL . '/chat/inbox.php');
    }

    $isRequester = ((int)$booking['requester_id'] === $uid);
    $isTxBuyer = ($booking['tx_buyer_id'] && (int)$booking['tx_buyer_id'] === $uid);
    $isTxSeller = ($booking['tx_seller_id'] && (int)$booking['tx_seller_id'] === $uid);
    $isAssignedDriver = ($booking['driver_user_id'] && (int)$booking['driver_user_id'] === $uid);

    $myDriverId = 0;
    if ($user['role'] === 'driver') {
        $dSelf = $pdo->prepare('SELECT id FROM drivers WHERE user_id = ? LIMIT 1');
        $dSelf->execute([$uid]);
        $myDriverId = (int)($dSelf->fetchColumn() ?: 0);
    }
    $isOpenRequestDriver = ($myDriverId > 0 && empty($booking['driver_id']) && $booking['status'] === 'Requested');

    if (!$isRequester && !$isTxBuyer && !$isTxSeller && !$isAssignedDriver && !$isOpenRequestDriver) {
        set_flash('error', 'You do not have access to message on this transport booking.');
        redirect(BASE_URL . '/transport/view.php?id=' . $bookingId);
    }

    if ($isAssignedDriver || $isOpenRequestDriver) {
        $chatRequesterId = (int)$booking['requester_id'];
        $chatDriverUserId = $uid;
    } else {
        if (empty($booking['driver_user_id'])) {
            set_flash('info', 'No driver is assigned to this booking yet. Wait for a driver to accept or select a driver.');
            redirect(BASE_URL . '/transport/view.php?id=' . $bookingId);
        }
        $chatRequesterId = $isRequester ? (int)$booking['requester_id'] : $uid;
        $chatDriverUserId = (int)$booking['driver_user_id'];
    }

    if ($chatRequesterId === $chatDriverUserId) {
        set_flash('warning', 'You cannot start a chat with yourself.');
        redirect(BASE_URL . '/transport/view.php?id=' . $bookingId);
    }

    $convId = seed_transport_conversation_if_empty($bookingId, $chatRequesterId, $chatDriverUserId);

    redirect(BASE_URL . '/chat/inbox.php?conv_id=' . (int)$convId);
}

// 2. Direct inquiry chat with a driver from the Driver Directory
if ($driverId > 0) {
    $dStmt = $pdo->prepare('SELECT d.id, d.user_id, u.full_name FROM drivers d INNER JOIN users u ON u.id = d.user_id WHERE d.id = ? LIMIT 1');
    $dStmt->execute([$driverId]);
    $drv = $dStmt->fetch();

    if (!$drv) {
        set_flash('error', 'Driver not found.');
        redirect(BASE_URL . '/driver/directory.php');
    }
    if ((int)$drv['user_id'] === $uid) {
        set_flash('warning', 'You cannot start a chat with yourself.');
        redirect(BASE_URL . '/driver/directory.php');
    }

    $cStmt = $pdo->prepare(
        "SELECT id FROM conversations WHERE conversation_type = 'transport' AND booking_id IS NULL AND buyer_id = ? AND seller_id = ? LIMIT 1"
    );
    $cStmt->execute([$uid, (int)$drv['user_id']]);
    $convId = $cStmt->fetchColumn();

    if (!$convId) {
        $ins = $pdo->prepare(
            "INSERT INTO conversations (conversation_type, booking_id, buyer_id, seller_id) VALUES ('transport', NULL, ?, ?)"
        );
        $ins->execute([$uid, (int)$drv['user_id']]);
        $convId = (int)$pdo->lastInsertId();
    }

    redirect(BASE_URL . '/chat/inbox.php?conv_id=' . (int)$convId);
}

// 3. Material buyer-seller chat
if ($materialId <= 0) {
    redirect(BASE_URL . '/chat/inbox.php');
}

$mStmt = $pdo->prepare('SELECT id, seller_id, title FROM materials WHERE id = ? LIMIT 1');
$mStmt->execute([$materialId]);
$mat = $mStmt->fetch();

if (!$mat) {
    set_flash('error', 'Material not found.');
    redirect(BASE_URL . '/marketplace/browse.php');
}
if ((int)$mat['seller_id'] === $uid) {
    set_flash('warning', 'You cannot start a buyer chat on your own listing.');
    redirect(BASE_URL . '/marketplace/detail.php?id=' . $materialId);
}

$cStmt = $pdo->prepare("SELECT id FROM conversations WHERE conversation_type = 'material' AND material_id = ? AND buyer_id = ? AND seller_id = ? LIMIT 1");
$cStmt->execute([$materialId, $uid, (int)$mat['seller_id']]);
$convId = $cStmt->fetchColumn();

if (!$convId) {
    $ins = $pdo->prepare("INSERT INTO conversations (conversation_type, material_id, buyer_id, seller_id) VALUES ('material', ?, ?, ?)");
    $ins->execute([$materialId, $uid, (int)$mat['seller_id']]);
    $convId = (int)$pdo->lastInsertId();
}

redirect(BASE_URL . '/chat/inbox.php?conv_id=' . (int)$convId);
