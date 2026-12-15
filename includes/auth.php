<?php
/**
 * Authentication, Session Security, CSRF, and Role-Based Access Control
 */

require_once __DIR__ . '/../config/database.php';

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(?string $token = null): bool {
    $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf_token']) || !is_string($submitted)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

function require_csrf(): void {
    if (!verify_csrf()) {
        http_response_code(403);
        if (is_ajax_request()) {
            json_response(['success' => false, 'message' => 'Invalid or expired security token. Please refresh and try again.'], 403);
        }
        set_flash('error', 'Security verification failed. Please try again.');
        redirect($_SERVER['HTTP_REFERER'] ?? BASE_URL . '/index.php');
    }
}

function current_user(): ?array {
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cachedUser = null;
    static $cachedId = null;

    if ($cachedUser !== null && $cachedId === (int)$_SESSION['user_id']) {
        return $cachedUser;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || in_array($user['account_status'], ['suspended', 'banned'], true)) {
        logout_user();
        return null;
    }
    $cachedUser = $user;
    $cachedId = (int)$user['id'];
    return $cachedUser;
}

function is_logged_in(): bool {
    return current_user() !== null;
}

function login_user(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['active_mode'] = ($user['role'] === 'seller') ? 'seller' : (($user['role'] === 'driver') ? 'driver' : (($user['role'] === 'admin') ? 'admin' : 'buyer'));

    $stmt = db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $stmt->execute([(int)$user['id']]);
}

function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function require_login(): array {
    $user = current_user();
    if (!$user) {
        if (is_ajax_request()) {
            json_response(['success' => false, 'message' => 'Authentication required.'], 401);
        }
        set_flash('warning', 'Please sign in to access that page.');
        redirect(BASE_URL . '/auth/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    }
    return $user;
}

function user_has_role(array $user, array $allowedRoles): bool {
    if (in_array($user['role'], $allowedRoles, true)) {
        return true;
    }
    if (in_array('buyer', $allowedRoles, true) && !empty($user['can_buy'])) {
        return true;
    }
    if (in_array('seller', $allowedRoles, true) && !empty($user['can_sell'])) {
        return true;
    }
    return false;
}

function require_role(array $allowedRoles): array {
    $user = require_login();
    if (!user_has_role($user, $allowedRoles)) {
        if (is_ajax_request()) {
            json_response(['success' => false, 'message' => 'Unauthorized access for your account role.'], 403);
        }
        set_flash('error', 'You do not have permission to access that section.');
        redirect(dashboard_url_for_user($user));
    }
    return $user;
}

function dashboard_url_for_user(array $user): string {
    return match ($user['role']) {
        'admin' => BASE_URL . '/admin/dashboard.php',
        'driver' => BASE_URL . '/driver/dashboard.php',
        'seller' => BASE_URL . '/seller/dashboard.php',
        default => BASE_URL . '/buyer/dashboard.php',
    };
}

