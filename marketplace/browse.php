<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$u = current_user();
$uid = $u ? (int)$u['id'] : null;

$filters = [
    'q'          => trim($_GET['q'] ?? ''),
    'category_id'=> $_GET['category_id'] ?? '',
    'condition'  => $_GET['condition'] ?? '',
    'city'       => trim($_GET['city'] ?? ''),
    'min_price'  => $_GET['min_price'] ?? '',
    'max_price'  => $_GET['max_price'] ?? '',
    'min_qty'    => $_GET['min_qty'] ?? '',
    'sort'       => $_GET['sort'] ?? 'newest',
    'lat'        => $_GET['lat'] ?? '',
    'lng'        => $_GET['lng'] ?? '',
    'radius_km'  => $_GET['radius_km'] ?? '',
];

// Log search history for recommendations & demand analysis when user actively searches
if ($filters['q'] !== '' || $filters['category_id'] !== '' || $filters['city'] !== '') {
    log_user_activity(
        $uid,
        'search',
        null,
        $filters['category_id'] !== '' ? (int)$filters['category_id'] : null,
        $filters['q'] ?: null,
        $filters['city'] ?: null
    );
}

$materials = fetch_materials_list($filters, $uid, 48, 0);
$categories = get_active_categories();

$pageTitle = 'Browse Construction Materials — BuildBack';
$activeNav = 'browse';
$sidebarActive = 'browse';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if (current_user()): ?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="min-width:0;">
<?php else: ?>
<main class="bb-container bb-page-shell">
<?php endif; ?>
  <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:14px;margin-bottom:22px;">
    <div>
      <span class="eyebrow">Marketplace Discovery</span>
      <h1 class="font-display" style="font-size:2.1rem;margin:6px 0 4px;">Find Surplus Construction Materials</h1>
      <p style="margin:0;color:var(--bb-muted);">Filter by category, condition, quantity, price range, or proximity.</p>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
      <a href="<?= BASE_URL ?>/marketplace/map.php" class="btn btn-secondary btn-sm">Open Map View</a>
      <a href="<?= BASE_URL ?>/marketplace/compare.php" class="btn btn-secondary btn-sm">Compare Selected</a>
      <?php if ($u && !empty($u['can_sell'])): ?>
        <a href="<?= BASE_URL ?>/seller/add_material.php" class="btn btn-primary btn-sm">+ List Material</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Filter Bar -->
  <form method="get" class="bb-card bb-card-body" style="margin-bottom:24px;">
    <div class="bb-grid bb-grid-4" style="gap:14px;">
      <div>
        <label class="form-label">Search Material</label>
        <input type="text" name="q" class="form-control" value="<?= e($filters['q']) ?>" placeholder="e.g., bricks, steel, cement">
      </div>
      <div>
        <label class="form-label">Category</label>
        <select name="category_id" class="form-select">
          <option value="">All Categories</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= (string)$filters['category_id'] === (string)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="form-label">Location / City</label>
        <input type="text" name="city" class="form-control" value="<?= e($filters['city']) ?>" placeholder="e.g., Bengaluru, Pune">
      </div>
      <div>
        <label class="form-label">Condition</label>
        <select name="condition" class="form-select">
          <option value="">Any Condition</option>
          <?php foreach (['New', 'Good', 'Average', 'Damaged'] as $cond): ?>
            <option value="<?= $cond ?>" <?= $filters['condition'] === $cond ? 'selected' : '' ?>><?= $cond ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="form-label">Min Price (₹)</label>
        <input type="number" step="0.01" name="min_price" class="form-control" value="<?= e($filters['min_price']) ?>" placeholder="0">
      </div>
      <div>
        <label class="form-label">Max Price (₹)</label>
        <input type="number" step="0.01" name="max_price" class="form-control" value="<?= e($filters['max_price']) ?>" placeholder="100000">
      </div>
      <div>
        <label class="form-label">Min Quantity Needed</label>
        <input type="number" step="1" name="min_qty" class="form-control" value="<?= e($filters['min_qty']) ?>" placeholder="e.g., 50">
      </div>
      <div>
        <label class="form-label">Sort By</label>
        <select name="sort" class="form-select">
          <option value="newest" <?= $filters['sort'] === 'newest' ? 'selected' : '' ?>>Recently Added</option>
          <option value="price_asc" <?= $filters['sort'] === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
          <option value="price_desc" <?= $filters['sort'] === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
          <option value="popular" <?= $filters['sort'] === 'popular' ? 'selected' : '' ?>>Most Popular</option>
          <option value="nearest" <?= $filters['sort'] === 'nearest' ? 'selected' : '' ?>>Nearest Location</option>
        </select>
      </div>
    </div>

    <input type="hidden" name="lat" id="filterLat" value="<?= e($filters['lat']) ?>">
    <input type="hidden" name="lng" id="filterLng" value="<?= e($filters['lng']) ?>">

    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:16px;flex-wrap:wrap;gap:10px;">
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <button type="button" class="btn btn-secondary btn-sm" onclick="useMyLocationFilter()">
          Use My Location (Nearby)
        </button>
        <select name="radius_km" class="form-select" style="width:auto;padding:6px 12px;font-size:0.84rem;">
          <option value="">Any Radius</option>
          <option value="15" <?= $filters['radius_km'] === '15' ? 'selected' : '' ?>>Within 15 km</option>
          <option value="35" <?= $filters['radius_km'] === '35' ? 'selected' : '' ?>>Within 35 km</option>
          <option value="75" <?= $filters['radius_km'] === '75' ? 'selected' : '' ?>>Within 75 km</option>
        </select>
        <?php if ($filters['lat'] && $filters['lng']): ?>
          <span class="badge badge-green">GPS Active</span>
        <?php endif; ?>
      </div>
      <div style="display:flex;gap:10px;">
        <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-ghost btn-sm">Reset</a>
        <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
      </div>
    </div>
  </form>

  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
    <span style="color:var(--bb-muted);font-size:0.9rem;">Showing <strong><?= count($materials) ?></strong> available material listing(s)</span>
    <?php if ($u): ?>
      <a href="<?= BASE_URL ?>/buyer/alerts.php" class="btn btn-secondary btn-sm">Set Availability Alert</a>
    <?php endif; ?>
  </div>

  <?php if (empty($materials)): ?>
    <div class="bb-card bb-card-body" style="text-align:center;padding:48px 20px;">
      <h3 style="margin-top:0;">No materials match those filters</h3>
      <p style="color:var(--bb-muted);">Try widening your price range, clearing the city filter, or creating an availability alert.</p>
      <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary">Show All Materials</a>
    </div>
  <?php else: ?>
    <div class="bb-grid bb-grid-4">
      <?php foreach ($materials as $m): ?>
        <?php require __DIR__ . '/../includes/material_card.php'; ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php if (current_user()): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php endif; ?>

<script>
function useMyLocationFilter() {
  if (!navigator.geolocation) {
    showToast('Geolocation is not supported by your browser.', 'warning');
    return;
  }
  navigator.geolocation.getCurrentPosition(pos => {
    document.getElementById('filterLat').value = pos.coords.latitude.toFixed(6);
    document.getElementById('filterLng').value = pos.coords.longitude.toFixed(6);
    const sortSel = document.querySelector('select[name="sort"]');
    if (sortSel) sortSel.value = 'nearest';
    showToast('Location captured! Applying nearby filter...', 'success');
    document.querySelector('form').submit();
  }, () => {
    showToast('Unable to access your GPS location.', 'error');
  });
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

