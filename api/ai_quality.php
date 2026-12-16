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
$rawType = strtolower(trim((string)($_POST['material_type'] ?? 'auto')));
$allowedTypes = ['auto', 'brick', 'steel', 'sand', 'concrete', 'timber', 'tile'];
$materialType = in_array($rawType, $allowedTypes, true) ? $rawType : 'auto';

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

$status = ($result['status'] === 'completed') ? 'completed' : 'unavailable';
$cond = in_array($result['estimated_condition'] ?? '', ['Good', 'Average', 'Damaged', 'Unavailable'], true)
    ? $result['estimated_condition'] : 'Unavailable';
$score = isset($result['quality_score']) && is_numeric($result['quality_score']) ? (float)$result['quality_score'] : null;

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

json_response([
    'success' => true,
    'report' => [
        'id' => $reportId,
        'image_url' => asset_url($relPath),
        'status' => $status,
        'is_good' => (bool)($result['is_good'] ?? ($cond === 'Good')),
        'estimated_condition' => $cond,
        'quality_score' => $score,
        'detected_defects' => $result['detected_defects'] ?? [],
        'analysis_summary' => $result['analysis_summary'] ?? '',
        'metrics' => $result['metrics'] ?? [],
        'analyzed_at' => date('Y-m-d H:i:s'),
    ],
]);

