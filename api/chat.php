<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$action = $_GET['action'] ?? $_POST['action'] ?? 'poll';
$convId = (int)($_GET['conv_id'] ?? $_POST['conv_id'] ?? 0);

if ($convId <= 0) {
    json_response(['success' => false, 'message' => 'Missing conversation ID.'], 400);
}

$convStmt = $pdo->prepare('SELECT * FROM conversations WHERE id = ? AND (buyer_id = ? OR seller_id = ?) LIMIT 1');
$convStmt->execute([$convId, $uid, $uid]);
$conv = $convStmt->fetch();
if (!$conv) {
    json_response(['success' => false, 'message' => 'Conversation not found.'], 404);
}

// Auto-expire overdue offers in this conversation
$pdo->prepare("UPDATE offers SET status = 'expired' WHERE conversation_id = ? AND status IN ('pending','countered') AND expires_at <= NOW()")
    ->execute([$convId]);

if ($action === 'poll') {
    $afterId = (int)($_GET['after_id'] ?? 0);

    // Mark incoming messages as read
    $pdo->prepare('UPDATE messages SET is_read = 1 WHERE conversation_id = ? AND sender_id != ? AND is_read = 0')
        ->execute([$convId, $uid]);

    $msgStmt = $pdo->prepare(
        "SELECT m.*, u.full_name AS sender_name,
                o.quantity AS offer_quantity, o.unit_price AS offer_unit_price,
                o.total_price AS offer_total_price, o.notes AS offer_notes,
                o.status AS offer_status, o.expires_at AS offer_expires_at, o.offered_by AS offer_by
         FROM messages m
         INNER JOIN users u ON u.id = m.sender_id
         LEFT JOIN offers o ON o.id = m.offer_id
         WHERE m.conversation_id = ? AND m.id > ?
         ORDER BY m.id ASC"
    );
    $msgStmt->execute([$convId, $afterId]);
    $messages = $msgStmt->fetchAll();

    // Also fetch current active/latest offers so statuses stay live
    $offersStmt = $pdo->prepare('SELECT * FROM offers WHERE conversation_id = ? ORDER BY id DESC LIMIT 50');
    $offersStmt->execute([$convId]);
    $offers = $offersStmt->fetchAll();

    json_response([
        'success' => true,
        'messages' => $messages,
        'offers' => $offers,
        'current_user_id' => $uid,
    ]);
}

if ($action === 'send') {
    require_csrf();
    $body = trim($_POST['body'] ?? '');
    $attachmentPath = null;
    $msgType = 'text';

    if (!empty($_FILES['image']['name'])) {
        $up = handle_file_upload($_FILES['image'], 'chat');
        if (isset($up['error'])) {
            json_response(['success' => false, 'message' => $up['error']], 400);
        }
        $attachmentPath = $up['path'];
        $msgType = 'image';
    }

    if ($body === '' && $attachmentPath === null) {
        json_response(['success' => false, 'message' => 'Message cannot be empty.'], 400);
    }

    $stmt = $pdo->prepare('INSERT INTO messages (conversation_id, sender_id, message_type, body, attachment_path) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$convId, $uid, $msgType, $body ?: null, $attachmentPath]);
    $pdo->prepare('UPDATE conversations SET last_message_at = NOW() WHERE id = ?')->execute([$convId]);

    $recipientId = ((int)$conv['buyer_id'] === $uid) ? (int)$conv['seller_id'] : (int)$conv['buyer_id'];
    create_notification(
        $recipientId,
        'new_message',
        'New Message from ' . $user['full_name'],
        $body ? mb_substr($body, 0, 120) : 'Sent an image attachment.',
        BASE_URL . '/chat/inbox.php?conv_id=' . $convId
    );

    json_response(['success' => true, 'message_id' => (int)$pdo->lastInsertId()]);
}

json_response(['success' => false, 'message' => 'Invalid action.'], 400);

