<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
if ($user['role'] === 'admin') {
    set_flash('error', 'Administrator accounts cannot start buyer/seller chats.');
    redirect(BASE_URL . '/admin/dashboard.php');
}
$buyerId = (int)$user['id'];
$materialId = (int)($_GET['material_id'] ?? 0);

if ($materialId <= 0) {
    redirect(BASE_URL . '/chat/inbox.php');
}

$pdo = db();
$mStmt = $pdo->prepare('SELECT id, seller_id, title FROM materials WHERE id = ? LIMIT 1');
$mStmt->execute([$materialId]);
$mat = $mStmt->fetch();

if (!$mat) {
    set_flash('error', 'Material not found.');
    redirect(BASE_URL . '/marketplace/browse.php');
}
if ((int)$mat['seller_id'] === $buyerId) {
    set_flash('warning', 'You cannot start a buyer chat on your own listing.');
    redirect(BASE_URL . '/marketplace/detail.php?id=' . $materialId);
}

$cStmt = $pdo->prepare('SELECT id FROM conversations WHERE material_id = ? AND buyer_id = ? AND seller_id = ? LIMIT 1');
$cStmt->execute([$materialId, $buyerId, (int)$mat['seller_id']]);
$convId = $cStmt->fetchColumn();

if (!$convId) {
    $ins = $pdo->prepare('INSERT INTO conversations (material_id, buyer_id, seller_id) VALUES (?, ?, ?)');
    $ins->execute([$materialId, $buyerId, (int)$mat['seller_id']]);
    $convId = (int)$pdo->lastInsertId();
}

redirect(BASE_URL . '/chat/inbox.php?conv_id=' . (int)$convId);

