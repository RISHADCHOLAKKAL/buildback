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

// Allow either Buyer or Seller of the linked transaction to manage/change driver
$isLinkedParty = false;
$isTxBuyer = false;
if (!empty($booking['transaction_id'])) {
    $txPartyStmt = $pdo->prepare('SELECT buyer_id, seller_id FROM transactions WHERE id = ? LIMIT 1');
    $txPartyStmt->execute([(int)$booking['transaction_id']]);
    $txParty = $txPartyStmt->fetch();
    if ($txParty) {
        $isTxBuyer = ((int)$txParty['buyer_id'] === $uid);
        $isLinkedParty = ($isTxBuyer || (int)$txParty['seller_id'] === $uid);
    }
}

$myDriverId = null;
if ($user['role'] === 'driver') {
    $myDriverId = $pdo->query("SELECT id FROM drivers WHERE user_id = {$uid} LIMIT 1")->fetchColumn() ?: null;
}

if ($action === 'change_driver') {
    if (!$isRequester && !$isLinkedParty && $user['role'] !== 'admin') {
        json_response(['success' => false, 'message' => 'Only the buyer, seller, or booking requester can change the driver.'], 403);
    }
    if (in_array($booking['status'], ['Delivered', 'Cancelled'], true)) {
        json_response(['success' => false, 'message' => 'Cannot change driver after booking is ' . $booking['status'] . '.'], 400);
    }
    if (($booking['payment_status'] ?? 'unpaid') === 'paid') {
        json_response(['success' => false, 'message' => 'Cannot change driver after delivery fare payment is already confirmed as Paid.'], 400);
    }

    $newDriverRaw = $_POST['driver_id'] ?? '';
    $newDriverId = ($newDriverRaw !== '' && (int)$newDriverRaw > 0) ? (int)$newDriverRaw : null;

    if ($newDriverId !== null) {
        $dCheck = $pdo->prepare('SELECT d.id, d.user_id, u.full_name FROM drivers d INNER JOIN users u ON u.id = d.user_id WHERE d.id = ? LIMIT 1');
        $dCheck->execute([$newDriverId]);
        $newDrv = $dCheck->fetch();
        if (!$newDrv) {
            json_response(['success' => false, 'message' => 'Selected driver not found.'], 404);
        }
    }

    $oldDriverUserId = (int)($booking['driver_user_id'] ?? 0);
    $newStatus = 'Requested';
    $pdo->prepare("UPDATE transport_bookings SET driver_id = ?, agreed_fare = NULL, status = ?, payment_status = 'unpaid', payment_reference = NULL WHERE id = ?")
        ->execute([$newDriverId, $newStatus, $bookingId]);

    if ($oldDriverUserId > 0 && (!$newDriverId || (int)$newDrv['user_id'] !== $oldDriverUserId)) {
        create_notification(
            $oldDriverUserId,
            'transport_reassigned',
            'Booking Reassigned',
            'Booking ' . $booking['booking_code'] . ' has been reassigned to another driver.',
            BASE_URL . '/driver/bookings.php'
        );
    }
    if ($newDriverId !== null && (int)$newDrv['user_id'] !== $oldDriverUserId) {
        if ((int)$newDrv['user_id'] !== (int)$booking['requester_id']) {
            seed_transport_conversation_if_empty($bookingId, (int)$booking['requester_id'], (int)$newDrv['user_id']);
        }
        create_notification(
            (int)$newDrv['user_id'],
            'transport_request',
            'New Transport Booking Assigned',
            $user['full_name'] . ' assigned booking ' . $booking['booking_code'] . ' to you.',
            BASE_URL . '/transport/view.php?id=' . $bookingId
        );
    }

    json_response([
        'success' => true,
        'message' => $newDriverId ? ('Driver changed to ' . $newDrv['full_name'] . '.') : 'Booking reopened to any available driver.',
    ]);
}

