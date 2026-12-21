<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$u = current_user();
$uid = $u ? (int)$u['id'] : 0;
$pdo = db();

$categories = get_active_categories();
$subtypesMap = get_material_subtypes_map();
$myMaterials = [];
$pastReports = [];
if ($u) {
    $ms = $pdo->prepare(
        'SELECT id, title, category_id, quantity, unit, original_price, expected_price, material_age_months, city
         FROM materials WHERE seller_id = ? ORDER BY created_at DESC'
    );
    $ms->execute([$uid]);
    $myMaterials = $ms->fetchAll();

    $rs = $pdo->prepare('SELECT qr.*, m.title AS material_title FROM quality_reports qr LEFT JOIN materials m ON m.id = qr.material_id WHERE qr.user_id = ? ORDER BY qr.analyzed_at DESC LIMIT 8');
    $rs->execute([$uid]);
    $pastReports = $rs->fetchAll();
}

$defaultCity = !empty($u['city']) ? $u['city'] : 'Bengaluru';

$pageTitle = 'AI Material Quality & Rate Analysis — BuildBack';
$activeNav = 'ai';
$sidebarActive = 'ai_quality';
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
      <span class="eyebrow">Computer Vision + ML Valuation</span>
      <h1 class="font-display" style="font-size:2.1rem;margin:6px 0 4px;">AI Material Quality &amp; Rate Analysis</h1>
      <p style="margin:0;color:var(--bb-muted);">Upload a photo and enter material quantity/weight to inspect quality (Good vs. Damaged), identify defects, and predict the approximate resale rate.</p>
    </div>
    <a href="<?= BASE_URL ?>/ai/price_predict.php" class="btn btn-secondary btn-sm">Standalone Price Estimator &rarr;</a>
  </div>

  <?php if (!$u): ?>
    <div class="bb-alert bb-alert-info">
      <span>Please <a href="<?= BASE_URL ?>/auth/login.php" style="text-decoration:underline;font-weight:700;">sign in</a> to upload images and generate quality &amp; resale rate reports.</span>
    </div>
  <?php else: ?>
    <div class="bb-grid bb-grid-2">
      <div class="bb-surface-frame bb-card-body" style="padding:24px;">
        <h2 style="margin-top:0;font-size:1.2rem;">Upload Photo &amp; Material Specs</h2>
        <form id="qualityForm" onsubmit="runQualityAnalysis(event)" enctype="multipart/form-data">
          <div class="form-group">
            <label class="form-label">Material Image (JPG, PNG, max 5MB)</label>
            <input type="file" name="image" id="qualityImageInput" class="form-control" accept=".jpg,.jpeg,.png" onchange="previewQualityImage(this)" required>
            <div id="qualityPreviewWrap" style="display:none;margin-top:10px;">
              <img id="qualityPreviewImg" alt="Selected material preview" style="width:100%;max-height:180px;object-fit:cover;border-radius:6px;border:1px solid var(--bb-border);">
            </div>
          </div>

          <?php if ($myMaterials): ?>
            <div class="form-group">
              <label class="form-label">Attach to Your Listing (Optional — Auto-fills specs)</label>
              <select name="material_id" id="qualityMaterialSelect" class="form-select" onchange="prefillFromListing(this)">
                <option value="">Standalone Inspection</option>
                <?php foreach ($myMaterials as $mm): ?>
                  <option value="<?= (int)$mm['id'] ?>"
                          data-category-id="<?= (int)$mm['category_id'] ?>"
                          data-quantity="<?= e($mm['quantity']) ?>"
                          data-age="<?= e($mm['material_age_months'] ?? '') ?>"
                          data-city="<?= e($mm['city'] ?? '') ?>"
                          data-orig-price="<?= e($mm['original_price'] ?? '') ?>"
                          data-expected-price="<?= e($mm['expected_price'] ?? '') ?>">
                    <?= e($mm['title']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>

          <div class="bb-grid bb-grid-2">
            <div class="form-group">
              <label class="form-label">Material Category</label>
              <select name="category_id" id="qualityCategorySelect" class="form-select" onchange="onQualityCategoryChange()" required>
                <?php foreach ($categories as $c): ?>
                  <option value="<?= (int)$c['id'] ?>" data-name="<?= e($c['name']) ?>" data-unit="<?= e($c['default_unit']) ?>">
                    <?= e($c['name']) ?> (<?= e($c['default_unit']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group">
              <label class="form-label">Material Type / Grade</label>
              <select name="material_subtype" id="qualitySubtypeSelect" class="form-select" required></select>
            </div>

            <div class="form-group">
              <label class="form-label" id="qualityQtyLabel">Quantity / Weight (<?= e($categories[0]['default_unit'] ?? 'Units') ?>)</label>
              <input type="number" step="0.01" min="0.01" name="quantity" id="qualityQtyInput" class="form-control" value="100" required>
            </div>

            <div class="form-group">
              <label class="form-label">Age in Months (Optional)</label>
              <input type="number" min="0" name="age_months" id="qualityAgeInput" class="form-control" value="3">
            </div>

            <div class="form-group">
              <label class="form-label">City / Location</label>
              <input type="text" name="location_city" id="qualityCityInput" class="form-control" value="<?= e($defaultCity) ?>">
            </div>

            <div class="form-group">
              <label class="form-label">New / Original Total Price (₹, Optional)</label>
              <input type="number" step="0.01" min="0" name="reference_price" id="qualityRefPriceInput" class="form-control" placeholder="Blank = market median">
            </div>

            <div class="form-group">
              <label class="form-label">Your Asking Total Price (₹, Optional)</label>
              <input type="number" step="0.01" min="0" name="seller_price" id="qualitySellerPriceInput" class="form-control" placeholder="Compare against ML rate">
            </div>
          </div>

          <button type="submit" id="analyzeBtn" class="btn btn-primary btn-lg" style="width:100%;">Analyze Quality &amp; Predict Rate &rarr;</button>
        </form>
      </div>

      <div class="bb-card bb-card-body" id="qualityResultBox">
        <span class="eyebrow">Inspection &amp; Valuation Output</span>
        <h2 style="margin:6px 0 10px;font-size:1.2rem;">Quality &amp; Resale Rate Report</h2>
        <p style="color:var(--bb-muted);font-size:0.9rem;">
          Upload a material photo and enter quantity or weight. The system will inspect the photo for cracks, rust, chipping, and wear, then automatically estimate the resale rate based on the detected condition and market dataset.
        </p>
      </div>
    </div>

    <?php if ($pastReports): ?>
      <section style="margin-top:32px;">
        <h2 style="font-size:1.35rem;margin-bottom:14px;">Your Recent Quality Reports</h2>
        <div class="bb-grid bb-grid-2">
          <?php foreach ($pastReports as $rep): $def = json_decode((string)$rep['detected_defects'], true) ?: []; ?>
            <div class="bb-card bb-card-body" style="display:flex;gap:14px;">
              <img src="<?= asset_url($rep['image_path']) ?>" style="width:92px;height:92px;border-radius:6px;object-fit:cover;flex-shrink:0;">
              <div style="flex:1;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                  <span class="badge <?= condition_badge_class($rep['estimated_condition']) ?>"><?= e($rep['estimated_condition']) ?></span>
                  <strong><?= $rep['quality_score'] !== null ? e($rep['quality_score']) . '/100' : 'Unavailable' ?></strong>
                </div>
                <p style="margin:8px 0 4px;font-size:0.86rem;"><?= e($rep['analysis_summary']) ?></p>
                <div style="font-size:0.76rem;color:var(--bb-muted);">
                  Analyzed: <?= e($rep['analyzed_at']) ?>
                  <?= $rep['material_title'] ? ' &bull; ' . e($rep['material_title']) : '' ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>
  <?php endif; ?>
<?php if (current_user()): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php endif; ?>

<script>
const QUALITY_SUBTYPES = <?= json_encode($subtypesMap) ?>;

function onQualityCategoryChange() {
  const catSel = document.getElementById('qualityCategorySelect');
  const subSel = document.getElementById('qualitySubtypeSelect');
  populateSubtypeSelect(catSel, subSel, QUALITY_SUBTYPES);
  updateQualityUnitLabel();
}

document.addEventListener('DOMContentLoaded', onQualityCategoryChange);

function updateQualityUnitLabel() {
  const sel = document.getElementById('qualityCategorySelect');
  const lbl = document.getElementById('qualityQtyLabel');
  if (!sel || !lbl) return;
  const opt = sel.options[sel.selectedIndex];
  const unit = (opt && opt.dataset.unit) ? opt.dataset.unit : 'Units';
  lbl.textContent = `Quantity / Weight (${unit})`;
}

function prefillFromListing(sel) {
  const opt = sel.options[sel.selectedIndex];
  if (!opt || !opt.value) return;
  const catSel = document.getElementById('qualityCategorySelect');
  if (opt.dataset.categoryId && catSel) {
    catSel.value = opt.dataset.categoryId;
    onQualityCategoryChange();
  }
  if (opt.dataset.quantity) document.getElementById('qualityQtyInput').value = opt.dataset.quantity;
  if (opt.dataset.age !== '') document.getElementById('qualityAgeInput').value = opt.dataset.age;
  if (opt.dataset.city) document.getElementById('qualityCityInput').value = opt.dataset.city;
  if (opt.dataset.origPrice) document.getElementById('qualityRefPriceInput').value = opt.dataset.origPrice;
  if (opt.dataset.expectedPrice) document.getElementById('qualitySellerPriceInput').value = opt.dataset.expectedPrice;
}

function previewQualityImage(input) {
  const wrap = document.getElementById('qualityPreviewWrap');
  const img = document.getElementById('qualityPreviewImg');
  if (input.files && input.files[0]) {
    img.src = URL.createObjectURL(input.files[0]);
    wrap.style.display = 'block';
  } else {
    wrap.style.display = 'none';
  }
}

async function runQualityAnalysis(e) {
  e.preventDefault();
  const btn = document.getElementById('analyzeBtn');
  const box = document.getElementById('qualityResultBox');
  btn.disabled = true;
  btn.textContent = 'Analyzing Quality & Rate...';

  const fd = new FormData(e.target);
  fd.append('csrf_token', window.BUILDBACK_CSRF);

  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/ai_quality.php`, { method: 'POST', body: fd });
    const r = res.report;
    if (r.status !== 'completed') {
      box.innerHTML = `
        <div class="bb-alert bb-alert-warning" style="margin-bottom:14px;">
          <div>
            <strong>Not a Construction Material Image</strong>
            <div style="margin-top:4px;font-size:0.86rem;">${escapeHtml(r.analysis_summary)}</div>
          </div>
        </div>
        <div style="display:flex;gap:14px;align-items:center;">
          <img src="${r.image_url}" style="width:104px;height:104px;border-radius:6px;object-fit:cover;border:1px solid var(--bb-border);">
          <div style="font-size:0.86rem;color:var(--bb-muted);">
            Condition &amp; resale rate prediction were skipped because this image does not appear to show a construction material (bricks, steel, cement, sand, tiles, wood, doors, or windows).
          </div>
        </div>
      `;
      return;
    }

    const defectsHtml = (r.detected_defects || []).length
      ? r.detected_defects.map(d => `<span class="badge badge-terracotta">${escapeHtml(d.label)} (${escapeHtml(d.severity)} &bull; ${d.confidence_pct}%)</span>`).join(' ')
      : '<span class="badge badge-green">No major visible defects detected</span>';

    const m = r.metrics || {};
    const isGood = r.estimated_condition === 'Good';
    const verdictLabel = isGood
      ? 'Good (No Major Damage)'
      : (r.estimated_condition === 'Average' ? 'Average (Minor Wear)' : 'Not Good — Damaged');
    const engineLabel = m.model_used === 'cv_heuristic_fallback'
      ? 'CV Heuristic Fallback'
      : (m.model_used ? `ML Model (${escapeHtml(m.model_used)})` : 'AI Inspection');

    const p = r.price_prediction;
    let priceHtml = '';
    if (p && p.status === 'predicted') {
      const unitLabel = escapeHtml(p.unit || 'Unit');
      let compLine = '';
      if (p.comparison) {
        compLine = `
          <div style="margin-top:8px;padding-top:8px;border-top:1px solid var(--bb-border);font-size:0.84rem;">
            Asking ₹${Number(p.comparison.seller_price).toLocaleString()} &rarr;
            <span class="badge badge-sky">${escapeHtml(p.comparison.verdict)}</span>
            (${p.comparison.difference_pct > 0 ? '+' : ''}${p.comparison.difference_pct}%)
          </div>`;
      }
      priceHtml = `
        <div style="margin-top:14px;padding:14px;background:var(--bb-bg);border:1px solid var(--bb-border);border-left:4px solid var(--bb-green);border-radius:6px;">
          <div style="display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:8px;">
            <div>
              <div class="eyebrow">Estimated Resale Rate (${escapeHtml(p.condition_used || r.estimated_condition)}${p.material_subtype ? ' &bull; ' + escapeHtml(p.material_subtype) : ''})</div>
              <div style="font-size:1.7rem;font-weight:800;color:var(--bb-green-text);margin-top:2px;">
                ₹${Number(p.predicted_price).toLocaleString()}
              </div>
              <div style="font-size:0.84rem;color:var(--bb-muted);">
                Approx. <strong>₹${Number(p.predicted_unit_price).toLocaleString()} / ${unitLabel}</strong> &bull; ${p.retention_pct}% value retention
              </div>
            </div>
            <div style="text-align:right;font-size:0.82rem;color:var(--bb-muted);">
              <div>Fair Range: <strong>₹${Number(p.min_price).toLocaleString()} – ₹${Number(p.max_price).toLocaleString()}</strong></div>
              <div>${p.training_samples_count} samples (${p.csv_samples_count ?? 0} CSV + ${p.db_samples_count ?? 0} DB) &bull; R&sup2;: ${p.model_r2_score ?? 'N/A'}</div>
            </div>
          </div>
          ${compLine}
        </div>`;
    }

    box.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <span class="badge ${isGood ? 'badge-green' : (r.estimated_condition === 'Average' ? 'badge-sand' : 'badge-terracotta')}">
            ${verdictLabel}
          </span>
          <span class="badge badge-neutral" style="font-size:0.74rem;">${engineLabel}</span>
        </div>
        <strong style="font-size:1.3rem;color:${isGood ? 'var(--bb-green-text)' : '#B91C1C'};">${r.quality_score !== null ? r.quality_score + ' / 100' : 'Unavailable'}</strong>
      </div>
      <div style="display:flex;gap:14px;margin-bottom:12px;align-items:center;">
        <img src="${r.image_url}" style="width:104px;height:104px;border-radius:6px;object-fit:cover;border:1px solid var(--bb-border);">
        <div>
          <p style="margin:0 0 8px;font-size:0.9rem;">${escapeHtml(r.analysis_summary)}</p>
          <div style="font-size:0.78rem;color:var(--bb-muted);">Date: ${escapeHtml(r.analyzed_at)}</div>
        </div>
      </div>
      <div style="margin-bottom:12px;">
        <div style="font-size:0.78rem;font-weight:600;color:var(--bb-muted);margin-bottom:6px;">
          ${isGood ? 'Inspection Findings:' : 'Detected Damage / Defects:'}
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:6px;">${defectsHtml}</div>
      </div>
      ${priceHtml}
      ${m.analyzed_resolution ? `
        <div style="margin-top:12px;font-size:0.78rem;color:var(--bb-muted);background:var(--bb-bg);padding:10px;border-radius:6px;border:1px solid var(--bb-border);">
          Resolution: ${escapeHtml(m.analyzed_resolution)} &bull;
          Crack Edge %: ${m.sharp_crack_edge_pct}% &bull;
          Rust %: ${m.rust_coverage_pct}% &bull;
          Voids/Chipping %: ${m.void_chipping_pct}%
          ${m.predicted_class ? ` &bull; Class: ${escapeHtml(m.predicted_class)} (${m.prediction_confidence_pct}%)` : ''}
        </div>` : ''}
    `;
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Analyze Quality & Predict Rate →';
  }
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
