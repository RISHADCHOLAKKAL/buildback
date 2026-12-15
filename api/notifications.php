<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$action = $_GET['action'] ?? $_POST['action'] ?? 'counts';
$userId = (int)$user['id'];

if ($action === 'counts') {
    json_response([
        'success' => true,
        'unread_notifications' => unread_notification_count($userId),
        'unread_messages' => unread_message_count($userId),
    ]);
}

if ($action === 'mark_all_read') {
    require_csrf();
    db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$userId]);
    json_response(['success' => true]);
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);

