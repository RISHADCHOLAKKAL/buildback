<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$user = require_login();
require_csrf();
$uid = (int)$user['id'];
$pdo = db();

if (empty($_FILES['image']['name'])) {
    json_response(['success' => false, 'message' => 'Please select an image to analyze.'], 400);
}

$up = handle_file_upload($_FILES['image'], 'quality');
if (isset($up['error'])) {
    json_response(['success' => false, 'message' => $up['error']], 400);
}

$relPath = $up['path'];
$absPath = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
$materialId = !empty($_POST['material_id']) ? (int)$_POST['material_id'] : null;
$categoryId = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : 0;

$rawType = strtolower(trim((string)($_POST['material_type'] ?? 'auto')));
$allowedTypes = ['auto', 'brick', 'steel', 'sand', 'concrete', 'timber', 'tile'];
$materialType = in_array($rawType, $allowedTypes, true) ? $rawType : 'auto';

// Infer quality analyzer material_type from selected category if left as auto
if ($materialType === 'auto' && $categoryId > 0) {
    $cStmt = $pdo->prepare('SELECT slug FROM categories WHERE id = ? LIMIT 1');
    $cStmt->execute([$categoryId]);
    $slug = strtolower((string)($cStmt->fetchColumn() ?: ''));
    $materialType = match (true) {
        str_contains($slug, 'brick') => 'brick',
        str_contains($slug, 'steel') || str_contains($slug, 'roof') => 'steel',
        str_contains($slug, 'sand') || str_contains($slug, 'gravel') => 'sand',
        str_contains($slug, 'cement') => 'concrete',
        str_contains($slug, 'wood') || str_contains($slug, 'door') => 'timber',
        str_contains($slug, 'tile') || str_contains($slug, 'window') => 'tile',
        default => 'auto',
    };
}

$python = find_python_bin();
$script = ROOT_PATH . DIRECTORY_SEPARATOR . 'ai' . DIRECTORY_SEPARATOR . 'quality_analyzer.py';

$cmd = escapeshellarg($python) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($absPath) . ' ' . escapeshellarg($materialType);
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];
$proc = proc_open($cmd, $descriptors, $pipes, ROOT_PATH);
$result = null;

if (is_resource($proc)) {
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $result = json_decode((string)$stdout, true);
}

if (!is_array($result) || empty($result['status'])) {
    $result = [
        'status' => 'unavailable',
        'estimated_condition' => 'Unavailable',
        'quality_score' => null,
        'detected_defects' => [],
        'analysis_summary' => 'AI quality analysis service is currently unavailable. Please inspect the image manually.',
        'metrics' => [],
    ];
}

$rawStatus = (string)($result['status'] ?? 'unavailable');
$status = ($rawStatus === 'completed') ? 'completed' : 'unavailable';
$clientStatus = in_array($rawStatus, ['completed', 'not_material', 'unavailable'], true) ? $rawStatus : 'unavailable';
$cond = ($status === 'completed' && in_array($result['estimated_condition'] ?? '', ['Good', 'Average', 'Damaged', 'Unavailable'], true))
    ? $result['estimated_condition'] : 'Unavailable';
$score = ($status === 'completed' && isset($result['quality_score']) && is_numeric($result['quality_score'])) ? (float)$result['quality_score'] : null;

$stmt = $pdo->prepare(
    'INSERT INTO quality_reports (user_id, material_id, image_path, detected_defects, estimated_condition, quality_score, analysis_summary, metrics_json, analysis_status, analyzed_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
);
$stmt->execute([
    $uid,
    $materialId,
    $relPath,
    json_encode($result['detected_defects'] ?? []),
    $cond,
    $score,
    $result['analysis_summary'] ?? '',
    json_encode($result['metrics'] ?? []),
    $status,
]);
$reportId = (int)$pdo->lastInsertId();

// Predict approximate resale price / rate using the AI-detected condition + collected material details
$pricePrediction = null;
$qty = (float)($_POST['quantity'] ?? 0);
if ($status === 'completed' && $categoryId > 0 && $qty > 0) {
    $pricePrediction = run_ml_price_prediction([
        'category_id' => $categoryId,
        'material_subtype' => $_POST['material_subtype'] ?? '',
        'reference_price' => $_POST['reference_price'] ?? '',
        'material_condition' => ($cond === 'Unavailable') ? 'Good' : $cond,
        'quantity' => $qty,
        'age_months' => $_POST['age_months'] ?? null,
        'location_city' => $_POST['location_city'] ?? '',
        'seller_price' => $_POST['seller_price'] ?? null,
        'user_id' => $uid,
        'material_id' => $materialId,
    ], true);
}

json_response([
    'success' => true,
    'report' => [
        'id' => $reportId,
        'image_url' => asset_url($relPath),
        'status' => $clientStatus,
        'is_valid_material' => $status === 'completed',
        'is_good' => $status === 'completed' && (bool)($result['is_good'] ?? ($cond === 'Good')),
        'estimated_condition' => $cond,
        'quality_score' => $score,
        'detected_defects' => $result['detected_defects'] ?? [],
        'analysis_summary' => $result['analysis_summary'] ?? '',
        'metrics' => $result['metrics'] ?? [],
        'analyzed_at' => date('Y-m-d H:i:s'),
        'price_prediction' => $pricePrediction,
    ],
]);
