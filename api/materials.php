<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$u = current_user();
$filters = [
    'q' => trim($_GET['q'] ?? ''),
    'category_id' => $_GET['category_id'] ?? '',
    'condition' => $_GET['condition'] ?? '',
    'city' => trim($_GET['city'] ?? ''),
    'min_price' => $_GET['min_price'] ?? '',
    'max_price' => $_GET['max_price'] ?? '',
    'min_qty' => $_GET['min_qty'] ?? '',
    'sort' => $_GET['sort'] ?? 'newest',
    'lat' => $_GET['lat'] ?? '',
    'lng' => $_GET['lng'] ?? '',
    'radius_km' => $_GET['radius_km'] ?? '',
];

$items = fetch_materials_list($filters, $u ? (int)$u['id'] : null, 50, 0);
json_response(['success' => true, 'count' => count($items), 'items' => $items]);

