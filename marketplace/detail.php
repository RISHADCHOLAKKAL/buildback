<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect(BASE_URL . '/marketplace/browse.php');
}

$pdo = db();
$u = current_user();
$uid = $u ? (int)$u['id'] : null;

// Handle Direct Buy Now / Order Request (Feature #1)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'buy_now') {
    $buyer = require_login();
    require_csrf();
    $buyerId = (int)$buyer['id'];

    if ($buyer['role'] === 'admin') {
        set_flash('error', 'Administrator accounts cannot place buyer orders.');
        redirect(BASE_URL . '/marketplace/detail.php?id=' . $id);
    }
    $mCheck = $pdo->prepare('SELECT * FROM materials WHERE id = ? LIMIT 1');
    $mCheck->execute([$id]);
    $matRow = $mCheck->fetch();

    if (!$matRow || $matRow['status'] !== 'Available' || (float)$matRow['available_stock'] <= 0) {
        set_flash('error', 'This material is no longer available for direct ordering.');
        redirect(BASE_URL . '/marketplace/detail.php?id=' . $id);
    }
    if ((int)$matRow['seller_id'] === $buyerId) {
        set_flash('warning', 'You cannot order your own listing.');
        redirect(BASE_URL . '/marketplace/detail.php?id=' . $id);
    }

    $sp = json_decode((string)($matRow['specs_json'] ?? ''), true) ?: [];
    $minQty = !empty($sp['min_order_qty']) ? (float)$sp['min_order_qty'] : 1.0;
    $orderQty = (float)($_POST['order_quantity'] ?? $matRow['available_stock']);
    $orderNotes = trim($_POST['order_notes'] ?? '');

    if ($orderQty < $minQty && $minQty <= (float)$matRow['available_stock']) {
        set_flash('error', 'Minimum order quantity is ' . $minQty . ' ' . $matRow['unit'] . '.');
        redirect(BASE_URL . '/marketplace/detail.php?id=' . $id);
    }
    if ($orderQty <= 0 || $orderQty > (float)$matRow['available_stock']) {
        set_flash('error', 'Order quantity must be between 1 and ' . $matRow['available_stock'] . ' ' . $matRow['unit'] . '.');
        redirect(BASE_URL . '/marketplace/detail.php?id=' . $id);
    }

    $unitRate = ((float)$matRow['quantity'] > 0)
        ? round((float)$matRow['expected_price'] / (float)$matRow['quantity'], 2)
        : (float)$matRow['expected_price'];
    $totalAmt = round($orderQty * $unitRate, 2);

    $txCode = 'TX-BB-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $pdo->prepare(
        "INSERT INTO transactions (transaction_code, material_id, buyer_id, seller_id, agreed_quantity, agreed_unit_price, total_amount, buyer_confirmed, seller_confirmed, status, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, 'pending_confirmation', ?)"
    )->execute([
        $txCode, $id, $buyerId, (int)$matRow['seller_id'],
        $orderQty, $unitRate, $totalAmt, $orderNotes ?: 'Direct order request from listing page'
    ]);
    $newTxId = (int)$pdo->lastInsertId();

    create_notification(
        (int)$matRow['seller_id'],
        'new_order_request',
        'New Direct Order Request!',
        $buyer['full_name'] . ' requested ' . $orderQty . ' ' . $matRow['unit'] . ' of ' . $matRow['title'] . ' (' . format_currency($totalAmt) . ').',
        BASE_URL . '/pages/order_flow.php?tx_id=' . $newTxId
    );
    set_flash('success', 'Order request ' . $txCode . ' created! Waiting for seller confirmation.');
    redirect(BASE_URL . '/pages/order_flow.php?tx_id=' . $newTxId);
}

// Handle Report Listing submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'report_listing') {
    $reporter = require_login();
    require_csrf();
    $reason = trim($_POST['reason'] ?? 'Misleading Information');
    $desc = trim($_POST['description'] ?? '');
    if ($desc !== '') {
        $stmt = $pdo->prepare(
            "INSERT INTO complaints (reporter_id, complaint_type, material_id, reason, subject, description)
             VALUES (?, 'listing_report', ?, ?, ?, ?)"
        );
        $stmt->execute([(int)$reporter['id'], $id, $reason, 'Listing Report #' . $id . ': ' . $reason, $desc]);
        set_flash('success', 'Thank you. Your listing report has been submitted to BuildBack moderators.');
    }
    redirect(BASE_URL . '/marketplace/detail.php?id=' . $id);
}

