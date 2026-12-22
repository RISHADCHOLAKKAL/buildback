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

/**
 * Find or create a transport conversation for a booking between requester and driver user.
 */
function ensure_transport_conversation(int $bookingId, int $requesterId, int $driverUserId): int {
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT id FROM conversations WHERE conversation_type = 'transport' AND booking_id = ? AND buyer_id = ? AND seller_id = ? LIMIT 1"
    );
    $stmt->execute([$bookingId, $requesterId, $driverUserId]);
    $convId = (int)($stmt->fetchColumn() ?: 0);
    if ($convId > 0) {
        return $convId;
    }

    $ins = $pdo->prepare(
        "INSERT INTO conversations (conversation_type, booking_id, buyer_id, seller_id) VALUES ('transport', ?, ?, ?)"
    );
    $ins->execute([$bookingId, $requesterId, $driverUserId]);
    return (int)$pdo->lastInsertId();
}

/**
 * Build a readable summary of transport booking and linked transaction details for driver chat.
 */
function build_booking_chat_summary(int $bookingId): ?array {
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT tb.*, req.full_name AS requester_name,
                t.transaction_code, t.status AS tx_status, t.agreed_quantity, t.agreed_unit_price,
                t.total_amount AS tx_total_amount, t.payment_status AS tx_payment_status, t.payment_method AS tx_payment_method,
                m.title AS material_title, m.unit AS material_unit,
                b.full_name AS tx_buyer_name, s.full_name AS tx_seller_name
         FROM transport_bookings tb
         INNER JOIN users req ON req.id = tb.requester_id
         LEFT JOIN transactions t ON t.id = tb.transaction_id
         LEFT JOIN materials m ON m.id = COALESCE(t.material_id, tb.material_id)
         LEFT JOIN users b ON b.id = t.buyer_id
         LEFT JOIN users s ON s.id = t.seller_id
         WHERE tb.id = ? LIMIT 1"
    );
    $stmt->execute([$bookingId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $lines = [
        "Transport Request: {$row['booking_code']} ({$row['status']})",
        "Requester: {$row['requester_name']}",
        "Cargo: {$row['material_summary']}" . (!empty($row['estimated_weight']) ? " • Est. Weight: {$row['estimated_weight']} Tons" : ''),
        "Pickup: {$row['pickup_address']}",
        "Delivery: {$row['delivery_address']}",
        "Expected Date: {$row['expected_delivery_date']}",
        "Fare: " . format_currency($row['agreed_fare'] ?? $row['proposed_fare']) . " (" . ($row['agreed_fare'] ? 'Agreed' : 'Proposed') . ") • Fare Payment: " . ucwords(str_replace('_', ' ', $row['payment_status'] ?? 'unpaid')),
    ];

    if (!empty($row['transaction_code'])) {
        $txPayLabel = ucwords(str_replace('_', ' ', $row['tx_payment_status'] ?? 'unpaid'));
        $txStatusLabel = ucwords(str_replace('_', ' ', $row['tx_status'] ?? ''));
        $qtyStr = number_format((float)$row['agreed_quantity'], 2) . ' ' . ($row['material_unit'] ?: 'Units');
        $lines[] = "Linked Order: {$row['transaction_code']} ({$txStatusLabel})";
        $lines[] = "Order Value: " . format_currency($row['tx_total_amount']) . " ({$qtyStr} @ " . format_currency($row['agreed_unit_price']) . ") • Payment: {$txPayLabel}" . (!empty($row['tx_payment_method']) ? " ({$row['tx_payment_method']})" : '');
        if (!empty($row['tx_buyer_name']) && !empty($row['tx_seller_name'])) {
            $lines[] = "Order Parties: Buyer {$row['tx_buyer_name']} ↔ Seller {$row['tx_seller_name']}";
        }
    }

    return [
        'booking' => $row,
        'summary_text' => implode("\n", $lines),
    ];
}

/**
 * Post a system/fare/status message into the transport booking conversation.
 * When $seedDetailsIfEmpty is true and the conversation has no messages yet, seeds booking + transaction details first.
 */
function post_transport_chat_event(
    int $bookingId,
    int $requesterId,
    int $driverUserId,
    int $senderId,
    string $messageType,
    string $body,
    ?int $transportOfferId = null,
    bool $seedDetailsIfEmpty = true
): int {
    if ($requesterId <= 0 || $driverUserId <= 0 || $requesterId === $driverUserId) {
        return 0;
    }

    $pdo = db();
    $convId = ensure_transport_conversation($bookingId, $requesterId, $driverUserId);

    if ($seedDetailsIfEmpty && $messageType !== 'system') {
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE conversation_id = ?');
        $cntStmt->execute([$convId]);
        if ((int)$cntStmt->fetchColumn() === 0) {
            $summary = build_booking_chat_summary($bookingId);
            if ($summary) {
                $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'system', ?)")
                    ->execute([$convId, $requesterId, $summary['summary_text']]);
            }
        }
    }

    $pdo->prepare('INSERT INTO messages (conversation_id, sender_id, message_type, body, offer_id) VALUES (?, ?, ?, ?, ?)')
        ->execute([$convId, $senderId, $messageType, $body, $transportOfferId]);
    $pdo->prepare('UPDATE conversations SET last_message_at = NOW() WHERE id = ?')->execute([$convId]);

    return $convId;
}

