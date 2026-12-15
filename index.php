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
  <!-- Hero Section Matching Design Reference -->
  <section class="bb-hero-frame">
    <div class="bb-hero-grid">
      <div>
        <span class="eyebrow">A Circular Construction Marketplace</span>
        <h1 class="bb-hero-title">
          Build<br>
          Reuse<br>
          <span class="accent-green">Save</span>
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" style="vertical-align:middle;margin-left:2px;">
            <path d="M17 8C8 10 5.9 16.17 3.82 21.34L5.71 22l1-2.3A4.49 4.49 0 0 0 8 20C19 20 22 3 22 3c-1 2-8 2.25-13 3.25S2 11.5 2 13.5s1.75 3.75 1.75 3.75" stroke="#6BAF5D" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </h1>
        <p class="bb-hero-subtitle">
          Buy and sell leftover bricks, steel, timber, cement, and fixtures from verified contractors — powered by AI quality inspection, ML pricing, and on-demand local transport.
        </p>

        <!-- Quick Hero Search Bar -->
        <form action="<?= BASE_URL ?>/marketplace/browse.php" method="get" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px;max-width:480px;">
          <input type="text" name="q" class="form-control" placeholder="Search bricks, TMT steel, tiles, doors..." style="flex:1;min-width:200px;border-radius:999px;padding-left:18px;">
          <button type="submit" class="btn btn-primary">Search &rarr;</button>
        </form>

        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
          <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary btn-lg">
            Explore Materials &rarr;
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
        <img src="<?= BASE_URL ?>/assets/img/hero-scene.svg" alt="BuildBack circular construction marketplace">
      </div>
    </div>

    <!-- Live KPI Strip -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-top:30px;padding-top:24px;border-top:1px solid rgba(229,231,235,0.8);">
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

  <!-- Split Feature Section (Matches Reference "About Me" Split Row) -->
  <section style="margin-top:46px;display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:34px;align-items:center;">
    <div style="position:relative;">
      <div class="bb-surface-frame" style="padding:26px;background:linear-gradient(135deg,#F5E6D3 0%,#FFFFFF 100%);">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
          <div class="bb-card bb-card-body">
            <span class="badge badge-green">Computer Vision</span>
            <h3 style="margin:10px 0 4px;font-size:1rem;">AI Defect Scan</h3>
            <p style="margin:0;font-size:0.82rem;color:var(--bb-muted);">Detects cracks, rust, and surface damage directly from uploaded photos.</p>
          </div>
          <div class="bb-card bb-card-body">
            <span class="badge badge-sky">Random Forest ML</span>
            <h3 style="margin:10px 0 4px;font-size:1rem;">Fair Resale Price</h3>
            <p style="margin:0;font-size:0.82rem;color:var(--bb-muted);">Predicts realistic min–max resale bands from actual marketplace data.</p>
          </div>
          <div class="bb-card bb-card-body">
            <span class="badge badge-sand">Live Bargaining</span>
            <h3 style="margin:10px 0 4px;font-size:1rem;">Chat &amp; Offers</h3>
            <p style="margin:0;font-size:0.82rem;color:var(--bb-muted);">Send counteroffers, share site photos, and confirm agreed quantities.</p>
          </div>
          <div class="bb-card bb-card-body">
            <span class="badge badge-terracotta">Local Transport</span>
            <h3 style="margin:10px 0 4px;font-size:1rem;">Driver Booking</h3>
            <p style="margin:0;font-size:0.82rem;color:var(--bb-muted);">Negotiate fares with tippers, mini trucks, and pickup vans nearby.</p>
          </div>
        </div>
      </div>
    </div>

    <div>
      <span class="eyebrow">Why BuildBack</span>
      <h2 style="font-size:2rem;line-height:1.2;margin:10px 0 14px;">Smart Reuse for Modern Builders</h2>
      <p style="color:var(--bb-muted);margin-bottom:18px;">
        Every construction site ends with valuable leftover stock. BuildBack turns surplus bricks, TMT steel, tiles, timber, and fixtures into affordable resources for nearby projects — reducing landfill waste and cutting material costs.
      </p>
      <div style="display:flex;gap:14px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/ai/quality.php" style="font-weight:700;color:var(--bb-ink);display:inline-flex;align-items:center;gap:6px;">
          Try AI Quality Inspection &rarr;
        </a>
        <a href="<?= BASE_URL ?>/ai/price_predict.php" style="font-weight:700;color:var(--bb-green-text);display:inline-flex;align-items:center;gap:6px;">
          Check ML Price Estimator &rarr;
        </a>
      </div>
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

  <!-- Quote Banner (Matches Reference Bottom Quote) -->
  <section class="bb-sand-box" style="margin-top:54px;padding:34px 30px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:20px;">
    <div>
      <div style="font-size:2rem;line-height:1;color:var(--bb-green);font-weight:700;">&ldquo;</div>
      <p class="font-display" style="font-size:1.65rem;margin:4px 0 0;color:var(--bb-ink);">
        Build sustainable worlds from every leftover block.
      </p>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
      <a href="<?= BASE_URL ?>/pages/faq.php#safety" class="btn btn-secondary">Safety Guidelines</a>
      <a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-primary">Start Selling Today &rarr;</a>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

