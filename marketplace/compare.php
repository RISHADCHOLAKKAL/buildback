<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$ids = array_values(array_unique(array_map('intval', $_SESSION['compare_materials'] ?? [])));
$items = [];
if ($ids) {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare(
        "SELECT m.*, c.name AS category_name, u.full_name AS seller_name, u.seller_verified,
                (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS primary_image,
                (SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.target_user_id = u.id AND r.review_type = 'seller') AS seller_rating
         FROM materials m
         INNER JOIN categories c ON c.id = m.category_id
         INNER JOIN users u ON u.id = m.seller_id
         WHERE m.id IN ({$placeholders})"
    );
    $stmt->execute($ids);
    $items = $stmt->fetchAll();

    $u = current_user();
    log_user_activity($u ? (int)$u['id'] : null, 'comparison', null, null, null, null, ['material_ids' => $ids]);
}

$pageTitle = 'Compare Construction Materials — BuildBack';
$activeNav = 'browse';
$sidebarActive = 'compare';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if (current_user()): ?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="min-width:0;">
<?php else: ?>
<main class="bb-container bb-page-shell">
<?php endif; ?>
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
    <div>
      <span class="eyebrow">Side-by-Side Comparison</span>
      <h1 class="font-display" style="font-size:2rem;margin:6px 0 0;">Compare Selected Materials</h1>
    </div>
    <div style="display:flex;gap:10px;">
      <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-secondary btn-sm">+ Add More Materials</a>
      <?php if ($items): ?>
        <button type="button" onclick="clearCompareList()" class="btn btn-ghost btn-sm">Clear All</button>
      <?php endif; ?>
    </div>
  </div>

  <?php if (empty($items)): ?>
    <div class="bb-card bb-card-body" style="text-align:center;padding:52px 20px;">
      <h3 style="margin-top:0;">No materials selected for comparison</h3>
      <p style="color:var(--bb-muted);">Click <strong>+ Compare</strong> on up to 4 material cards to evaluate price, condition, quantity, location, and seller ratings side by side.</p>
      <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary">Browse Marketplace</a>
    </div>
  <?php else: ?>
    <div class="bb-table-wrap">
      <table class="bb-table">
        <thead>
          <tr>
            <th style="width:180px;">Attribute</th>
            <?php foreach ($items as $it): ?>
              <th>
                <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-start;">
                  <img src="<?= asset_url($it['primary_image']) ?>" style="width:120px;height:80px;object-fit:cover;border-radius:10px;">
                  <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$it['id'] ?>" style="font-size:0.95rem;color:var(--bb-ink);text-transform:none;letter-spacing:0;"><?= e($it['title']) ?></a>
                </div>
              </th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <tr><td><strong>Category</strong></td><?php foreach ($items as $it): ?><td><?= e($it['category_name']) ?></td><?php endforeach; ?></tr>
          <tr><td><strong>Asking Price</strong></td><?php foreach ($items as $it): ?><td><strong style="color:var(--bb-green-text);font-size:1.05rem;"><?= format_currency($it['expected_price']) ?></strong></td><?php endforeach; ?></tr>
          <tr><td><strong>Original / Ref Price</strong></td><?php foreach ($items as $it): ?><td><?= $it['original_price'] ? format_currency($it['original_price']) : '—' ?></td><?php endforeach; ?></tr>
          <tr><td><strong>Condition</strong></td><?php foreach ($items as $it): ?><td><span class="badge <?= condition_badge_class($it['material_condition']) ?>"><?= e($it['material_condition']) ?></span></td><?php endforeach; ?></tr>
          <tr><td><strong>Available Stock</strong></td><?php foreach ($items as $it): ?><td><?= e(number_format((float)$it['available_stock'], 0)) ?> <?= e($it['unit']) ?></td><?php endforeach; ?></tr>
          <tr><td><strong>Location</strong></td><?php foreach ($items as $it): ?><td><?= e($it['location_address']) ?>, <?= e($it['city']) ?></td><?php endforeach; ?></tr>
          <tr><td><strong>Seller</strong></td><?php foreach ($items as $it): ?><td><?= e($it['seller_name']) ?> <?= $it['seller_verified'] ? '<span class="badge badge-green">Verified</span>' : '' ?></td><?php endforeach; ?></tr>
          <tr><td><strong>Seller Rating</strong></td><?php foreach ($items as $it): ?><td><?= $it['seller_rating'] ? '&#9733; ' . e($it['seller_rating']) . '/5' : 'No ratings yet' ?></td><?php endforeach; ?></tr>
          <tr><td><strong>Action</strong></td><?php foreach ($items as $it): ?>
            <td>
              <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <a href="<?= BASE_URL ?>/chat/start.php?material_id=<?= (int)$it['id'] ?>" class="btn btn-primary btn-sm">Offer / Chat</a>
                <button type="button" class="btn btn-ghost btn-sm" onclick="toggleCompare(<?= (int)$it['id'] ?>).then(()=>location.reload())">Remove</button>
              </div>
            </td>
          <?php endforeach; ?></tr>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php if (current_user()): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

