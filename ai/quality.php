<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$u = current_user();
$uid = $u ? (int)$u['id'] : 0;
$pdo = db();

$myMaterials = [];
$pastReports = [];
if ($u) {
    $ms = $pdo->prepare('SELECT id, title FROM materials WHERE seller_id = ? ORDER BY created_at DESC');
    $ms->execute([$uid]);
    $myMaterials = $ms->fetchAll();

    $rs = $pdo->prepare('SELECT qr.*, m.title AS material_title FROM quality_reports qr LEFT JOIN materials m ON m.id = qr.material_id WHERE qr.user_id = ? ORDER BY qr.analyzed_at DESC LIMIT 8');
    $rs->execute([$uid]);
    $pastReports = $rs->fetchAll();
}

$pageTitle = 'AI Material Quality Analysis — BuildBack';
$activeNav = 'ai';
$sidebarActive = 'ai_quality';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="bb-container bb-page-shell">
  <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:14px;margin-bottom:22px;">
    <div>
      <span class="eyebrow">Computer Vision Inspection</span>
      <h1 class="font-display" style="font-size:2.1rem;margin:6px 0 4px;">AI Material Quality Analysis</h1>
      <p style="margin:0;color:var(--bb-muted);">Upload a photo of bricks, steel, timber, or tiles to inspect visible cracks, rust, chipping, and surface wear.</p>
    </div>
    <a href="<?= BASE_URL ?>/ai/price_predict.php" class="btn btn-secondary btn-sm">Open ML Price Predictor &rarr;</a>
  </div>

  <?php if (!$u): ?>
    <div class="bb-alert bb-alert-info">
      <span>Please <a href="<?= BASE_URL ?>/auth/login.php" style="text-decoration:underline;font-weight:700;">sign in</a> to upload images and generate persistent quality inspection reports.</span>
    </div>
  <?php else: ?>
    <div class="bb-grid bb-grid-2">
      <div class="bb-surface-frame bb-card-body" style="padding:26px;">
        <h2 style="margin-top:0;font-size:1.25rem;">Upload Material Photo</h2>
        <form id="qualityForm" onsubmit="runQualityAnalysis(event)" enctype="multipart/form-data">
          <div class="form-group">
            <label class="form-label">Material Image (JPG, PNG, max 5MB)</label>
            <input type="file" name="image" id="qualityImageInput" class="form-control" accept=".jpg,.jpeg,.png" required>
          </div>
          <?php if ($myMaterials): ?>
            <div class="form-group">
              <label class="form-label">Attach to Your Listing (Optional)</label>
              <select name="material_id" class="form-select">
                <option value="">Standalone Inspection</option>
                <?php foreach ($myMaterials as $mm): ?>
                  <option value="<?= (int)$mm['id'] ?>"><?= e($mm['title']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
          <button type="submit" id="analyzeBtn" class="btn btn-primary btn-lg" style="width:100%;">Analyze Image Quality &rarr;</button>
        </form>
      </div>

      <div class="bb-card bb-card-body" id="qualityResultBox">
        <span class="eyebrow">Inspection Report</span>
        <h2 style="margin:6px 0 10px;font-size:1.25rem;">Quality Analysis Output</h2>
        <p style="color:var(--bb-muted);font-size:0.9rem;">Upload an image to run edge-gradient crack detection, HSV rust/oxidation segmentation, and surface damage scoring.</p>
      </div>
    </div>

    <?php if ($pastReports): ?>
      <section style="margin-top:32px;">
        <h2 style="font-size:1.35rem;margin-bottom:14px;">Your Recent Quality Reports</h2>
        <div class="bb-grid bb-grid-2">
          <?php foreach ($pastReports as $rep): $def = json_decode((string)$rep['detected_defects'], true) ?: []; ?>
            <div class="bb-card bb-card-body" style="display:flex;gap:14px;">
              <img src="<?= asset_url($rep['image_path']) ?>" style="width:96px;height:96px;border-radius:12px;object-fit:cover;flex-shrink:0;">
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
</main>

<script>
async function runQualityAnalysis(e) {
  e.preventDefault();
  const btn = document.getElementById('analyzeBtn');
  const box = document.getElementById('qualityResultBox');
  btn.disabled = true;
  btn.textContent = 'Analyzing Pixels...';

  const fd = new FormData(e.target);
  fd.append('csrf_token', window.BUILDBACK_CSRF);

  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/ai_quality.php`, { method: 'POST', body: fd });
    const r = res.report;
    const defectsHtml = (r.detected_defects || []).length
      ? r.detected_defects.map(d => `<span class="badge badge-terracotta">${escapeHtml(d.label)} (${escapeHtml(d.severity)} &bull; ${d.confidence_pct}%)</span>`).join(' ')
      : '<span class="badge badge-green">No major visible defects detected</span>';

    const m = r.metrics || {};
    box.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
        <span class="badge ${r.estimated_condition === 'Good' ? 'badge-green' : (r.estimated_condition === 'Average' ? 'badge-sand' : 'badge-terracotta')}">
          Condition: ${escapeHtml(r.estimated_condition)}
        </span>
        <strong style="font-size:1.3rem;color:var(--bb-green-text);">${r.quality_score !== null ? r.quality_score + ' / 100' : 'Unavailable'}</strong>
      </div>
      <div style="display:flex;gap:14px;margin-bottom:12px;align-items:center;">
        <img src="${r.image_url}" style="width:110px;height:110px;border-radius:12px;object-fit:cover;border:1px solid var(--bb-border);">
        <div>
          <p style="margin:0 0 8px;font-size:0.9rem;">${escapeHtml(r.analysis_summary)}</p>
          <div style="font-size:0.78rem;color:var(--bb-muted);">Date: ${escapeHtml(r.analyzed_at)}</div>
        </div>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;">${defectsHtml}</div>
      ${m.analyzed_resolution ? `
        <div style="font-size:0.78rem;color:var(--bb-muted);background:#F9FAFB;padding:10px;border-radius:10px;">
          Resolution: ${escapeHtml(m.analyzed_resolution)} &bull;
          Crack Edge %: ${m.sharp_crack_edge_pct}% &bull;
          Rust %: ${m.rust_coverage_pct}% &bull;
          Voids/Chipping %: ${m.void_chipping_pct}%
        </div>` : ''}
    `;
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Analyze Image Quality →';
  }
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

