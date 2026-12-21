<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$user = current_user();
require_csrf();

$categoryId = (int)($_POST['category_id'] ?? 0);
if ($categoryId <= 0) {
    json_response(['success' => false, 'message' => 'Please select a material category.'], 400);
}

$result = run_ml_price_prediction([
    'category_id' => $categoryId,
    'material_subtype' => $_POST['material_subtype'] ?? '',
    'reference_price' => $_POST['reference_price'] ?? '',
    'material_condition' => $_POST['material_condition'] ?? 'Good',
    'quantity' => $_POST['quantity'] ?? 1,
    'age_months' => $_POST['age_months'] ?? null,
    'location_city' => $_POST['location_city'] ?? '',
    'seller_price' => $_POST['seller_price'] ?? null,
    'user_id' => $user ? (int)$user['id'] : null,
    'material_id' => !empty($_POST['material_id']) ? (int)$_POST['material_id'] : null,
], true);

if (($result['status'] ?? '') === 'unavailable') {
    json_response(['success' => false, 'message' => $result['message'] ?? 'ML Price Predictor is currently unavailable.'], 500);
}

json_response(['success' => true, 'prediction' => $result]);
