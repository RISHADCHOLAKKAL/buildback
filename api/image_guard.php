<?php
/**
 * BuildBack AI Image Guard API (Feature #6)
 * Checks uploaded listing photos for non-construction/document content, blur, and duplicates (dHash).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$user = require_login();
require_csrf();

if (empty($_FILES['image']['name']) || ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    json_response(['success' => false, 'message' => 'No image uploaded.'], 400);
}

$tmpPath = $_FILES['image']['tmp_name'];
$python = find_python_bin();
$script = ROOT_PATH . DIRECTORY_SEPARATOR . 'ai' . DIRECTORY_SEPARATOR . 'quality_analyzer.py';

$cmd = escapeshellarg($python) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($tmpPath) . ' auto';
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ROOT_PATH);
$result = null;
if (is_resource($proc)) {
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $result = json_decode((string)$stdout, true);
}

if (!is_array($result)) {
    json_response(['success' => true, 'ok' => true, 'warning' => null, 'dhash' => null]);
}

$metrics = $result['metrics'] ?? [];
$dhash = $metrics['dhash'] ?? null;
$isBlurry = !empty($metrics['is_blurry']);
$warnings = [];

if (($result['status'] ?? '') === 'not_material') {
    $warnings[] = $result['analysis_summary'] ?? 'Photo does not look like a construction material (possible document/screenshot/unrelated photo).';
}
if ($isBlurry) {
    $warnings[] = 'Photo looks blurry — upload a clearer daylight shot for better buyer trust.';
}

function hex_hamming_distance(string $a, string $b): int {
    $dist = 0;
    for ($i = 0; $i < 16; $i++) {
        $xor = hexdec($a[$i]) ^ hexdec($b[$i]);
        while ($xor > 0) {
            $dist += ($xor & 1);
            $xor >>= 1;
        }
    }
    return $dist;
}

// Check perceptual duplicate hash against existing quality reports
$isDuplicate = false;
if ($dhash && preg_match('/^[0-9a-f]{16}$/', $dhash)) {
    $existingHashes = db()->query(
        "SELECT JSON_UNQUOTE(JSON_EXTRACT(metrics_json, '$.dhash')) AS dh FROM quality_reports WHERE metrics_json IS NOT NULL ORDER BY id DESC LIMIT 100"
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($existingHashes as $eh) {
        if ($eh && preg_match('/^[0-9a-f]{16}$/', $eh)) {
            if (hex_hamming_distance($dhash, $eh) <= 5) {
                $isDuplicate = true;
                break;
            }
        }
    }
}
if ($isDuplicate) {
    $warnings[] = 'Similar image already exists on BuildBack — avoid duplicate uploads.';
}

json_response([
    'success' => true,
    'ok' => empty($warnings),
    'status' => $result['status'] ?? 'completed',
    'warning' => $warnings ? implode(' ', $warnings) : null,
    'dhash' => $dhash,
    'is_blurry' => $isBlurry,
    'is_duplicate' => $isDuplicate,
]);
