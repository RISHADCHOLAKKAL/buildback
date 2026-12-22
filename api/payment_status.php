<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

if (($_GET['scope'] ?? '') === 'user') {
    json_response([
        'success' => true,
        'signature' => user_payment_state_signature($uid),
    ]);
}

$txId = (int)($_GET['tx_id'] ?? 0);
$bookingId = (int)($_GET['booking_id'] ?? 0);

if ($txId > 0) {
    $stmt = $pdo->prepare('SELECT id, buyer_id, seller_id, status, payment_status, payment_method FROM transactions WHERE id = ? LIMIT 1');
    $stmt->execute([$txId]);
    $tx = $stmt->fetch();
    if (!$tx || ($user['role'] !== 'admin' && (int)$tx['buyer_id'] !== $uid && (int)$tx['seller_id'] !== $uid)) {
        json_response(['success' => false, 'message' => 'Unauthorized.'], 403);
    }

    $bStmt = $pdo->prepare(
        "SELECT id, status, payment_status, payment_method FROM transport_bookings WHERE transaction_id = ? AND status != 'Cancelled' ORDER BY id DESC LIMIT 1"
    );
    $bStmt->execute([$txId]);
    $bk = $bStmt->fetch();

    json_response([
        'success' => true,
        'status' => $tx['status'],
        'payment_status' => $tx['payment_status'] ?? 'unpaid',
        'payment_method' => $tx['payment_method'] ?? 'Cash',
        'booking_status' => $bk['status'] ?? null,
        'booking_payment_status' => $bk['payment_status'] ?? null,
    ]);
}

if ($bookingId > 0) {
    $stmt = $pdo->prepare(
        'SELECT tb.id, tb.requester_id, tb.transaction_id, tb.status, tb.payment_status, tb.payment_method, d.user_id AS driver_user_id
         FROM transport_bookings tb
         LEFT JOIN drivers d ON d.id = tb.driver_id
         WHERE tb.id = ? LIMIT 1'
    );
    $stmt->execute([$bookingId]);
    $bk = $stmt->fetch();
    if (!$bk) {
        json_response(['success' => false, 'message' => 'Not found.'], 404);
    }

    $allowed = ($user['role'] === 'admin')
        || ((int)$bk['requester_id'] === $uid)
        || (!empty($bk['driver_user_id']) && (int)$bk['driver_user_id'] === $uid);
    if (!$allowed && !empty($bk['transaction_id'])) {
        $txP = $pdo->prepare('SELECT buyer_id, seller_id FROM transactions WHERE id = ? LIMIT 1');
        $txP->execute([(int)$bk['transaction_id']]);
        $txRow = $txP->fetch();
        if ($txRow && ((int)$txRow['buyer_id'] === $uid || (int)$txRow['seller_id'] === $uid)) {
            $allowed = true;
        }
    }
    if (!$allowed) {
        json_response(['success' => false, 'message' => 'Unauthorized.'], 403);
    }

    json_response([
        'success' => true,
        'status' => $bk['status'],
        'payment_status' => $bk['payment_status'] ?? 'unpaid',
        'payment_method' => $bk['payment_method'] ?? 'Cash',
    ]);
}

json_response(['success' => false, 'message' => 'Missing tx_id or booking_id.'], 400);