$stmt = $pdo->prepare(
    "SELECT m.*, c.name AS category_name, u.full_name AS seller_name, u.phone AS seller_phone,
            u.city AS seller_city, u.seller_verified, u.profile_photo AS seller_photo, u.created_at AS seller_joined,
            (SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.target_user_id = u.id AND r.review_type = 'seller') AS seller_rating,
            (SELECT COUNT(*) FROM reviews r WHERE r.target_user_id = u.id AND r.review_type = 'seller') AS seller_reviews_count
     FROM materials m
     INNER JOIN categories c ON c.id = m.category_id
     INNER JOIN users u ON u.id = m.seller_id
     WHERE m.id = ? LIMIT 1"
);
$stmt->execute([$id]);
$m = $stmt->fetch();

if (!$m) {
    set_flash('error', 'Material listing not found.');
    redirect(BASE_URL . '/marketplace/browse.php');
}

// Increment views & log activity for Recently Viewed
$pdo->prepare('UPDATE materials SET views_count = views_count + 1 WHERE id = ?')->execute([$id]);
log_user_activity($uid, 'view', $id, (int)$m['category_id'], null, $m['city']);

$imgsStmt = $pdo->prepare('SELECT * FROM material_images WHERE material_id = ? ORDER BY is_primary DESC, sort_order ASC');
$imgsStmt->execute([$id]);
$images = $imgsStmt->fetchAll();

$isFav = false;
if ($uid) {
    $fStmt = $pdo->prepare('SELECT id FROM favorites WHERE user_id = ? AND material_id = ? LIMIT 1');
    $fStmt->execute([$uid, $id]);
    $isFav = (bool)$fStmt->fetch();
}

$qrStmt = $pdo->prepare("SELECT * FROM quality_reports WHERE material_id = ? AND analysis_status = 'completed' ORDER BY analyzed_at DESC LIMIT 1");
$qrStmt->execute([$id]);
$qualityReport = $qrStmt->fetch();

$sRevStmt = $pdo->prepare(
    "SELECT r.rating, r.comment, r.created_at, u.full_name AS reviewer_name
     FROM reviews r
     INNER JOIN users u ON u.id = r.reviewer_id
     WHERE r.target_user_id = ? AND r.review_type = 'seller'
     ORDER BY r.created_at DESC
     LIMIT 3"
);
$sRevStmt->execute([(int)$m['seller_id']]);
$sellerReviewsPreview = $sRevStmt->fetchAll();

$inCompare = in_array($id, $_SESSION['compare_materials'] ?? [], true);
$safetyNotice = get_setting('safety_notice', 'Always inspect structural integrity, moisture exposure, and dimensions in person before completing payment.');