/**
 * Ensure an existing booking's driver conversation has its booking, transaction, and latest pending fare seeded if empty.
 */
function seed_transport_conversation_if_empty(int $bookingId, int $requesterId, int $driverUserId): int {
    $convId = ensure_transport_conversation($bookingId, $requesterId, $driverUserId);
    $pdo = db();
    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE conversation_id = ?');
    $cntStmt->execute([$convId]);
    if ((int)$cntStmt->fetchColumn() > 0) {
        return $convId;
    }

    $summary = build_booking_chat_summary($bookingId);
    if ($summary) {
        $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, message_type, body) VALUES (?, ?, 'system', ?)")
            ->execute([$convId, $requesterId, $summary['summary_text']]);
    }

    $offerStmt = $pdo->prepare(
        "SELECT id, offered_by, fare_amount, message, status
         FROM transport_offers
         WHERE booking_id = ? AND fare_amount > 0
         ORDER BY id DESC LIMIT 1"
    );
    $offerStmt->execute([$bookingId]);
    $latestOffer = $offerStmt->fetch();
    if ($latestOffer) {
        $offerBody = 'Proposed Transport Fare: ' . format_currency($latestOffer['fare_amount'])
            . (!empty($latestOffer['message']) ? ' — ' . $latestOffer['message'] : '');
        $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, message_type, body, offer_id) VALUES (?, ?, 'offer', ?, ?)")
            ->execute([$convId, (int)$latestOffer['offered_by'], $offerBody, (int)$latestOffer['id']]);
    }

    $pdo->prepare('UPDATE conversations SET last_message_at = NOW() WHERE id = ?')->execute([$convId]);
    return $convId;
}

/**
 * Compute a lightweight signature of all transaction & transport payment states for a user.
 */
function user_payment_state_signature(int $userId): string {
    $pdo = db();
    $txSigStmt = $pdo->prepare(
        "SELECT COALESCE(GROUP_CONCAT(CONCAT(id, ':', status, ':', buyer_confirmed, ':', seller_confirmed, ':', payment_status, ':', COALESCE(payment_method,'')) ORDER BY id SEPARATOR '|'), '')
         FROM transactions WHERE buyer_id = ? OR seller_id = ?"
    );
    $txSigStmt->execute([$userId, $userId]);
    $txSig = (string)$txSigStmt->fetchColumn();

    $bkSigStmt = $pdo->prepare(
        "SELECT COALESCE(GROUP_CONCAT(CONCAT(tb.id, ':', tb.status, ':', COALESCE(tb.driver_id,0), ':', tb.payment_status, ':', COALESCE(tb.payment_method,'')) ORDER BY tb.id SEPARATOR '|'), '')
         FROM transport_bookings tb
         LEFT JOIN drivers d ON d.id = tb.driver_id
         WHERE tb.requester_id = ? OR d.user_id = ?"
    );
    $bkSigStmt->execute([$userId, $userId]);
    $bkSig = (string)$bkSigStmt->fetchColumn();

    $offSigStmt = $pdo->prepare(
        "SELECT COALESCE(GROUP_CONCAT(CONCAT(id, ':', status) ORDER BY id SEPARATOR '|'), '')
         FROM offers WHERE buyer_id = ? OR seller_id = ?"
    );
    $offSigStmt->execute([$userId, $userId]);
    $offSig = (string)$offSigStmt->fetchColumn();

    return sha1($txSig . '||' . $bkSig . '||' . $offSig);
}

/**
 * Render an interactive clickable 1-5 star rating input group.
 */
function render_star_picker(string $uniqueKey, int $default = 5): string {
    $safeKey = preg_replace('/[^a-zA-Z0-9_-]/', '_', $uniqueKey);
    $labels = [5 => '5/5 · Excellent', 4 => '4/5 · Good', 3 => '3/5 · Average', 2 => '2/5 · Poor', 1 => '1/5 · Bad'];
    $default = max(1, min(5, $default));
    $html = '<div class="bb-star-wrap">';
    $html .= '<div class="bb-star-picker" role="radiogroup" aria-label="Star rating">';
    for ($s = 5; $s >= 1; $s--) {
        $id = 'star_' . $safeKey . '_' . $s;
        $checked = ($s === $default) ? ' checked' : '';
        $cap = htmlspecialchars($labels[$s], ENT_QUOTES, 'UTF-8');
        $html .= "<input type=\"radio\" id=\"{$id}\" name=\"rating\" value=\"{$s}\" data-star-label=\"{$cap}\"{$checked}>";
        $html .= "<label for=\"{$id}\" title=\"{$cap}\">&#9733;</label>";
    }
    $html .= '</div>';
    $html .= '<span class="bb-star-caption">' . htmlspecialchars($labels[$default], ENT_QUOTES, 'UTF-8') . '</span>';
    $html .= '</div>';
    return $html;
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