if ($action === 'send_booking_message') {
    $msg = trim($_POST['message'] ?? '');
    if ($msg === '') {
        json_response(['success' => false, 'message' => 'Message cannot be empty.'], 400);
    }
    $isOpenRequestDriver = ($myDriverId && empty($booking['driver_id']) && $booking['status'] === 'Requested');
    if (!$isRequester && !$isAssignedDriver && !$isTxBuyer && !$isLinkedParty && !$isOpenRequestDriver) {
        json_response(['success' => false, 'message' => 'Unauthorized to message on this booking.'], 403);
    }

    if ($isAssignedDriver || $isOpenRequestDriver) {
        $chatRequesterId = (int)$booking['requester_id'];
        $chatDriverUserId = $uid;
    } else {
        if (empty($booking['driver_user_id'])) {
            json_response(['success' => false, 'message' => 'No driver is assigned to this booking yet.'], 400);
        }
        $chatRequesterId = $isRequester ? (int)$booking['requester_id'] : $uid;
        $chatDriverUserId = (int)$booking['driver_user_id'];
    }

    if ($chatRequesterId === $chatDriverUserId) {
        json_response(['success' => false, 'message' => 'Cannot message yourself on this booking.'], 400);
    }

    $cStmt = $pdo->prepare("SELECT id FROM conversations WHERE conversation_type = 'transport' AND booking_id = ? AND buyer_id = ? AND seller_id = ? LIMIT 1");
    $cStmt->execute([$bookingId, $chatRequesterId, $chatDriverUserId]);
    $convId = (int)($cStmt->fetchColumn() ?: 0);

    if ($convId <= 0) {
        $pdo->prepare("INSERT INTO conversations (conversation_type, booking_id, buyer_id, seller_id) VALUES ('transport', ?, ?, ?)")
            ->execute([$bookingId, $chatRequesterId, $chatDriverUserId]);
        $convId = (int)$pdo->lastInsertId();
    }

    $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'text', ?)")
        ->execute([$convId, $uid, $msg]);
    $pdo->prepare('UPDATE conversations SET last_message_at = NOW() WHERE id = ?')->execute([$convId]);

    $notifyUser = ($uid === $chatDriverUserId) ? $chatRequesterId : $chatDriverUserId;
    if ($notifyUser > 0) {
        create_notification(
            $notifyUser,
            'new_message',
            'Message on ' . $booking['booking_code'],
            $user['full_name'] . ': ' . mb_substr($msg, 0, 120),
            BASE_URL . '/chat/inbox.php?conv_id=' . $convId
        );
    }
    json_response(['success' => true, 'message' => 'Message sent!', 'conv_id' => $convId]);
}

if ($action === 'send_fare_offer') {
    $fare = (float)($_POST['fare_amount'] ?? 0);
    $msg = trim($_POST['message'] ?? '');
    if ($fare <= 0) {
        json_response(['success' => false, 'message' => 'Please enter a valid fare amount.'], 400);
    }
    if (!$isRequester && !$isTxBuyer && !$isLinkedParty && !$myDriverId) {
        json_response(['success' => false, 'message' => 'Unauthorized to negotiate this booking.'], 403);
    }

    $priorCountStmt = $pdo->prepare('SELECT COUNT(*) FROM transport_offers WHERE booking_id = ? AND fare_amount > 0');
    $priorCountStmt->execute([$bookingId]);
    $hasPriorOffer = ((int)$priorCountStmt->fetchColumn() > 0);

    $isRequesterSide = ($isRequester || $isTxBuyer || $isLinkedParty) && !$isAssignedDriver;
    $offeredRole = $isRequesterSide ? 'requester' : 'driver';
    $pdo->prepare('INSERT INTO transport_offers (booking_id, offered_by, offered_role, fare_amount, message) VALUES (?, ?, ?, ?, ?)')
        ->execute([$bookingId, $uid, $offeredRole, $fare, $msg ?: null]);
    $fareOfferId = (int)$pdo->lastInsertId();

    $convId = 0;
    if ($isRequesterSide) {
        if (!empty($booking['driver_user_id'])) {
            $chatReqId = $isRequester ? (int)$booking['requester_id'] : $uid;
            $chatDrvUid = (int)$booking['driver_user_id'];
            $msgType = $hasPriorOffer ? 'counteroffer' : 'offer';
            $label = $hasPriorOffer ? 'Counter Fare Offer' : 'Proposed Transport Fare';
            $offerBody = "{$label}: " . format_currency($fare) . ($msg !== '' ? " — {$msg}" : '');
            $convId = post_transport_chat_event($bookingId, $chatReqId, $chatDrvUid, $uid, $msgType, $offerBody, $fareOfferId, true);
        }
    } else {
        $chatReqId = (int)$booking['requester_id'];
        $chatDrvUid = $uid;
        $msgType = $hasPriorOffer ? 'counteroffer' : 'offer';
        $label = $hasPriorOffer ? 'Counter Fare Offer' : 'Proposed Transport Fare';
        $offerBody = "{$label}: " . format_currency($fare) . ($msg !== '' ? " — {$msg}" : '');
        $convId = post_transport_chat_event($bookingId, $chatReqId, $chatDrvUid, $uid, $msgType, $offerBody, $fareOfferId, true);
    }

    // If open booking and a driver makes an offer, notify requester
    $notifyUser = $isRequesterSide ? (int)($booking['driver_user_id'] ?? 0) : (int)$booking['requester_id'];
    if ($notifyUser > 0) {
        create_notification(
            $notifyUser,
            'transport_fare_offer',
            'Transport Fare Proposal',
            $user['full_name'] . ' proposed a fare of ' . format_currency($fare) . ' for booking ' . $booking['booking_code'],
            $convId > 0 ? (BASE_URL . '/chat/inbox.php?conv_id=' . $convId) : (BASE_URL . '/transport/view.php?id=' . $bookingId)
        );
    }
    json_response(['success' => true, 'message' => 'Fare proposal sent.', 'offer_id' => $fareOfferId, 'conv_id' => $convId]);
}

