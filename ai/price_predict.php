<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$categories = get_active_categories();
$subtypesMap = get_material_subtypes_map();
$preMatId = (int)($_GET['material_id'] ?? 0);
$preMat = null;
if ($preMatId > 0) {
    $ms = db()->prepare('SELECT * FROM materials WHERE id = ? LIMIT 1');
    $ms->execute([$preMatId]);
    $preMat = $ms->fetch();
}

$demand = get_demand_analysis();
$totalTrainRecords = (int)db()->query('SELECT COUNT(*) FROM materials WHERE expected_price > 0 AND quantity > 0')->fetchColumn();
$csvPath = __DIR__ . '/dataset/material_resale_prices.csv';
$csvDatasetRows = 0;
if (is_file($csvPath)) {
    $lines = file($csvPath, FILE_SKIP_EMPTY_LINES);
    $csvDatasetRows = max(0, count($lines) - 1);
}

$pageTitle = 'ML Price Prediction & Demand Analysis — BuildBack';
$activeNav = 'ai';
$sidebarActive = 'ai_price';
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
      <span class="eyebrow">Random Forest Regression</span>
      <h1 class="font-display" style="font-size:2.1rem;margin:6px 0 4px;">ML Resale Price Estimator &amp; Demand Insights</h1>
      <p style="margin:0;color:var(--bb-muted);">Trained on <strong><?= $csvDatasetRows ?></strong> CSV benchmark records + <strong><?= $totalTrainRecords ?></strong> live marketplace records in MySQL.</p>
    </div>
    <a href="<?= BASE_URL ?>/ai/quality.php" class="btn btn-secondary btn-sm">AI Quality Inspection &rarr;</a>
  </div>

  <div class="bb-grid bb-grid-2" style="margin-bottom:36px;">
    <div class="bb-surface-frame bb-card-body" style="padding:26px;">
      <h2 style="margin-top:0;font-size:1.25rem;">Predict Material Resale Value</h2>
      <form id="pricePredictForm" onsubmit="runPricePrediction(event)">
        <input type="hidden" name="material_id" value="<?= $preMat ? (int)$preMat['id'] : '' ?>">
        <div class="bb-grid bb-grid-2">
          <div class="form-group">
            <label class="form-label">Material Category</label>
            <select name="category_id" id="priceCategorySelect" class="form-select" onchange="onPriceCategoryChange()" required>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" data-name="<?= e($c['name']) ?>" <?= ($preMat && (int)$preMat['category_id'] === (int)$c['id']) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Material Type / Grade</label>
            <select name="material_subtype" id="priceSubtypeSelect" class="form-select" required></select>
          </div>
          <div class="form-group">
            <label class="form-label">Material Condition</label>
            <select name="material_condition" class="form-select">
              <?php foreach (['New', 'Good', 'Average', 'Damaged'] as $cond): ?>
                <option value="<?= $cond ?>" <?= ($preMat && $preMat['material_condition'] === $cond) ? 'selected' : '' ?>><?= $cond ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Quantity</label>
            <input type="number" step="0.01" name="quantity" class="form-control" required value="<?= e($preMat['quantity'] ?? '100') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Original / Reference Total Price (₹)</label>
            <input type="number" step="0.01" name="reference_price" class="form-control" value="<?= e($preMat['original_price'] ?? '') ?>" placeholder="Leave blank to use category median">
          </div>
          <div class="form-group">
            <label class="form-label">Age in Months (Optional)</label>
            <input type="number" name="age_months" class="form-control" min="0" value="<?= e($preMat['material_age_months'] ?? '3') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">City / Location</label>
            <input type="text" name="location_city" class="form-control" value="<?= e($preMat['city'] ?? 'Bengaluru') ?>">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Seller Asking Price to Compare (₹, Optional)</label>
          <input type="number" step="0.01" name="seller_price" class="form-control" value="<?= e($preMat['expected_price'] ?? '') ?>" placeholder="Compare seller ask against ML estimate">
        </div>
        <button type="submit" id="predictBtn" class="btn btn-primary btn-lg" style="width:100%;">Run Random Forest Prediction &rarr;</button>
      </form>
    </div>

    <div class="bb-card bb-card-body" id="predictionResultBox">
      <span class="eyebrow">ML Estimate</span>
      <h2 style="margin:6px 0 10px;font-size:1.25rem;">Predicted Resale Valuation</h2>
      <p style="color:var(--bb-muted);font-size:0.9rem;">Submit the material specs to compute estimated resale price, min–max range across 45 decision trees, and seller price comparison.</p>
    </div>
  </div>

  <!-- Demand Analysis Section -->
  <section id="demand">
    <span class="eyebrow">Real-Time Marketplace Intelligence</span>
    <h2 style="margin:6px 0 18px;font-size:1.6rem;">Construction Material Demand Analysis</h2>
    <div class="bb-grid bb-grid-2">
      <div class="bb-card bb-card-body">
        <h3 style="margin-top:0;font-size:1.1rem;">High-Demand Categories</h3>
        <div class="bb-table-wrap">
          <table class="bb-table">
            <thead><tr><th>Category</th><th>Listings</th><th>Views</th><th>Offers</th><th>Saves</th></tr></thead>
            <tbody>
              <?php foreach ($demand['high_demand_categories'] as $hc): ?>
                <tr>
                  <td><strong><?= e($hc['name']) ?></strong></td>
                  <td><?= (int)$hc['listing_count'] ?></td>
                  <td><?= (int)$hc['total_views'] ?></td>
                  <td><?= (int)$hc['total_offers'] ?></td>
                  <td><?= (int)$hc['total_favorites'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="bb-card bb-card-body">
        <h3 style="margin-top:0;font-size:1.1rem;">Top Demand Locations &amp; Popular Listings</h3>
        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
          <?php foreach ($demand['demand_locations'] as $loc): ?>
            <span class="badge badge-sky"><?= e($loc['city']) ?>: <?= (int)$loc['listings'] ?> listings &bull; <?= (int)$loc['views'] ?> views</span>
          <?php endforeach; ?>
        </div>
        <h4 style="margin:12px 0 8px;font-size:0.96rem;">Most Viewed &amp; Negotiated Materials</h4>
        <div style="display:flex;flex-direction:column;gap:8px;">
          <?php foreach ($demand['popular_materials'] as $pm): ?>
            <div style="display:flex;justify-content:space-between;font-size:0.86rem;padding:8px 0;border-bottom:1px solid var(--bb-border);">
              <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$pm['id'] ?>" style="font-weight:600;text-decoration:underline;"><?= e($pm['title']) ?></a>
              <span style="color:var(--bb-muted);"><?= (int)$pm['views_count'] ?> views &bull; <?= (int)$pm['offer_count'] ?> offers</span>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if (!empty($demand['frequent_searches'])): ?>
          <h4 style="margin:14px 0 8px;font-size:0.96rem;">Frequently Searched Keywords</h4>
          <div style="display:flex;flex-wrap:wrap;gap:6px;">
            <?php foreach ($demand['frequent_searches'] as $fs): ?>
              <span class="badge badge-sand"><?= e($fs['search_query']) ?> (<?= (int)$fs['search_count'] ?>)</span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
<?php if (current_user()): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php endif; ?>

<script>
const PRICE_SUBTYPES = <?= json_encode($subtypesMap) ?>;
function onPriceCategoryChange() {
  populateSubtypeSelect(
    document.getElementById('priceCategorySelect'),
    document.getElementById('priceSubtypeSelect'),
    PRICE_SUBTYPES
  );
}
document.addEventListener('DOMContentLoaded', onPriceCategoryChange);

async function runPricePrediction(e) {
  e.preventDefault();
  const btn = document.getElementById('predictBtn');
  const box = document.getElementById('predictionResultBox');
  btn.disabled = true;
  btn.textContent = 'Training Random Forest...';

  const fd = new FormData(e.target);
  fd.append('csrf_token', window.BUILDBACK_CSRF);

  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/ai_price.php`, { method: 'POST', body: fd });
    const p = res.prediction;

    if (p.status !== 'predicted') {
      box.innerHTML = `
        <div class="bb-alert bb-alert-warning" style="margin:0;">
          <div>
            <strong>Insufficient Training Data</strong>
            <p style="margin:6px 0 0;">${escapeHtml(p.message)}</p>
          </div>
        </div>`;
      return;
    }

    let compHtml = '';
    if (p.comparison) {
      const c = p.comparison;
      compHtml = `
        <div class="bb-sand-box" style="padding:14px;margin-top:14px;">
          <div style="font-weight:700;">Seller Ask Comparison: ₹${c.seller_price.toLocaleString()}</div>
          <div style="font-size:0.9rem;margin-top:4px;">
            <span class="badge badge-green">${escapeHtml(c.verdict)}</span>
            <span style="margin-left:6px;">(${c.difference_pct > 0 ? '+' : ''}${c.difference_pct}% vs ML estimate)</span>
          </div>
        </div>`;
    }

    box.innerHTML = `
      <span class="badge badge-green">${escapeHtml(p.model)}</span>
      <div style="margin-top:14px;">
        <div class="eyebrow">Estimated Resale Value${p.material_subtype ? ' &bull; ' + escapeHtml(p.material_subtype) : ''}</div>
        <div style="font-size:2.2rem;font-weight:700;color:var(--bb-green-text);">₹${Number(p.predicted_price).toLocaleString()}</div>
        ${p.predicted_unit_price ? `<div style="font-size:0.86rem;color:var(--bb-muted);margin-top:2px;">Approx. ₹${Number(p.predicted_unit_price).toLocaleString()} / unit (${p.retention_pct}% value retention)</div>` : ''}
      </div>
      <div class="bb-grid bb-grid-2" style="gap:12px;margin-top:14px;">
        <div style="padding:12px;background:var(--bb-bg);border:1px solid var(--bb-border);border-radius:6px;">
          <div class="eyebrow">Min Estimated</div>
          <strong style="font-size:1.1rem;">₹${Number(p.min_price).toLocaleString()}</strong>
        </div>
        <div style="padding:12px;background:var(--bb-bg);border:1px solid var(--bb-border);border-radius:6px;">
          <div class="eyebrow">Max Estimated</div>
          <strong style="font-size:1.1rem;">₹${Number(p.max_price).toLocaleString()}</strong>
        </div>
      </div>
      ${compHtml}
      <div style="margin-top:14px;font-size:0.8rem;color:var(--bb-muted);">
        Trained on ${p.training_samples_count} samples (${p.csv_samples_count ?? 0} CSV + ${p.db_samples_count ?? 0} Live DB) &bull; Out-of-Bag R&sup2;: ${p.model_r2_score !== null ? p.model_r2_score : 'N/A'}
      </div>
    `;
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Run Random Forest Prediction →';
  }
}

<?php if ($preMat): ?>
document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('pricePredictForm').dispatchEvent(new Event('submit'));
});
<?php endif; ?>
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

