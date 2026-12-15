<?php
/**
 * BuildBack Application Configuration
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

define('APP_NAME', 'BuildBack');
define('APP_TAGLINE', 'AI-Powered Construction Material Reuse & Resale');

// Auto-detect base URL relative to web root
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$basePath = '/buildback';
if (strpos($scriptName, '/buildback') === false && PHP_SAPI !== 'cli') {
    $basePath = '';
}
define('BASE_URL', $basePath);
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('UPLOAD_URL', BASE_URL . '/uploads');

// Database credentials (XAMPP default)
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'buildback');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// File upload security constraints
define('MAX_IMAGE_SIZE', 5 * 1024 * 1024); // 5 MB
define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp']);
define('ALLOWED_IMAGE_MIMES', ['image/jpeg', 'image/png', 'image/webp']);
define('ALLOWED_DOC_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
define('ALLOWED_DOC_MIMES', ['image/jpeg', 'image/png', 'image/webp', 'application/pdf']);

// Python executable path for AI/ML scripts
define('PYTHON_BIN', 'python');
define('AI_MIN_TRAINING_SAMPLES', 15);

