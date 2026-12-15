<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
require_csrf();

$materialId = (int)($_POST['material_id'] ?? 0);
if ($materialId <= 0) {
    json_response(['success' => false, 'message' => 'Invalid material ID.'], 400);
}

$pdo = db();
$check = $pdo->prepare('SELECT id FROM favorites WHERE user_id = ? AND material_id = ? LIMIT 1');
$check->execute([(int)$user['id'], $materialId]);
$exists = $check->fetch();

if ($exists) {
    $pdo->prepare('DELETE FROM favorites WHERE id = ?')->execute([(int)$exists['id']]);
    json_response(['success' => true, 'favorited' => false, 'message' => 'Removed from saved materials.']);
} else {
    $pdo->prepare('INSERT INTO favorites (user_id, material_id) VALUES (?, ?)')->execute([(int)$user['id'], $materialId]);
    json_response(['success' => true, 'favorited' => true, 'message' => 'Saved to your wishlist!']);
}

