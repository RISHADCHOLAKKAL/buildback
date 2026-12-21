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

$inCompare = in_array($id, $_SESSION['compare_materials'] ?? [], true);
$safetyNotice = get_setting('safety_notice', 'Always inspect structural integrity, moisture exposure, and dimensions in person before completing payment.');

$pageTitle = $m['title'] . ' — BuildBack';
$activeNav = 'browse';
$includeLeaflet = ($m['latitude'] !== null && $m['longitude'] !== null);
require_once __DIR__ . '/../includes/header.php';
?>
<main class="bb-container bb-page-shell">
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

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-top:20px;padding-top:18px;border-top:1px solid var(--bb-border);">
          <div><div class="eyebrow">Total Listed</div><strong><?= e(number_format((float)$m['quantity'], 2)) ?> <?= e($m['unit']) ?></strong></div>
          <div><div class="eyebrow">Available Stock</div><strong><?= e(number_format((float)$m['available_stock'], 2)) ?> <?= e($m['unit']) ?></strong></div>
          <div><div class="eyebrow">Age</div><strong><?= $m['material_age_months'] !== null ? (int)$m['material_age_months'] . ' months' : 'Not specified' ?></strong></div>
          <div><div class="eyebrow">Views</div><strong><?= (int)$m['views_count'] ?></strong></div>
        </div>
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

        <div style="display:flex;align-items:baseline;gap:12px;margin-bottom:16px;">
          <div style="font-size:2rem;font-weight:700;color:var(--bb-green-text);"><?= format_currency($m['expected_price']) ?></div>
          <?php if ($m['original_price'] && (float)$m['original_price'] > (float)$m['expected_price']): ?>
            <div style="font-size:1rem;color:var(--bb-muted);text-decoration:line-through;"><?= format_currency($m['original_price']) ?></div>
            <?php $savePct = round((1 - ((float)$m['expected_price'] / (float)$m['original_price'])) * 100); ?>
            <span class="badge badge-green">Save <?= $savePct ?>%</span>
          <?php endif; ?>
        </div>

        <div style="font-size:0.9rem;color:var(--bb-muted);margin-bottom:18px;">
          Location: <strong style="color:var(--bb-ink);"><?= e($m['location_address']) ?>, <?= e($m['city']) ?></strong>
          <?= $m['state'] ? ', ' . e($m['state']) : '' ?>
        </div>

        <div style="display:flex;flex-direction:column;gap:10px;">
          <?php if (!$u || (int)$u['id'] !== (int)$m['seller_id']): ?>
            <a href="<?= BASE_URL ?>/chat/start.php?material_id=<?= $id ?>" class="btn btn-primary btn-lg">
              Chat with Seller / Make Offer &rarr;
            </a>
            <a href="<?= BASE_URL ?>/transport/book.php?material_id=<?= $id ?>" class="btn btn-secondary">
              Book Transport for This Material
            </a>
          <?php else: ?>
            <a href="<?= BASE_URL ?>/seller/edit_material.php?id=<?= $id ?>" class="btn btn-primary">Edit My Listing</a>
          <?php endif; ?>

          <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <button type="button" class="btn btn-secondary btn-sm" style="flex:1;" onclick="toggleFavorite(<?= $id ?>, this)">
              <?= $isFav ? '&#9829; Saved' : '&#9825; Save Wishlist' ?>
            </button>
            <button type="button" class="btn <?= $inCompare ? 'btn-primary' : 'btn-secondary' ?> btn-sm" style="flex:1;" onclick="toggleCompare(<?= $id ?>, this)">
              <?= $inCompare ? 'Compared ✓' : '+ Compare' ?>
            </button>
            <a href="<?= BASE_URL ?>/ai/price_predict.php?material_id=<?= $id ?>" class="btn btn-secondary btn-sm" style="flex:1;">
              AI Price Check
            </a>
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
</main>

<style>
@media (max-width: 900px) { .detail-grid { grid-template-columns: 1fr !important; } }
</style>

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