if ($action === 'accept_fare_offer') {
    $offerId = (int)($_POST['offer_id'] ?? 0);
    $oStmt = $pdo->prepare('SELECT * FROM transport_offers WHERE id = ? AND booking_id = ? LIMIT 1');
    $oStmt->execute([$offerId, $bookingId]);
    $offer = $oStmt->fetch();
    if (!$offer || (int)$offer['offered_by'] === $uid || $offer['status'] !== 'pending') {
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

        $resolvedDrvUid = (int)($booking['driver_user_id'] ?? 0);
        if (!$resolvedDrvUid && $assignDriverId) {
            $resolvedDrvUid = (int)($pdo->query('SELECT user_id FROM drivers WHERE id = ' . (int)$assignDriverId)->fetchColumn() ?: 0);
        }
        $convId = 0;
        if ($resolvedDrvUid > 0 && (int)$booking['requester_id'] !== $resolvedDrvUid) {
            $convId = post_transport_chat_event(
                $bookingId,
                (int)$booking['requester_id'],
                $resolvedDrvUid,
                $uid,
                'system',
                "Fare ACCEPTED by {$user['full_name']}! Agreed transport fare: " . format_currency($offer['fare_amount']) . " for booking {$booking['booking_code']}.",
                $offerId,
                true
            );
        }

        create_notification(
            (int)$offer['offered_by'],
            'transport_accepted',
            'Transport Fare Accepted!',
            'Agreed fare of ' . format_currency($offer['fare_amount']) . ' confirmed for ' . $booking['booking_code'],
            $convId > 0 ? (BASE_URL . '/chat/inbox.php?conv_id=' . $convId) : (BASE_URL . '/transport/view.php?id=' . $bookingId)
        );
        json_response(['success' => true, 'message' => 'Fare accepted and booking confirmed!']);
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Failed to accept fare.'], 500);
    }
}

