<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
require_csrf();
$uid = (int)$user['id'];
$pdo = db();
$action = $_POST['action'] ?? '';

if ($action === 'toggle_availability' && $user['role'] === 'driver') {
    $status = $_POST['availability_status'] ?? 'Available';
    if (!in_array($status, ['Available', 'Busy', 'Offline'], true)) {
        json_response(['success' => false, 'message' => 'Invalid status.'], 400);
    }
    $pdo->prepare('UPDATE drivers SET availability_status = ? WHERE user_id = ?')->execute([$status, $uid]);
    json_response(['success' => true, 'status' => $status, 'message' => 'Availability updated to ' . $status]);
}

$bookingId = (int)($_POST['booking_id'] ?? 0);
if ($bookingId <= 0) {
    json_response(['success' => false, 'message' => 'Invalid booking ID.'], 400);
}

$bStmt = $pdo->prepare(
    'SELECT tb.*, d.user_id AS driver_user_id FROM transport_bookings tb LEFT JOIN drivers d ON d.id = tb.driver_id WHERE tb.id = ? LIMIT 1'
);
$bStmt->execute([$bookingId]);
$booking = $bStmt->fetch();
if (!$booking) {
    json_response(['success' => false, 'message' => 'Booking not found.'], 404);
}

$isRequester = ((int)$booking['requester_id'] === $uid);
$isAssignedDriver = ($booking['driver_user_id'] && (int)$booking['driver_user_id'] === $uid);

$myDriverId = null;
if ($user['role'] === 'driver') {
    $myDriverId = $pdo->query("SELECT id FROM drivers WHERE user_id = {$uid} LIMIT 1")->fetchColumn() ?: null;
}

if ($action === 'send_fare_offer') {
    $fare = (float)($_POST['fare_amount'] ?? 0);
    $msg = trim($_POST['message'] ?? '');
    if ($fare <= 0) {
        json_response(['success' => false, 'message' => 'Please enter a valid fare amount.'], 400);
    }
    if (!$isRequester && !$myDriverId) {
        json_response(['success' => false, 'message' => 'Unauthorized to negotiate this booking.'], 403);
    }

    $offeredRole = $isRequester ? 'requester' : 'driver';
    $pdo->prepare('INSERT INTO transport_offers (booking_id, offered_by, offered_role, fare_amount, message) VALUES (?, ?, ?, ?, ?)')
        ->execute([$bookingId, $uid, $offeredRole, $fare, $msg ?: null]);

    // If open booking and a driver makes an offer, notify requester
    $notifyUser = $isRequester ? (int)$booking['driver_user_id'] : (int)$booking['requester_id'];
    if ($notifyUser > 0) {
        create_notification(
            $notifyUser,
            'transport_fare_offer',
            'Transport Fare Proposal',
            $user['full_name'] . ' proposed a fare of ' . format_currency($fare) . ' for booking ' . $booking['booking_code'],
            BASE_URL . '/transport/view.php?id=' . $bookingId
        );
    }
    json_response(['success' => true, 'message' => 'Fare proposal sent.']);
}

if ($action === 'accept_fare_offer') {
    $offerId = (int)($_POST['offer_id'] ?? 0);
    $oStmt = $pdo->prepare('SELECT * FROM transport_offers WHERE id = ? AND booking_id = ? LIMIT 1');
    $oStmt->execute([$offerId, $bookingId]);
    $offer = $oStmt->fetch();
    if (!$offer || (int)$offer['offered_by'] === $uid) {
        json_response(['success' => false, 'message' => 'Cannot accept this fare offer.'], 400);
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE transport_offers SET status = 'rejected' WHERE booking_id = ? AND id != ?")->execute([$bookingId, $offerId]);
        $pdo->prepare("UPDATE transport_offers SET status = 'accepted' WHERE id = ?")->execute([$offerId]);

        $assignDriverId = $booking['driver_id'];
        if (!$assignDriverId && $offer['offered_role'] === 'driver') {
            $assignDriverId = $pdo->query('SELECT id FROM drivers WHERE user_id = ' . (int)$offer['offered_by'])->fetchColumn() ?: null;
        }

        $pdo->prepare("UPDATE transport_bookings SET agreed_fare = ?, driver_id = ?, status = 'Accepted' WHERE id = ?")
            ->execute([$offer['fare_amount'], $assignDriverId, $bookingId]);
        $pdo->commit();

        create_notification(
            (int)$offer['offered_by'],
            'transport_accepted',
            'Transport Fare Accepted!',
            'Agreed fare of ' . format_currency($offer['fare_amount']) . ' confirmed for ' . $booking['booking_code'],
            BASE_URL . '/transport/view.php?id=' . $bookingId
        );
        json_response(['success' => true, 'message' => 'Fare accepted and booking confirmed!']);
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Failed to accept fare.'], 500);
    }
}

if ($action === 'update_booking_status') {
    $newStatus = $_POST['status'] ?? '';
    $allowed = ['Requested', 'Accepted', 'On the Way', 'Delivered', 'Cancelled'];
    if (!in_array($newStatus, $allowed, true)) {
        json_response(['success' => false, 'message' => 'Invalid booking status.'], 400);
    }

    if ($newStatus === 'Cancelled' && ($isRequester || $isAssignedDriver || $user['role'] === 'admin')) {
        $pdo->prepare("UPDATE transport_bookings SET status = 'Cancelled' WHERE id = ?")->execute([$bookingId]);
        json_response(['success' => true, 'message' => 'Booking cancelled.']);
    }

    if ($user['role'] === 'driver' && $myDriverId) {
        if ($newStatus === 'Accepted' && empty($booking['driver_id'])) {
            $pdo->prepare("UPDATE transport_bookings SET driver_id = ?, agreed_fare = COALESCE(agreed_fare, proposed_fare), status = 'Accepted' WHERE id = ?")
                ->execute([$myDriverId, $bookingId]);
        } elseif ($isAssignedDriver || (int)$booking['driver_id'] === (int)$myDriverId) {
            $pdo->prepare('UPDATE transport_bookings SET status = ? WHERE id = ?')->execute([$newStatus, $bookingId]);
            if ($newStatus === 'Delivered') {
                $pdo->prepare('UPDATE drivers SET total_deliveries = total_deliveries + 1 WHERE id = ?')->execute([(int)$myDriverId]);
            }
        } else {
            json_response(['success' => false, 'message' => 'Booking assigned to another driver.'], 403);
        }

        create_notification(
            (int)$booking['requester_id'],
            'transport_status',
            'Transport Update: ' . $newStatus,
            'Booking ' . $booking['booking_code'] . ' status is now ' . $newStatus . '.',
            BASE_URL . '/transport/view.php?id=' . $bookingId
        );
        json_response(['success' => true, 'message' => 'Booking status updated to ' . $newStatus]);
    }

    json_response(['success' => false, 'message' => 'Unauthorized status transition.'], 403);
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);

