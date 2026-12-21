<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
require_csrf();
$uid = (int)$user['id'];
$pdo = db();

$action = $_POST['action'] ?? '';
$convId = (int)($_POST['conv_id'] ?? 0);

if ($action === 'create_offer' || $action === 'counter_offer') {
    $convStmt = $pdo->prepare(
        'SELECT c.*, m.title AS material_title, m.available_stock FROM conversations c INNER JOIN materials m ON m.id = c.material_id WHERE c.id = ? AND (c.buyer_id = ? OR c.seller_id = ?) LIMIT 1'
    );
    $convStmt->execute([$convId, $uid, $uid]);
    $conv = $convStmt->fetch();
    if (!$conv) {
        json_response(['success' => false, 'message' => 'Conversation not found.'], 404);
    }

    $qty = max(0.01, (float)($_POST['quantity'] ?? 1));
    $unitPrice = max(0.01, (float)($_POST['unit_price'] ?? 0));
    $notes = trim($_POST['notes'] ?? '');
    $expHours = max(1, (int)($_POST['expires_hours'] ?? (int)get_setting('offer_expiry_hours', '48')));
    $totalPrice = round($qty * $unitPrice, 2);
    $expiresAt = date('Y-m-d H:i:s', time() + $expHours * 3600);

    $pdo->beginTransaction();
    try {
        if ($action === 'counter_offer') {
            $origOfferId = (int)($_POST['offer_id'] ?? 0);
            $origStmt = $pdo->prepare('SELECT * FROM offers WHERE id = ? AND conversation_id = ? LIMIT 1');
            $origStmt->execute([$origOfferId, $convId]);
            $origOffer = $origStmt->fetch();
            if (!$origOffer) {
                $pdo->rollBack();
                json_response(['success' => false, 'message' => 'Original offer not found.'], 404);
            }
            if ((int)$origOffer['offered_by'] === $uid) {
                $pdo->rollBack();
                json_response(['success' => false, 'message' => 'You cannot counter your own offer.'], 400);
            }
            if ($origOffer['status'] !== 'pending') {
                $pdo->rollBack();
                json_response(['success' => false, 'message' => 'This offer has already been ' . $origOffer['status'] . '.'], 400);
            }
            if (strtotime($origOffer['expires_at']) <= time()) {
                $pdo->prepare("UPDATE offers SET status = 'expired' WHERE id = ?")->execute([$origOfferId]);
                $pdo->commit();
                json_response(['success' => false, 'message' => 'This offer has expired.'], 400);
            }
            $pdo->prepare("UPDATE offers SET status = 'countered', responded_at = NOW() WHERE id = ? AND conversation_id = ?")->execute([$origOfferId, $convId]);
        }

        $offStmt = $pdo->prepare(
            "INSERT INTO offers (conversation_id, material_id, buyer_id, seller_id, offered_by, quantity, unit_price, total_price, notes, status, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)"
        );
        $offStmt->execute([
            $convId, (int)$conv['material_id'], (int)$conv['buyer_id'], (int)$conv['seller_id'],
            $uid, $qty, $unitPrice, $totalPrice, $notes ?: null, $expiresAt
        ]);
        $offerId = (int)$pdo->lastInsertId();

        $msgType = ($action === 'counter_offer') ? 'counteroffer' : 'offer';
        $label = ($action === 'counter_offer') ? 'Counteroffer' : 'Price Offer';
        $body = "{$label}: {$qty} units @ " . format_currency($unitPrice) . " (Total: " . format_currency($totalPrice) . ")" . ($notes ? " — {$notes}" : '');

        $pdo->prepare('INSERT INTO messages (conversation_id, sender_id, message_type, body, offer_id) VALUES (?, ?, ?, ?, ?)')
            ->execute([$convId, $uid, $msgType, $body, $offerId]);
        $pdo->prepare('UPDATE conversations SET last_message_at = NOW() WHERE id = ?')->execute([$convId]);

        $pdo->commit();

        $recipientId = ((int)$conv['buyer_id'] === $uid) ? (int)$conv['seller_id'] : (int)$conv['buyer_id'];
        create_notification(
            $recipientId,
            'offer_received',
            "{$label} on {$conv['material_title']}",
            $user['full_name'] . " proposed " . format_currency($totalPrice) . " for {$qty} units.",
            BASE_URL . '/chat/inbox.php?conv_id=' . $convId
        );

        json_response(['success' => true, 'offer_id' => $offerId, 'message' => "{$label} sent!"]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Failed to create offer.'], 500);
    }
}

if ($action === 'accept_offer' || $action === 'reject_offer') {
    $offerId = (int)($_POST['offer_id'] ?? 0);
    $offStmt = $pdo->prepare(
        'SELECT o.*, m.title AS material_title FROM offers o INNER JOIN materials m ON m.id = o.material_id WHERE o.id = ? AND (o.buyer_id = ? OR o.seller_id = ?) LIMIT 1'
    );
    $offStmt->execute([$offerId, $uid, $uid]);
    $offer = $offStmt->fetch();

    if (!$offer) {
        json_response(['success' => false, 'message' => 'Offer not found.'], 404);
    }
    if ((int)$offer['offered_by'] === $uid) {
        json_response(['success' => false, 'message' => 'You cannot accept/reject your own offer.'], 400);
    }
    if (strtotime($offer['expires_at']) <= time()) {
        $pdo->prepare("UPDATE offers SET status = 'expired' WHERE id = ?")->execute([$offerId]);
        json_response(['success' => false, 'message' => 'This offer has expired.'], 400);
    }
    if ($offer['status'] !== 'pending') {
        json_response(['success' => false, 'message' => 'Offer is already ' . $offer['status'] . '.'], 400);
    }

    $pdo->beginTransaction();
    try {
        if ($action === 'accept_offer') {
            $dupTx = $pdo->prepare('SELECT id FROM transactions WHERE offer_id = ? LIMIT 1');
            $dupTx->execute([$offerId]);
            $existingTxId = (int)$dupTx->fetchColumn();
            if ($existingTxId > 0) {
                $pdo->rollBack();
                json_response(['success' => true, 'message' => 'This offer was already accepted. Opening your order.', 'tx_id' => $existingTxId]);
            }

            $pdo->prepare("UPDATE offers SET status = 'accepted', responded_at = NOW() WHERE id = ?")->execute([$offerId]);

            // Create pending confirmation transaction for Buyer + Seller final agreement
            $txCode = 'TX-BB-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            $buyerConfirmed = ((int)$offer['buyer_id'] === $uid) ? 1 : 0;
            $sellerConfirmed = ((int)$offer['seller_id'] === $uid) ? 1 : 0;

            $pdo->prepare(
                "INSERT INTO transactions (transaction_code, material_id, offer_id, buyer_id, seller_id, agreed_quantity, agreed_unit_price, total_amount, buyer_confirmed, seller_confirmed, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_confirmation')"
            )->execute([
                $txCode, (int)$offer['material_id'], $offerId, (int)$offer['buyer_id'], (int)$offer['seller_id'],
                $offer['quantity'], $offer['unit_price'], $offer['total_price'], $buyerConfirmed, $sellerConfirmed
            ]);
            $newTxId = (int)$pdo->lastInsertId();

            $sysBody = "Offer ACCEPTED by {$user['full_name']}! Order {$txCode} created for " . format_currency($offer['total_price']) . ". Proceed to the 4-Step Order & Payment Flow.";
            $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, message_type, body, offer_id) VALUES (?, ?, 'system', ?, ?)")
                ->execute([(int)$offer['conversation_id'], $uid, $sysBody, $offerId]);
            $pdo->prepare('UPDATE conversations SET last_message_at = NOW() WHERE id = ?')->execute([(int)$offer['conversation_id']]);
            $pdo->commit();

            create_notification(
                (int)$offer['offered_by'],
                'offer_accepted',
                'Offer Accepted!',
                "Your offer of " . format_currency($offer['total_price']) . " for {$offer['material_title']} was accepted. Open the 4-Step Flow to confirm and pay.",
                BASE_URL . '/pages/order_flow.php?tx_id=' . $newTxId
            );

            json_response(['success' => true, 'tx_id' => $newTxId, 'message' => 'Offer accepted! Proceed to 4-Step Order Flow for final confirmation.']);
        } else {
            $pdo->prepare("UPDATE offers SET status = 'rejected', responded_at = NOW() WHERE id = ?")->execute([$offerId]);
            $sysBody = "Offer of " . format_currency($offer['total_price']) . " was declined by {$user['full_name']}.";
            $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, message_type, body, offer_id) VALUES (?, ?, 'system', ?, ?)")
                ->execute([(int)$offer['conversation_id'], $uid, $sysBody, $offerId]);
            $pdo->prepare('UPDATE conversations SET last_message_at = NOW() WHERE id = ?')->execute([(int)$offer['conversation_id']]);
            $pdo->commit();

            create_notification(
                (int)$offer['offered_by'],
                'offer_rejected',
                'Offer Declined',
                "Your offer on {$offer['material_title']} was declined. You can send a revised offer.",
                BASE_URL . '/chat/inbox.php?conv_id=' . (int)$offer['conversation_id']
            );

            json_response(['success' => true, 'message' => 'Offer declined.']);
        }
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['success' => false, 'message' => 'Operation failed.'], 500);
    }
}

json_response(['success' => false, 'message' => 'Unknown offer action.'], 400);