if ($action === 'mark_delivery_paid') {
    if (!$isRequester && !$isTxBuyer) {
        json_response(['success' => false, 'message' => 'Only the buyer or booking requester can record delivery payment.'], 403);
    }
    if (!in_array($booking['status'], ['Accepted', 'On the Way'], true)) {
        json_response(['success' => false, 'message' => 'Payment can only be made after the driver accepts the booking.'], 400);
    }
    $method = $_POST['payment_method'] ?? 'Cash';
    if (!in_array($method, ['Cash', 'UPI', 'Bank Transfer'], true)) $method = 'Cash';
    $ref = trim($_POST['payment_reference'] ?? '');
    $isCash = ($method === 'Cash');

    if ($isCash) {
        $pdo->prepare("UPDATE transport_bookings SET payment_method = ?, payment_status = 'marked_paid', payment_reference = ? WHERE id = ?")
            ->execute([$method, $ref ?: null, $bookingId]);
    } else {
        $pdo->prepare("UPDATE transport_bookings SET payment_method = ?, payment_status = 'paid', payment_reference = ?, paid_at = NOW() WHERE id = ?")
            ->execute([$method, $ref ?: null, $bookingId]);
    }

    if (!empty($booking['driver_user_id'])) {
        $fareFormatted = format_currency($booking['agreed_fare'] ?? $booking['proposed_fare']);
        if ($isCash) {
            post_transport_chat_event(
                $bookingId,
                (int)$booking['requester_id'],
                (int)$booking['driver_user_id'],
                $uid,
                'system',
                "Delivery fare of {$fareFormatted} marked as paid in Cash" . ($ref !== '' ? " (Note: {$ref})" : '') . " by {$user['full_name']}. Please confirm receipt using the confirmation switch.",
                null,
                true
            );
            create_notification(
                (int)$booking['driver_user_id'],
                'delivery_payment_marked',
                'Cash Fare Payment Marked',
                $user['full_name'] . ' marked ' . $fareFormatted . ' paid in Cash for ' . $booking['booking_code'] . '. Please confirm receipt.',
                BASE_URL . '/transport/view.php?id=' . $bookingId
            );
        } else {
            post_transport_chat_event(
                $bookingId,
                (int)$booking['requester_id'],
                (int)$booking['driver_user_id'],
                $uid,
                'system',
                "Delivery fare of {$fareFormatted} paid via {$method}" . ($ref !== '' ? " (Ref: {$ref})" : '') . " by {$user['full_name']} — Automatically verified & marked Paid.",
                null,
                true
            );
            create_notification(
                (int)$booking['driver_user_id'],
                'delivery_payment_confirmed',
                'Delivery Fare Paid (' . $method . ')',
                $user['full_name'] . ' paid ' . $fareFormatted . ' via ' . $method . ' for ' . $booking['booking_code'] . '. Marked Paid automatically.',
                BASE_URL . '/transport/view.php?id=' . $bookingId
            );
        }
    }
    json_response([
        'success' => true,
        'payment_status' => $isCash ? 'marked_paid' : 'paid',
        'message' => $isCash
            ? 'Cash payment recorded. Waiting for driver confirmation switch.'
            : "Paid via {$method}! Automatically marked Paid for both you and the driver.",
    ]);
}

if ($action === 'confirm_delivery_payment') {
    if (!$isAssignedDriver) {
        json_response(['success' => false, 'message' => 'Only the assigned driver can confirm fare receipt.'], 403);
    }
    if (!in_array($booking['status'], ['Accepted', 'On the Way'], true)) {
        json_response(['success' => false, 'message' => 'Invalid booking status for payment confirmation.'], 400);
    }
    $pdo->prepare("UPDATE transport_bookings SET payment_status = 'paid', paid_at = NOW() WHERE id = ?")->execute([$bookingId]);
    post_transport_chat_event(
        $bookingId,
        (int)$booking['requester_id'],
        $uid,
        $uid,
        'system',
        "Driver {$user['full_name']} confirmed receiving delivery fare of " . format_currency($booking['agreed_fare'] ?? $booking['proposed_fare']) . " for {$booking['booking_code']}.",
        null,
        true
    );
    create_notification(
        (int)$booking['requester_id'],
        'delivery_payment_confirmed',
        'Driver Confirmed Fare Payment!',
        'Driver confirmed receiving ' . format_currency($booking['agreed_fare'] ?? $booking['proposed_fare']) . ' for ' . $booking['booking_code'] . '.',
        BASE_URL . '/transport/view.php?id=' . $bookingId
    );
    json_response(['success' => true, 'message' => 'Fare payment confirmed! You can now mark the booking Delivered.']);
}

