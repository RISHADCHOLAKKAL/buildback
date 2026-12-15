<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_csrf();
$action = $_POST['action'] ?? 'toggle';
$materialId = (int)($_POST['material_id'] ?? 0);

if (!isset($_SESSION['compare_materials']) || !is_array($_SESSION['compare_materials'])) {
    $_SESSION['compare_materials'] = [];
}

$list = array_values(array_unique(array_map('intval', $_SESSION['compare_materials'])));

if ($action === 'clear') {
    $_SESSION['compare_materials'] = [];
    json_response(['success' => true, 'count' => 0, 'message' => 'Comparison list cleared.']);
}

if ($materialId <= 0) {
    json_response(['success' => false, 'message' => 'Invalid material ID.'], 400);
}

if (in_array($materialId, $list, true)) {
    $list = array_values(array_filter($list, fn($id) => $id !== $materialId));
    $_SESSION['compare_materials'] = $list;
    json_response(['success' => true, 'in_compare' => false, 'count' => count($list), 'message' => 'Removed from comparison.']);
}

if (count($list) >= 4) {
    json_response(['success' => false, 'message' => 'You can compare up to 4 materials at a time.'], 400);
}

$list[] = $materialId;
$_SESSION['compare_materials'] = $list;
json_response(['success' => true, 'in_compare' => true, 'count' => count($list), 'message' => 'Added to material comparison.']);

