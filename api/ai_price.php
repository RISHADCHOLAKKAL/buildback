<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$user = current_user();
require_csrf();
$pdo = db();

$categoryId = (int)($_POST['category_id'] ?? 0);
$refPrice = $_POST['reference_price'] !== '' ? (float)$_POST['reference_price'] : 0.0;
$condition = $_POST['material_condition'] ?? 'Good';
$quantity = max(0.01, (float)($_POST['quantity'] ?? 1));
$ageMonths = ($_POST['age_months'] ?? '') !== '' ? (int)$_POST['age_months'] : null;
$city = trim($_POST['location_city'] ?? '');
$sellerPrice = ($_POST['seller_price'] ?? '') !== '' ? (float)$_POST['seller_price'] : null;
$materialId = !empty($_POST['material_id']) ? (int)$_POST['material_id'] : null;

if ($categoryId <= 0) {
    json_response(['success' => false, 'message' => 'Please select a material category.'], 400);
}

// Fetch real training rows from materials + completed transactions
$matRows = $pdo->query(
    "SELECT category_id, quantity, expected_price, original_price, material_age_months AS age_months, material_condition AS `condition`, city
     FROM materials WHERE expected_price > 0 AND quantity > 0"
)->fetchAll();

$txRows = $pdo->query(
    "SELECT m.category_id, t.agreed_quantity AS quantity, t.total_amount AS expected_price,
            (CASE WHEN m.original_price IS NOT NULL AND m.quantity > 0 THEN m.original_price * (t.agreed_quantity / m.quantity) ELSE NULL END) AS original_price,
            m.material_age_months AS age_months, m.material_condition AS `condition`, m.city
     FROM transactions t
     INNER JOIN materials m ON m.id = t.material_id
     WHERE t.status IN ('confirmed', 'completed') AND t.total_amount > 0 AND t.agreed_quantity > 0"
)->fetchAll();

$trainingRows = array_merge($matRows, $txRows);
$minSamples = (int)get_setting('ai_min_training_samples', (string)AI_MIN_TRAINING_SAMPLES);

$payload = [
    'min_samples' => $minSamples,
    'training_rows' => $trainingRows,
    'target' => [
        'category_id' => $categoryId,
        'reference_price' => $refPrice,
        'material_condition' => $condition,
        'quantity' => $quantity,
        'age_months' => $ageMonths,
        'location_city' => $city,
        'seller_price' => $sellerPrice,
    ],
];

$python = find_python_bin();
$script = ROOT_PATH . DIRECTORY_SEPARATOR . 'ai' . DIRECTORY_SEPARATOR . 'price_predictor.py';
$cmd = escapeshellarg($python) . ' ' . escapeshellarg($script);

$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$proc = proc_open($cmd, $descriptors, $pipes, ROOT_PATH);
$result = null;

if (is_resource($proc)) {
    fwrite($pipes[0], json_encode($payload));
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $result = json_decode((string)$stdout, true);
}

if (!is_array($result) || empty($result['status'])) {
    json_response(['success' => false, 'message' => 'ML Price Predictor is currently unavailable.'], 500);
}

$status = ($result['status'] === 'predicted') ? 'predicted' : 'insufficient_data';
$stmt = $pdo->prepare(
    'INSERT INTO price_predictions (user_id, material_id, category_id, reference_price, material_condition, quantity, age_months, location_city, predicted_price, min_price, max_price, seller_price, training_samples_count, model_r2_score, status, details_json)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$stmt->execute([
    $user ? (int)$user['id'] : null,
    $materialId,
    $categoryId,
    $refPrice,
    in_array($condition, ['New', 'Good', 'Average', 'Damaged'], true) ? $condition : 'Good',
    $quantity,
    $ageMonths,
    $city ?: null,
    $result['predicted_price'] ?? null,
    $result['min_price'] ?? null,
    $result['max_price'] ?? null,
    $sellerPrice,
    (int)($result['training_samples_count'] ?? count($trainingRows)),
    $result['model_r2_score'] ?? null,
    $status,
    json_encode($result),
]);

json_response(['success' => true, 'prediction' => $result]);