if ($action === 'update_booking_status') {
    $newStatus = $_POST['status'] ?? '';
    $allowed = ['Requested', 'Accepted', 'On the Way', 'Delivered', 'Cancelled'];
    if (!in_array($newStatus, $allowed, true)) {
        json_response(['success' => false, 'message' => 'Invalid booking status.'], 400);
    }

    if ($newStatus === 'Cancelled' && ($isRequester || $isAssignedDriver || $user['role'] === 'admin')) {
        $pdo->prepare("UPDATE transport_bookings SET status = 'Cancelled' WHERE id = ?")->execute([$bookingId]);
        if (!empty($booking['driver_user_id'])) {
            post_transport_chat_event(
                $bookingId,
                (int)$booking['requester_id'],
                (int)$booking['driver_user_id'],
                $uid,
                'system',
                "Booking {$booking['booking_code']} was cancelled by {$user['full_name']}.",
                null,
                true
            );
        }
        json_response(['success' => true, 'message' => 'Booking cancelled.']);
    }

    if ($user['role'] === 'driver' && $myDriverId) {
        $wasUnassignedAccept = false;
        if ($newStatus === 'Accepted' && empty($booking['driver_id'])) {
            $pdo->prepare("UPDATE transport_bookings SET driver_id = ?, agreed_fare = COALESCE(agreed_fare, proposed_fare), status = 'Accepted' WHERE id = ?")
                ->execute([$myDriverId, $bookingId]);
            $wasUnassignedAccept = true;
        } elseif ($isAssignedDriver || (int)$booking['driver_id'] === (int)$myDriverId) {
            if ($newStatus === 'Delivered' && ($booking['payment_status'] ?? 'unpaid') !== 'paid') {
                json_response(['success' => false, 'message' => 'Delivery payment must be confirmed as Paid before marking Delivered.'], 400);
            }
            // Verify 4-digit delivery handover OTP if one was generated on the booking (Feature #2)
            if ($newStatus === 'Delivered' && !empty($booking['driver_notes'])) {
                $noteData = json_decode((string)$booking['driver_notes'], true);
                if (is_array($noteData) && !empty($noteData['delivery_otp'])) {
                    $enteredOtp = trim((string)($_POST['delivery_otp'] ?? ''));
                    if ($enteredOtp !== (string)$noteData['delivery_otp']) {
                        json_response(['success' => false, 'message' => 'Invalid 4-digit Delivery Handover OTP. Ask the buyer for the code on their tracking page.'], 400);
                    }
                }
            }
            $pdo->prepare('UPDATE transport_bookings SET status = ? WHERE id = ?')->execute([$newStatus, $bookingId]);
            if ($newStatus === 'Delivered') {
                $pdo->prepare('UPDATE drivers SET total_deliveries = total_deliveries + 1 WHERE id = ?')->execute([(int)$myDriverId]);

                // Automatically complete the linked material transaction when delivery is confirmed
                if (!empty($booking['transaction_id'])) {
                    $txInfo = $pdo->prepare('SELECT id, material_id, buyer_id, seller_id, transaction_code, status FROM transactions WHERE id = ? LIMIT 1');
                    $txInfo->execute([(int)$booking['transaction_id']]);
                    $linkedTx = $txInfo->fetch();
                    if ($linkedTx && $linkedTx['status'] !== 'completed' && $linkedTx['status'] !== 'cancelled') {
                        $pdo->prepare("UPDATE transactions SET status = 'completed', completed_at = NOW(), payment_status = 'paid', paid_at = COALESCE(paid_at, NOW()) WHERE id = ?")
                            ->execute([(int)$linkedTx['id']]);
                        $pdo->prepare("UPDATE materials SET status = IF(available_stock <= 0, 'Sold', 'Available') WHERE id = ?")
                            ->execute([(int)$linkedTx['material_id']]);
                        foreach (array_unique([(int)$linkedTx['buyer_id'], (int)$linkedTx['seller_id']]) as $partyUid) {
                            create_notification(
                                $partyUid,
                                'order_completed',
                                'Delivery Confirmed — Order Completed!',
                                'Booking ' . $booking['booking_code'] . ' was delivered. Order ' . $linkedTx['transaction_code'] . ' is now fully completed.',
                                BASE_URL . '/pages/order_flow.php?tx_id=' . (int)$linkedTx['id']
                            );
                        }
                    }
                }
            }
        } else {
            json_response(['success' => false, 'message' => 'Booking assigned to another driver.'], 403);
        }

        if ($wasUnassignedAccept) {
            seed_transport_conversation_if_empty($bookingId, (int)$booking['requester_id'], $uid);
        }
        post_transport_chat_event(
            $bookingId,
            (int)$booking['requester_id'],
            $uid,
            $uid,
            'system',
            "Booking {$booking['booking_code']} status updated to {$newStatus} by {$user['full_name']}.",
            null,
            true
        );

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

