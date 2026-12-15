<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];

$stmt = db()->prepare(
    "SELECT m.*, c.name AS category_name, u.full_name AS seller_name, u.seller_verified,
            (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS primary_image,
            1 AS is_favorited
     FROM favorites f
     INNER JOIN materials m ON m.id = f.material_id
     INNER JOIN categories c ON c.id = m.category_id
     INNER JOIN users u ON u.id = m.seller_id
     WHERE f.user_id = ?
     ORDER BY f.created_at DESC"
);
$stmt->execute([$uid]);
$saved = $stmt->fetchAll();

$pageTitle = 'Saved Materials — BuildBack';
$sidebarActive = 'favorites';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
      <div>
        <span class="eyebrow">Wishlist</span>
        <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 0;">Saved Materials</h1>
      </div>
      <a href="<?= BASE_URL ?>/buyer/alerts.php" class="btn btn-secondary btn-sm">Manage Availability Alerts</a>
    </div>

    <?php if (empty($saved)): ?>
      <div class="bb-card bb-card-body" style="text-align:center;padding:48px 20px;">
        <h3 style="margin-top:0;">Your wishlist is empty</h3>
        <p style="color:var(--bb-muted);">Tap the heart icon on any material card to save it here for quick access.</p>
        <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary">Explore Materials</a>
      </div>
    <?php else: ?>
      <div class="bb-grid bb-grid-3">
        <?php foreach ($saved as $m): ?>
          <?php require __DIR__ . '/../includes/material_card.php'; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

