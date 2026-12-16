<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/ml_helpers.php';

$u = current_user();
$uid = $u ? (int)$u['id'] : null;

$featured = fetch_materials_list(['sort' => 'popular'], $uid, 4, 0);
$recent = fetch_materials_list(['sort' => 'newest'], $uid, 8, 0);
$categories = get_active_categories();

$stats = [
    'materials' => (int)db()->query("SELECT COUNT(*) FROM materials WHERE status = 'Available'")->fetchColumn(),
    'sellers'   => (int)db()->query("SELECT COUNT(*) FROM users WHERE can_sell = 1")->fetchColumn(),
    'drivers'   => (int)db()->query("SELECT COUNT(*) FROM drivers")->fetchColumn(),
    'deals'     => (int)db()->query("SELECT COUNT(*) FROM transactions WHERE status IN ('confirmed','completed')")->fetchColumn(),
];

$pageTitle = 'BuildBack — AI-Powered Construction Material Reuse & Resale';
require_once __DIR__ . '/includes/header.php';
?>
<main class="bb-container" style="padding-bottom:32px;">
  <!-- Hero Section -->
  <section class="bb-hero-frame">
    <div class="bb-hero-grid">
      <div>
        <span class="eyebrow">Circular Construction Marketplace</span>
        <h1 class="bb-hero-title">
          Buy, Verify &amp; Reuse<br>
          <span class="accent-green">Construction Materials</span>
        </h1>
        <p class="bb-hero-subtitle">
          Source leftover bricks, TMT steel, cement, sand, doors, and windows from nearby sites — backed by AI photo quality inspection, ML price estimation, and local transport booking.
        </p>

        <!-- Quick Hero Search Bar -->
        <form action="<?= BASE_URL ?>/marketplace/browse.php" method="get" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px;max-width:500px;">
          <input type="text" name="q" class="form-control" placeholder="Search bricks, TMT steel, cement, doors, sand..." style="flex:1;min-width:210px;">
          <button type="submit" class="btn btn-primary">Search &rarr;</button>
        </form>

        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary btn-lg">
            Explore Marketplace &rarr;
          </a>
          <a href="<?= BASE_URL ?>/ai/quality.php" class="btn btn-secondary btn-lg">
            AI Quality Check
          </a>
          <a href="<?= BASE_URL ?>/marketplace/map.php" class="btn btn-secondary btn-lg">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/></svg>
            Nearby Map
          </a>
          <?php if ($u && !empty($u['can_sell'])): ?>
            <a href="<?= BASE_URL ?>/seller/add_material.php" class="btn btn-terracotta btn-lg">+ Sell Surplus</a>
          <?php endif; ?>
        </div>
      </div>

      <div class="bb-hero-visual">
        <img src="<?= BASE_URL ?>/assets/img/hero-scene.svg" alt="BuildBack AI quality inspection, ML pricing, and local transport workflow">
      </div>
    </div>

    <!-- Live KPI Strip -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-top:30px;padding-top:24px;border-top:1px solid var(--bb-border);">
      <div>
        <div class="eyebrow">Active Listings</div>
        <div style="font-size:1.45rem;font-weight:700;color:var(--bb-ink);"><?= $stats['materials'] ?>+</div>
      </div>
      <div>
        <div class="eyebrow">Registered Builders</div>
        <div style="font-size:1.45rem;font-weight:700;color:var(--bb-ink);"><?= $stats['sellers'] ?>+</div>
      </div>
      <div>
        <div class="eyebrow">Verified Carriers</div>
        <div style="font-size:1.45rem;font-weight:700;color:var(--bb-ink);"><?= $stats['drivers'] ?> Fleet Partners</div>
      </div>
      <div>
        <div class="eyebrow">Completed Deals</div>
        <div style="font-size:1.45rem;font-weight:700;color:var(--bb-green-text);"><?= $stats['deals'] ?> Transactions</div>
      </div>
    </div>
  </section>

  <!-- Core Platform Functions -->
  <section style="margin-top:46px;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
      <div>
        <span class="eyebrow">Platform Capabilities</span>
        <h2 style="margin:6px 0 0;font-size:1.65rem;">Built for Real Construction Workflows</h2>
      </div>
      <a href="<?= BASE_URL ?>/pages/faq.php" class="btn btn-secondary btn-sm">How It Works &rarr;</a>
    </div>
    <div class="bb-grid bb-grid-4">
      <a href="<?= BASE_URL ?>/ai/quality.php" class="bb-feature-card">
        <div class="bb-feature-icon" style="background:var(--bb-green-soft);color:var(--bb-green-text);">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
        </div>
        <span class="badge badge-green" style="align-self:flex-start;">ML Vision</span>
        <h3 style="margin:2px 0 0;font-size:1.05rem;">AI Quality Inspection</h3>
        <p style="margin:0;font-size:0.84rem;color:var(--bb-muted);">Check bricks, steel, sand, and doors from photos to detect Good vs. Damaged condition and specific defects.</p>
      </a>

      <a href="<?= BASE_URL ?>/ai/price_predict.php" class="bb-feature-card">
        <div class="bb-feature-icon" style="background:var(--bb-sky-soft);color:var(--bb-sky-text);">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </div>
        <span class="badge badge-sky" style="align-self:flex-start;">Random Forest ML</span>
        <h3 style="margin:2px 0 0;font-size:1.05rem;">Fair Resale Pricing</h3>
        <p style="margin:0;font-size:0.84rem;color:var(--bb-muted);">Predict fair min–max resale bands and compare asking prices against live marketplace data.</p>
      </a>

      <a href="<?= BASE_URL ?>/chat/inbox.php" class="bb-feature-card">
        <div class="bb-feature-icon" style="background:#FEF3C7;color:#92400E;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        </div>
        <span class="badge badge-sand" style="align-self:flex-start;">Direct Negotiation</span>
        <h3 style="margin:2px 0 0;font-size:1.05rem;">Chat &amp; Live Offers</h3>
        <p style="margin:0;font-size:0.84rem;color:var(--bb-muted);">Message sellers directly, send counteroffers, compare side-by-side specs, and confirm batches.</p>
      </a>

      <a href="<?= BASE_URL ?>/driver/directory.php" class="bb-feature-card">
        <div class="bb-feature-icon" style="background:var(--bb-terracotta-soft);color:var(--bb-terracotta);">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
        </div>
        <span class="badge badge-terracotta" style="align-self:flex-start;">Site Logistics</span>
        <h3 style="margin:2px 0 0;font-size:1.05rem;">Local Transport</h3>
        <p style="margin:0;font-size:0.84rem;color:var(--bb-muted);">Book verified tippers, lorries, and pickup vans nearby with transparent fare negotiation.</p>
      </a>
    </div>
  </section>

  <!-- Category Pills -->
  <section style="margin-top:46px;">
    <div style="text-align:center;margin-bottom:20px;">
      <span class="eyebrow">Browse By Category</span>
      <h2 style="margin:6px 0 0;font-size:1.55rem;">14 Construction Material Categories</h2>
    </div>
    <div style="display:flex;flex-wrap:wrap;justify-content:center;gap:10px;">
      <?php foreach ($categories as $cat): ?>
        <a href="<?= BASE_URL ?>/marketplace/browse.php?category_id=<?= (int)$cat['id'] ?>" class="btn btn-secondary btn-sm">
          <?= e($cat['name']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Featured Materials (Matches Reference "FEATURED PROJECTS" 4-card row) -->
  <section style="margin-top:52px;">
    <div style="text-align:center;margin-bottom:24px;">
      <span class="eyebrow">Featured Materials</span>
      <h2 style="margin:6px 0 0;font-size:1.7rem;">Popular Surplus Stock</h2>
    </div>
    <div class="bb-grid bb-grid-4">
      <?php foreach ($featured as $m): ?>
        <?php require __DIR__ . '/includes/material_card.php'; ?>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Recently Added Materials -->
  <section style="margin-top:52px;">
    <div style="display:flex;justify-content:space-between;align-items:end;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Fresh From Job Sites</span>
        <h2 style="margin:6px 0 0;font-size:1.6rem;">Recently Added Materials</h2>
      </div>
      <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-secondary btn-sm">View All Listings &rarr;</a>
    </div>
    <div class="bb-grid bb-grid-4">
      <?php foreach ($recent as $m): ?>
        <?php require __DIR__ . '/includes/material_card.php'; ?>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Bottom CTA Banner -->
  <section class="bb-sand-box" style="margin-top:54px;padding:34px 32px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:20px;">
    <div>
      <span class="eyebrow">Reduce Site Waste</span>
      <h2 class="font-display" style="font-size:1.55rem;margin:6px 0 4px;color:var(--bb-ink);">
        Turn Surplus Site Stock Into Verified Project Savings
      </h2>
      <p style="margin:0;color:var(--bb-muted);font-size:0.94rem;">Run an AI quality check on your leftover materials or list them for nearby builders in minutes.</p>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
      <a href="<?= BASE_URL ?>/pages/faq.php#safety" class="btn btn-secondary">Safety Guidelines</a>
      <a href="<?= BASE_URL ?>/ai/quality.php" class="btn btn-secondary">Inspect Material</a>
      <a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-primary">Start Selling Today &rarr;</a>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

