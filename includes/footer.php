<?php
$compareCount = count($_SESSION['compare_materials'] ?? []);
$includeLeaflet = $includeLeaflet ?? false;
$includeChartJs = $includeChartJs ?? false;
?>
<div id="compareFloatBar" class="compare-float-bar" style="<?= $compareCount > 0 ? 'display:flex;' : '' ?>">
  <span><strong id="compareFloatCount"><?= $compareCount ?></strong> material(s) selected to compare</span>
  <a href="<?= BASE_URL ?>/marketplace/compare.php" class="btn btn-primary btn-sm">Compare Now &rarr;</a>
  <button type="button" onclick="clearCompareList()" class="btn btn-ghost btn-sm" style="color:#E5E7EB;">Clear</button>
</div>

<footer class="bb-footer">
  <div class="bb-container" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:28px;">
    <div>
      <div class="bb-brand" style="margin-bottom:10px;">
        <span class="bb-brand-cube" aria-hidden="true"></span>
        <span>BuildBack</span>
      </div>
      <p style="margin:0;max-width:290px;">AI-powered construction material reuse &amp; resale platform connecting builders, contractors, drivers, and eco-conscious buyers.</p>
    </div>
    <div>
      <div style="font-weight:700;color:var(--bb-ink);margin-bottom:10px;">Marketplace</div>
      <div style="display:flex;flex-direction:column;gap:6px;">
        <a href="<?= BASE_URL ?>/marketplace/browse.php">Browse All Materials</a>
        <a href="<?= BASE_URL ?>/marketplace/map.php">Map Discovery</a>
        <a href="<?= BASE_URL ?>/marketplace/compare.php">Material Comparison</a>
        <a href="<?= BASE_URL ?>/driver/directory.php">Find Transport Drivers</a>
      </div>
    </div>
    <div>
      <div style="font-weight:700;color:var(--bb-ink);margin-bottom:10px;">AI Intelligence</div>
      <div style="display:flex;flex-direction:column;gap:6px;">
        <a href="<?= BASE_URL ?>/ai/quality.php">AI Quality Inspection</a>
        <a href="<?= BASE_URL ?>/ai/price_predict.php">Random Forest Price Estimator</a>
        <a href="<?= BASE_URL ?>/ai/price_predict.php#demand">Demand Analytics</a>
      </div>
    </div>
    <div>
      <div style="font-weight:700;color:var(--bb-ink);margin-bottom:10px;">Trust &amp; Support</div>
      <div style="display:flex;flex-direction:column;gap:6px;">
        <a href="<?= BASE_URL ?>/pages/faq.php">FAQ &amp; Platform Guide</a>
        <a href="<?= BASE_URL ?>/pages/faq.php#safety">Material Safety Checklist</a>
        <a href="<?= BASE_URL ?>/pages/complaints.php">Submit a Complaint</a>
      </div>
    </div>
  </div>
  <div class="bb-container" style="margin-top:28px;padding-top:18px;border-top:1px solid var(--bb-border);display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px;">
    <span>&copy; <?= date('Y') ?> BuildBack. Reuse. Rebuild. Save.</span>
    <span>Safety Reminder: Always verify material specs and inspect physical batches before payment.</span>
  </div>
</footer>

<?php if ($includeLeaflet): ?>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<?php endif; ?>
<?php if ($includeChartJs): ?>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" crossorigin=""></script>
<?php endif; ?>
<?php require_once __DIR__ . '/upi_modal.php'; ?>
<script src="<?= BASE_URL ?>/assets/js/app.js"></script>
</body>
</html>

