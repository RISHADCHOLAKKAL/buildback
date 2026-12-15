<?php
/**
 * Reusable Material Card Partial
 * Expects $m (array with material fields + primary_image + category_name + seller_name + seller_verified + is_favorited)
 */
$compareIds = $_SESSION['compare_materials'] ?? [];
$inCompare = in_array((int)$m['id'], $compareIds, true);
$isFav = !empty($m['is_favorited']);
$imgSrc = asset_url($m['primary_image'] ?? null);
?>
<article class="material-card">
  <div class="material-card-media">
    <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$m['id'] ?>">
      <img src="<?= e($imgSrc) ?>" alt="<?= e($m['title']) ?>" loading="lazy">
    </a>
    <div class="material-card-overlay">
      <span class="badge <?= condition_badge_class($m['material_condition']) ?>"><?= e($m['material_condition']) ?></span>
      <div style="display:flex;gap:6px;">
        <button type="button"
                class="btn-icon-circle"
                style="width:34px;height:34px;color:<?= $isFav ? '#DC2626' : '#4B5563' ?>;"
                onclick="toggleFavorite(<?= (int)$m['id'] ?>, this)"
                title="Save to Wishlist">
          <?= $isFav ? '&#9829;' : '&#9825;' ?>
        </button>
      </div>
    </div>
  </div>
  <div class="material-card-body">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
      <span class="eyebrow" style="color:var(--bb-terracotta);"><?= e($m['category_name'] ?? 'Material') ?></span>
      <span class="badge <?= status_badge_class($m['status']) ?>"><?= e($m['status']) ?></span>
    </div>
    <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$m['id'] ?>" class="material-card-title"><?= e($m['title']) ?></a>
    <div class="material-card-meta">
      <span><?= e(number_format((float)$m['available_stock'], 0)) ?> <?= e($m['unit']) ?></span>
      <span>&bull;</span>
      <span><?= e($m['city']) ?></span>
      <?php if (!empty($m['distance_km'])): ?>
        <span>&bull; <?= number_format((float)$m['distance_km'], 1) ?> km</span>
      <?php endif; ?>
    </div>
    <div style="font-size:0.78rem;color:var(--bb-muted);display:flex;align-items:center;gap:6px;">
      <span>By <?= e($m['seller_name'] ?? 'Seller') ?></span>
      <?php if (!empty($m['seller_verified'])): ?>
        <span class="badge badge-green" style="padding:1px 7px;font-size:0.68rem;">Verified</span>
      <?php endif; ?>
    </div>
    <div class="material-card-footer">
      <div>
        <div class="material-price"><?= format_currency($m['expected_price']) ?></div>
        <?php if (!empty($m['original_price']) && (float)$m['original_price'] > (float)$m['expected_price']): ?>
          <div style="font-size:0.74rem;color:var(--bb-muted);text-decoration:line-through;"><?= format_currency($m['original_price']) ?></div>
        <?php endif; ?>
      </div>
      <div style="display:flex;gap:6px;">
        <button type="button"
                class="btn btn-sm <?= $inCompare ? 'btn-primary' : 'btn-secondary' ?>"
                onclick="toggleCompare(<?= (int)$m['id'] ?>, this)"
                title="Compare Material">
          <?= $inCompare ? 'Compared ✓' : '+ Compare' ?>
        </button>
        <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$m['id'] ?>" class="btn btn-primary btn-sm">View</a>
      </div>
    </div>
  </div>
</article>