$pageTitle = $m['title'] . ' — BuildBack';
$activeNav = 'browse';
$sidebarActive = 'browse';
$includeLeaflet = ($m['latitude'] !== null && $m['longitude'] !== null);
require_once __DIR__ . '/../includes/header.php';
?>
<?php if (current_user()): ?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="min-width:0;">
<?php else: ?>
<main class="bb-container bb-page-shell">
<?php endif; ?>
  <div style="margin-bottom:16px;font-size:0.86rem;color:var(--bb-muted);">
    <a href="<?= BASE_URL ?>/marketplace/browse.php">Marketplace</a> &rsaquo;
    <a href="<?= BASE_URL ?>/marketplace/browse.php?category_id=<?= (int)$m['category_id'] ?>"><?= e($m['category_name']) ?></a> &rsaquo;
    <span><?= e($m['title']) ?></span>
  </div>

  <div style="display:grid;grid-template-columns:1.15fr 1fr;gap:26px;" class="detail-grid">
    <!-- Left: Gallery & Description -->
    <div style="display:flex;flex-direction:column;gap:20px;">
      <div class="bb-surface-frame" style="padding:14px;">
        <?php $mainImg = $images[0]['image_path'] ?? null; ?>
        <img id="mainGalleryImg" src="<?= asset_url($mainImg) ?>" alt="<?= e($m['title']) ?>" style="width:100%;height:380px;object-fit:cover;border-radius:16px;">
        <?php if (count($images) > 1): ?>
          <div style="display:flex;gap:10px;margin-top:12px;overflow-x:auto;">
            <?php foreach ($images as $img): ?>
              <img src="<?= asset_url($img['image_path']) ?>"
                   onclick="document.getElementById('mainGalleryImg').src=this.src"
                   style="width:76px;height:60px;object-fit:cover;border-radius:10px;cursor:pointer;border:2px solid var(--bb-border);">
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="bb-card bb-card-body">
        <span class="eyebrow">Material Description</span>
        <h2 style="margin:6px 0 12px;font-size:1.3rem;">Specifications &amp; Notes</h2>
        <p style="margin:0;white-space:pre-line;color:var(--bb-ink);"><?= e($m['description']) ?></p>

        <?php
          $specs = json_decode((string)($m['specs_json'] ?? ''), true) ?: [];
          $catSpecs = $specs['category_specs'] ?? [];
        ?>

        <?php if (!empty($specs['damage_details'])): ?>
          <div style="margin-top:14px;padding:12px 14px;border-radius:10px;background:var(--bb-terracotta-soft);border:1px solid rgba(180,83,9,0.22);font-size:0.88rem;">
            <strong style="color:var(--bb-terracotta);">Condition / Wear Notes:</strong> <?= e($specs['damage_details']) ?>
          </div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-top:20px;padding-top:18px;border-top:1px solid var(--bb-border);">
          <div><div class="eyebrow">Total Listed</div><strong><?= e(number_format((float)$m['quantity'], 2)) ?> <?= e($m['unit']) ?></strong></div>
          <div><div class="eyebrow">Remaining Stock</div><strong><?= e(number_format((float)$m['available_stock'], 2)) ?> <?= e($m['unit']) ?></strong></div>
          <?php if (!empty($specs['min_order_qty'])): ?><div><div class="eyebrow">Min Order Qty</div><strong><?= e($specs['min_order_qty']) ?> <?= e($m['unit']) ?></strong></div><?php endif; ?>
          <?php if (!empty($specs['brand'])): ?><div><div class="eyebrow">Brand</div><strong><?= e($specs['brand']) ?></strong></div><?php endif; ?>
          <?php if (!empty($specs['grade'])): ?><div><div class="eyebrow">Grade</div><strong><?= e($specs['grade']) ?></strong></div><?php endif; ?>
          <?php if (!empty($specs['dimensions'])): ?><div><div class="eyebrow">Dimensions</div><strong><?= e($specs['dimensions']) ?></strong></div><?php endif; ?>
          <div><div class="eyebrow">Age</div><strong><?= $m['material_age_months'] !== null ? (int)$m['material_age_months'] . ' months' : 'Not specified' ?></strong></div>
          <div><div class="eyebrow">Views</div><strong><?= (int)$m['views_count'] ?></strong></div>
          <?php foreach ($catSpecs as $ck => $cv): ?>
            <div><div class="eyebrow"><?= e(ucwords(str_replace('_', ' ', $ck))) ?></div><strong><?= e($cv) ?></strong></div>
          <?php endforeach; ?>
        </div>

        <?php if (!empty($specs['pickup_availability']) || !empty($specs['loading_assistance']) || !empty($specs['delivery_preference'])): ?>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-top:16px;padding-top:16px;border-top:1px solid var(--bb-border);font-size:0.86rem;">
            <?php if (!empty($specs['pickup_availability'])): ?><div><div class="eyebrow">Pickup Hours</div><strong><?= e($specs['pickup_availability']) ?></strong></div><?php endif; ?>
            <?php if (!empty($specs['loading_assistance'])): ?><div><div class="eyebrow">Loading Help</div><strong><?= e($specs['loading_assistance']) ?></strong></div><?php endif; ?>
            <?php if (!empty($specs['delivery_preference'])): ?><div><div class="eyebrow">Delivery Option</div><strong><?= e($specs['delivery_preference']) ?></strong></div><?php endif; ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($qualityReport): ?>
        <?php $defects = json_decode((string)$qualityReport['detected_defects'], true) ?: []; ?>
        <div class="bb-card bb-card-body" style="border-color:#C7E3C1;background:#FAFDF9;">
          <div style="display:flex;justify-content:space-between;align-items:center;">
            <span class="badge badge-green">AI Quality Report Attached</span>
            <span style="font-weight:700;color:var(--bb-green-text);">Score: <?= e($qualityReport['quality_score']) ?>/100</span>
          </div>
          <p style="margin:10px 0 6px;font-size:0.9rem;"><?= e($qualityReport['analysis_summary']) ?></p>
          <div style="font-size:0.82rem;color:var(--bb-muted);">
            Estimated Condition: <strong><?= e($qualityReport['estimated_condition']) ?></strong>
            <?php if ($defects): ?> &bull; Findings: <?= e(implode(', ', array_column($defects, 'label'))) ?><?php endif; ?>
          </div>
        </div>
      <?php endif; ?>

      <!-- Safety Information Reminder -->
      <div class="bb-sand-box" style="padding:16px 18px;">
        <div style="font-weight:700;font-size:0.92rem;color:#7C512B;margin-bottom:4px;">Safety &amp; Inspection Reminder</div>
        <p style="margin:0;font-size:0.86rem;color:#6B4E35;"><?= e($safetyNotice) ?> <a href="<?= BASE_URL ?>/pages/faq.php#safety" style="text-decoration:underline;font-weight:600;">Read Inspection Checklist</a></p>
      </div>
    </div>

    <!-- Right: Pricing, Actions, Seller, Location Map -->
    <div style="display:flex;flex-direction:column;gap:18px;">
      <div class="bb-surface-frame bb-card-body" style="padding:26px;">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
          <span class="badge badge-neutral"><?= e($m['category_name']) ?></span>
          <span class="badge <?= condition_badge_class($m['material_condition']) ?>"><?= e($m['material_condition']) ?></span>
          <span class="badge <?= status_badge_class($m['status']) ?>"><?= e($m['status']) ?></span>
        </div>

        <h1 style="margin:6px 0 12px;font-size:1.6rem;line-height:1.25;"><?= e($m['title']) ?></h1>

        <div style="display:flex;align-items:baseline;gap:12px;margin-bottom:16px;flex-wrap:wrap;">
          <div style="font-size:2rem;font-weight:700;color:var(--bb-green-text);"><?= format_currency($m['expected_price']) ?></div>
          <?php if ($m['original_price'] && (float)$m['original_price'] > (float)$m['expected_price']): ?>
            <div style="font-size:1rem;color:var(--bb-muted);text-decoration:line-through;"><?= format_currency($m['original_price']) ?></div>
            <?php $savePct = round((1 - ((float)$m['expected_price'] / (float)$m['original_price'])) * 100); ?>
            <span class="badge badge-green">Save <?= $savePct ?>%</span>
          <?php endif; ?>
          <?php if (!empty($specs['is_negotiable'])): ?>
            <span class="badge badge-sand">Negotiable</span>
          <?php elseif (isset($specs['is_negotiable']) && !$specs['is_negotiable']): ?>
            <span class="badge badge-neutral">Fixed Price</span>
          <?php endif; ?>
        </div>

        <div style="font-size:0.9rem;color:var(--bb-muted);margin-bottom:18px;">
          Location: <strong style="color:var(--bb-ink);"><?= e($m['location_address']) ?><?= !empty($m['locality']) ? ', ' . e($m['locality']) : '' ?>, <?= e($m['city']) ?></strong>
          <?= $m['state'] ? ', ' . e($m['state']) : '' ?><?= !empty($m['pincode']) ? ' – ' . e($m['pincode']) : '' ?>
        </div>

        <div style="display:flex;flex-direction:column;gap:10px;">
          <?php if ($u && $u['role'] === 'admin'): ?>
            <div class="bb-alert bb-alert-info" style="margin:0;font-size:0.86rem;">
              <span><strong>Admin View:</strong> Administrators cannot buy, sell, or negotiate listings.</span>
            </div>
            <a href="<?= BASE_URL ?>/admin/materials.php" class="btn btn-secondary">Moderate in Admin Panel &rarr;</a>
          <?php elseif (!$u || (int)$u['id'] !== (int)$m['seller_id']): ?>
            <?php if ($m['status'] === 'Available' && (float)$m['available_stock'] > 0): ?>
              <button type="button" class="btn btn-primary btn-lg" onclick="document.getElementById('buyNowDrawer').style.display = document.getElementById('buyNowDrawer').style.display === 'none' ? 'block' : 'none';">
                Buy Now / Request Order &rarr;
              </button>
              <div id="buyNowDrawer" style="display:none;padding:14px;background:var(--bb-green-soft);border:1px solid var(--bb-green);border-radius:12px;">
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="buy_now">
                  <?php
                    $bnMinQty = !empty($specs['min_order_qty']) ? min((float)$specs['min_order_qty'], (float)$m['available_stock']) : 1;
                    $bnUnitRate = ((float)$m['quantity'] > 0) ? ((float)$m['expected_price'] / (float)$m['quantity']) : (float)$m['expected_price'];
                  ?>
                  <div style="font-size:0.84rem;font-weight:700;margin-bottom:8px;color:var(--bb-green-text);">
                    Direct Order Request (<?= format_currency($bnUnitRate) ?> / <?= e($m['unit']) ?>)
                  </div>
                  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;">
                    <div style="width:130px;">
                      <label class="form-label" style="font-size:0.76rem;">Qty (<?= e($m['unit']) ?>)</label>
                      <input type="number" step="0.01" min="<?= e($bnMinQty) ?>" max="<?= e($m['available_stock']) ?>" name="order_quantity" class="form-control" value="<?= e($m['available_stock']) ?>" required>
                    </div>
                    <div style="flex:1;min-width:140px;">
                      <label class="form-label" style="font-size:0.76rem;">Note (Optional)</label>
                      <input type="text" name="order_notes" class="form-control" placeholder="Pickup date or note">
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Confirm Request</button>
                  </div>
                </form>
              </div>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/chat/start.php?material_id=<?= $id ?>" class="btn btn-secondary">
              Chat with Seller / Make Offer
            </a>
            <a href="<?= BASE_URL ?>/transport/book.php?material_id=<?= $id ?>" class="btn btn-secondary btn-sm">
              Book Transport for This Material
            </a>
          <?php else: ?>
            <a href="<?= BASE_URL ?>/seller/edit_material.php?id=<?= $id ?>" class="btn btn-primary">Edit My Listing</a>
          <?php endif; ?>

          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn btn-secondary btn-sm" style="flex:1;" onclick="toggleFavorite(<?= $id ?>, this)">
              <?= $isFav ? '&#9829; Saved' : '&#9825; Save' ?>
            </button>
            <button type="button" class="btn <?= $inCompare ? 'btn-primary' : 'btn-secondary' ?> btn-sm" style="flex:1;" onclick="toggleCompare(<?= $id ?>, this)">
              <?= $inCompare ? 'Compared ✓' : '+ Compare' ?>
            </button>
            <a href="<?= BASE_URL ?>/ai/price_predict.php?material_id=<?= $id ?>" class="btn btn-secondary btn-sm" style="flex:1;">
              AI Price
            </a>
          </div>

          <!-- Share / WhatsApp / QR Poster (Feature #12) -->
          <?php
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $shareUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . BASE_URL . '/marketplace/detail.php?id=' . $id;
            $waText = urlencode($m['title'] . ' — ' . format_currency($m['expected_price']) . ' (' . $m['city'] . ') on BuildBack: ' . $shareUrl);
          ?>
          <div style="display:flex;gap:8px;flex-wrap:wrap;padding-top:8px;border-top:1px solid var(--bb-border);">
            <a href="https://wa.me/?text=<?= $waText ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm" style="flex:1;">WhatsApp Share</a>
            <button type="button" class="btn btn-secondary btn-sm" style="flex:1;" onclick="copyListingUrl(<?= json_encode($shareUrl) ?>)">Copy Link</button>
            <button type="button" class="btn btn-secondary btn-sm" onclick="toggleQrPoster()">QR Poster</button>
          </div>
          <div id="qrPosterBox" style="display:none;text-align:center;padding:14px;border:1px dashed var(--bb-border);border-radius:12px;background:#fff;color:#0F172A;">
            <img src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=<?= urlencode($shareUrl) ?>" alt="QR Code" style="width:150px;height:150px;margin:0 auto 8px;">
            <div style="font-weight:700;font-size:0.86rem;"><?= e($m['title']) ?></div>
            <div style="font-size:0.78rem;color:#475569;"><?= format_currency($m['expected_price']) ?> &bull; <?= e($m['city']) ?></div>
          </div>
        </div>
      </div>

      <!-- Seller Info Card -->
      <div class="bb-card bb-card-body">
        <span class="eyebrow">Seller Information</span>
        <div style="display:flex;align-items:center;gap:12px;margin-top:10px;">
          <div class="bb-avatar"><?= e(strtoupper(substr($m['seller_name'], 0, 1))) ?></div>
          <div style="flex:1;">
            <div style="font-weight:700;"><?= e($m['seller_name']) ?></div>
            <div style="font-size:0.82rem;color:var(--bb-muted);">
              <?= e($m['seller_city'] ?: $m['city']) ?>
              <?php if ($m['seller_rating']): ?>
                &bull; &#9733; <?= e($m['seller_rating']) ?> (<?= (int)$m['seller_reviews_count'] ?> reviews)
              <?php endif; ?>
            </div>
          </div>
          <?php if ($m['seller_verified']): ?>
            <span class="badge badge-green">Verified Seller</span>
          <?php endif; ?>
        </div>
        <?php if ($u && !empty($m['seller_phone'])): ?>
          <div style="margin-top:12px;font-size:0.88rem;color:var(--bb-muted);">
            Contact: <strong style="color:var(--bb-ink);"><?= e($m['seller_phone']) ?></strong>
          </div>
        <?php endif; ?>

        <?php if (!empty($sellerReviewsPreview)): ?>
          <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--bb-border);display:flex;flex-direction:column;gap:8px;">
            <?php foreach ($sellerReviewsPreview as $srv): ?>
              <div style="padding:8px 10px;border-radius:10px;background:var(--bb-bg);font-size:0.82rem;">
                <div style="display:flex;justify-content:space-between;gap:6px;">
                  <strong><?= e($srv['reviewer_name']) ?></strong>
                  <strong style="color:#B57A4E;">&#9733; <?= (int)$srv['rating'] ?>/5</strong>
                </div>
                <?php if (!empty($srv['comment'])): ?>
                  <div style="color:var(--bb-muted);margin-top:2px;"><?= e($srv['comment']) ?></div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($u && $u['role'] !== 'admin'): ?>
          <div style="margin-top:12px;">
            <a href="<?= BASE_URL ?>/pages/reviews.php?seller_id=<?= (int)$m['seller_id'] ?>" class="btn btn-secondary btn-sm" style="width:100%;justify-content:center;">
              <?= (int)$m['seller_reviews_count'] > 0 ? 'View Seller Reviews (' . (int)$m['seller_reviews_count'] . ') &rarr;' : 'Seller Reviews &amp; Rate Seller &rarr;' ?>
            </a>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($includeLeaflet): ?>
        <div class="bb-card" style="height:220px;">
          <div id="detailMap" style="width:100%;height:100%;"></div>
        </div>
      <?php endif; ?>

      <!-- Report Listing -->
      <details class="bb-card bb-card-body">
        <summary style="cursor:pointer;font-weight:600;font-size:0.88rem;color:var(--bb-muted);">Report Fake or Misleading Listing</summary>
        <form method="post" style="margin-top:12px;">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="report_listing">
          <div class="form-group">
            <label class="form-label">Reason</label>
            <select name="reason" class="form-select">
              <option value="Fake or Non-existent Material">Fake or Non-existent Material</option>
              <option value="Misleading Price or Condition">Misleading Price or Condition</option>
              <option value="Duplicate Listing">Duplicate Listing</option>
              <option value="Prohibited / Unsafe Item">Prohibited / Unsafe Item</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Details</label>
            <textarea name="description" class="form-control" required placeholder="Describe what looks wrong..."></textarea>
          </div>
          <button type="submit" class="btn btn-terracotta btn-sm">Submit Report</button>
        </form>
      </details>
    </div>
  </div>
<?php if (current_user()): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php endif; ?>

<style>
@media (max-width: 900px) { .detail-grid { grid-template-columns: 1fr !important; } }
</style>
<script>
function copyListingUrl(url) {
  navigator.clipboard?.writeText(url).then(() => showToast('Listing link copied!', 'success')).catch(() => prompt('Copy link:', url));
}
function toggleQrPoster() {
  const el = document.getElementById('qrPosterBox');
  if (el) el.style.display = el.style.display === 'none' ? 'block' : 'none';
}
</script>

<?php if ($includeLeaflet): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const lat = <?= (float)$m['latitude'] ?>;
  const lng = <?= (float)$m['longitude'] ?>;
  const map = L.map('detailMap').setView([lat, lng], 13);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(map);
  L.marker([lat, lng]).addTo(map).bindPopup(<?= json_encode($m['title']) ?>).openPopup();
});
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

