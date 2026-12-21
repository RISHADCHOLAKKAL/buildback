<?php
/**
 * Shared Utility, Validation, Upload, Notification & Formatting Helpers
 */

require_once __DIR__ . '/../config/database.php';

function e(?string $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function is_ajax_request(): bool {
    return (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false)
        || (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false);
}

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function set_flash(string $type, string $message): void {
    $_SESSION['flash_messages'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array {
    $flashes = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $flashes;
}

function format_currency(float|int|string|null $amount, string $symbol = '₹'): string {
    if ($amount === null || $amount === '') {
        return $symbol . '0.00';
    }
    return $symbol . number_format((float)$amount, 2);
}

function time_ago(?string $datetime): string {
    if (!$datetime) return '';
    $ts = strtotime($datetime);
    if (!$ts) return $datetime;
    $diff = time() - $ts;
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('M j, Y', $ts);
}

function slugify(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-') ?: 'item';
}

function get_setting(string $key, string $default = ''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $rows = db()->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
            foreach ($rows as $r) {
                $cache[$r['setting_key']] = (string)$r['setting_value'];
            }
        } catch (Throwable $e) {
            // Table may not exist yet during setup
        }
    }
    return $cache[$key] ?? $default;
}

function ensure_upload_dir(string $subdir): string {
    $dir = UPLOAD_PATH . DIRECTORY_SEPARATOR . trim($subdir, '/\\');
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return $dir;
}

/**
 * Securely validate and store an uploaded image or document.
 * Returns relative path like "uploads/materials/abc.jpg" or ['error' => '...']
 */
function handle_file_upload(array $file, string $subdir, bool $allowPdf = false): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['error' => 'File upload failed (code ' . ($file['error'] ?? -1) . ').'];
    }
    if (($file['size'] ?? 0) <= 0 || $file['size'] > MAX_IMAGE_SIZE) {
        return ['error' => 'File size must be between 1 byte and 5 MB.'];
    }
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $allowedExt = $allowPdf ? ALLOWED_DOC_EXTENSIONS : ALLOWED_IMAGE_EXTENSIONS;
    $allowedMime = $allowPdf ? ALLOWED_DOC_MIMES : ALLOWED_IMAGE_MIMES;

    if (!in_array($ext, $allowedExt, true)) {
        return ['error' => 'Unsupported file extension. Allowed: ' . implode(', ', $allowedExt)];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowedMime, true)) {
        return ['error' => 'Invalid file MIME type detected (' . $mime . ').'];
    }

    if (strpos($mime, 'image/') === 0 && @getimagesize($file['tmp_name']) === false) {
        return ['error' => 'Uploaded file is not a valid image.'];
    }

    $targetDir = ensure_upload_dir($subdir);
    $filename = bin2hex(random_bytes(12)) . '_' . time() . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['error' => 'Unable to save uploaded file.'];
    }

    return ['path' => 'uploads/' . trim($subdir, '/\\') . '/' . $filename];
}

function asset_url(?string $relativePath, string $fallback = ''): string {
    if (empty($relativePath)) {
        return $fallback ?: (BASE_URL . '/assets/img/placeholder-material.svg');
    }
    if (preg_match('#^https?://#i', $relativePath)) {
        return $relativePath;
    }
    return BASE_URL . '/' . ltrim(str_replace('\\', '/', $relativePath), '/');
}

function create_notification(int $userId, string $type, string $title, string $message, ?string $linkUrl = null): void {
    try {
        $stmt = db()->prepare(
            'INSERT INTO notifications (user_id, type, title, message, link_url) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $type, $title, $message, $linkUrl]);
    } catch (Throwable $e) {
        // Non-blocking notification log
    }
}

function unread_notification_count(int $userId): int {
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

function unread_message_count(int $userId): int {
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM messages m
         INNER JOIN conversations c ON c.id = m.conversation_id
         WHERE m.is_read = 0 AND m.sender_id != ? AND (c.buyer_id = ? OR c.seller_id = ?)'
    );
    $stmt->execute([$userId, $userId, $userId]);
    return (int)$stmt->fetchColumn();
}

function log_user_activity(?int $userId, string $type, ?int $materialId = null, ?int $categoryId = null, ?string $searchQuery = null, ?string $locationQuery = null, ?array $metadata = null): void {
    try {
        $sessionToken = session_id() ?: null;
        $stmt = db()->prepare(
            'INSERT INTO user_activity (user_id, session_token, activity_type, material_id, category_id, search_query, location_query, metadata)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $sessionToken,
            $type,
            $materialId,
            $categoryId,
            $searchQuery ? mb_substr($searchQuery, 0, 255) : null,
            $locationQuery ? mb_substr($locationQuery, 0, 150) : null,
            $metadata ? json_encode($metadata) : null,
        ]);
    } catch (Throwable $e) {
        // Non-blocking
    }
}

function trigger_availability_alerts(array $material): void {
    try {
        $stmt = db()->prepare(
            "SELECT DISTINCT user_id, category_id, location_query, metadata
             FROM user_activity
             WHERE activity_type = 'alert_subscription' AND user_id IS NOT NULL AND user_id != ?"
        );
        $stmt->execute([(int)$material['seller_id']]);
        $subs = $stmt->fetchAll();

        foreach ($subs as $sub) {
            $meta = json_decode((string)$sub['metadata'], true) ?: [];
            if (isset($meta['active']) && !$meta['active']) {
                continue;
            }
            if (!empty($sub['category_id']) && (int)$sub['category_id'] !== (int)$material['category_id']) {
                continue;
            }
            if (!empty($sub['location_query']) && stripos($material['city'], $sub['location_query']) === false) {
                continue;
            }
            if (!empty($meta['max_price']) && (float)$material['expected_price'] > (float)$meta['max_price']) {
                continue;
            }
            create_notification(
                (int)$sub['user_id'],
                'availability_alert',
                'Material Match Available',
                sprintf('"%s" in %s is now available at %s.', $material['title'], $material['city'], format_currency($material['expected_price'])),
                BASE_URL . '/marketplace/detail.php?id=' . (int)$material['id']
            );
        }
    } catch (Throwable $e) {
        // Ignore
    }
}

function get_active_categories(): array {
    return db()->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC')->fetchAll();
}

function condition_badge_class(string $condition): string {
    return match ($condition) {
        'New' => 'badge-green',
        'Good' => 'badge-sky',
        'Average' => 'badge-sand',
        'Damaged' => 'badge-terracotta',
        default => 'badge-neutral',
    };
}

function status_badge_class(string $status): string {
    return match ($status) {
        'Available', 'Accepted', 'Delivered', 'Approved', 'Resolved', 'active', 'completed', 'confirmed', 'paid' => 'badge-green',
        'Reserved', 'On the Way', 'Under Review', 'pending', 'pending_confirmation', 'Requested', 'marked_paid' => 'badge-sand',
        'Sold', 'Busy' => 'badge-sky',
        'Inactive', 'Cancelled', 'Damaged', 'Rejected', 'Dismissed', 'suspended', 'banned', 'expired', 'unpaid' => 'badge-terracotta',
        default => 'badge-neutral',
    };
}

