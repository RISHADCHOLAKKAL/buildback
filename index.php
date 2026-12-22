<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/ml_helpers.php';

$u = current_user();
$uid = $u ? (int)$u['id'] : null;
$pdo = db();

$featured = fetch_materials_list(['sort' => 'popular'], $uid, 4, 0);
$recent = fetch_materials_list(['sort' => 'newest'], $uid, 8, 0);
$categoriesWithCounts = $pdo->query(
    "SELECT c.*, COUNT(m.id) AS active_count
     FROM categories c
     LEFT JOIN materials m ON m.category_id = c.id AND m.status = 'Available'
     WHERE c.is_active = 1
     GROUP BY c.id
     ORDER BY c.sort_order ASC, c.name ASC"
)->fetchAll();
$demand = get_demand_analysis();

$stats = [
    'materials' => (int)$pdo->query("SELECT COUNT(*) FROM materials WHERE status = 'Available'")->fetchColumn(),
    'sellers'   => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE can_sell = 1")->fetchColumn(),
    'drivers'   => (int)$pdo->query("SELECT COUNT(*) FROM drivers")->fetchColumn(),
    'deals'     => (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE status IN ('confirmed','completed')")->fetchColumn(),
];

$pageTitle = 'Construction Material Exchange & AI Valuation';
$activeNav = 'home';
require_once __DIR__ . '/includes/header.php';
?>
<main class="bb-container" style="padding-bottom:36px;">
  <?php $heroPicks = array_slice($featured ?: $recent, 0, 3); ?>
  <!-- Visual Bento Hero -->
  <section class="bb-hero-clean">
    <div class="bb-hero-clean-grid">
      <div>
        <span class="eyebrow">Surplus Material Marketplace</span>
        <h1 class="font-display" style="font-size:clamp(2.1rem,3.8vw,3.15rem);line-height:1.08;margin:10px 0 14px;">
          Leftover Site Stock,<br>
          <span style="color:var(--bb-green);">Verified &amp; Ready to Build.</span>
        </h1>
        <p style="color:var(--bb-muted);font-size:1rem;max-width:480px;margin:0 0 22px;line-height:1.6;">
          Source inspected bricks, TMT steel, cement, timber, and fixtures directly from active job sites at up to 45% below retail.
        </p>

        <!-- Unified Search Bar -->
        <form action="<?= BASE_URL ?>/marketplace/browse.php" method="get" class="bb-hero-search-light">
          <input type="text" name="q" class="form-control" placeholder="Search bricks, steel, cement, doors...">
          <select name="category_id" class="form-select">
            <option value="">All Categories</option>
            <?php foreach ($categoriesWithCounts as $c): ?>
              <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-primary">Search &rarr;</button>
        </form>

        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary">Browse All Stock &rarr;</a>
          <a href="<?= BASE_URL ?>/ai/quality.php" class="btn btn-secondary">AI Quality &amp; Rate Check</a>
          <?php if ($u && !empty($u['can_sell'])): ?>
            <a href="<?= BASE_URL ?>/seller/add_material.php" class="btn btn-terracotta">+ Sell Surplus</a>
          <?php endif; ?>
        </div>

        <div class="bb-hero-meta-strip">
          <span><strong><?= $stats['materials'] ?></strong> Active Lots</span>
          <span>&bull;</span>
          <span><strong><?= $stats['sellers'] ?></strong> Verified Builders</span>
          <span>&bull;</span>
          <span><strong><?= $stats['drivers'] ?></strong> Fleet Carriers</span>
          <span>&bull;</span>
          <span><strong><?= $stats['deals'] ?></strong> Completed Deals</span>
        </div>
      </div>

      <!-- Live Photo Bento Collage of Actual Listings -->
      <div class="bb-bento-grid">
        <?php foreach ($heroPicks as $idx => $hp): ?>
          <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$hp['id'] ?>" class="bb-bento-card">
            <img src="<?= e(asset_url($hp['primary_image'] ?? null)) ?>" alt="<?= e($hp['title']) ?>">
            <div class="bb-bento-overlay">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
                <span class="badge <?= condition_badge_class($hp['material_condition']) ?>"><?= e($hp['material_condition']) ?></span>
                <span class="badge" style="background:rgba(15,23,42,0.75);color:#FFFFFF;"><?= e($hp['city']) ?></span>
              </div>
              <div>
                <div class="bb-bento-title"><?= e($hp['title']) ?></div>
                <div class="bb-bento-sub"><?= format_currency($hp['expected_price']) ?> &bull; <?= e(number_format((float)$hp['available_stock'], 0)) ?> <?= e($hp['unit']) ?></div>
              </div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- Tabbed Live Stock Feed -->
  <section style="margin-top:40px;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;margin-bottom:18px;">
      <div>
        <span class="eyebrow">Live Marketplace Inventory</span>
        <h2 style="margin:4px 0 0;font-size:1.55rem;">Surplus Construction Stock</h2>
      </div>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <div class="bb-tab-bar" role="tablist">
          <button type="button" class="bb-tab-btn active" onclick="switchStockTab('recent', this)">Recent Job Sites (<?= count($recent) ?>)</button>
          <button type="button" class="bb-tab-btn" onclick="switchStockTab('featured', this)">Most Popular (<?= count($featured) ?>)</button>
        </div>
        <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-secondary btn-sm">View Catalog &rarr;</a>
      </div>
    </div>

    <div id="tabRecent" class="bb-grid bb-grid-4">
      <?php foreach ($recent as $m): ?>
        <?php require __DIR__ . '/includes/material_card.php'; ?>
      <?php endforeach; ?>
    </div>

    <div id="tabFeatured" class="bb-grid bb-grid-4" style="display:none;">
      <?php foreach ($featured as $m): ?>
        <?php require __DIR__ . '/includes/material_card.php'; ?>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Category Procurement Directory -->
  <section style="margin-top:46px;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
      <div>
        <span class="eyebrow">Material Directory</span>
        <h2 style="margin:4px 0 0;font-size:1.5rem;">Browse 14 Supply Categories</h2>
      </div>
      <a href="<?= BASE_URL ?>/marketplace/compare.php" class="btn btn-secondary btn-sm">Compare Materials &rarr;</a>
    </div>
    <div class="bb-cat-grid">
      <?php foreach ($categoriesWithCounts as $cat): ?>
        <a href="<?= BASE_URL ?>/marketplace/browse.php?category_id=<?= (int)$cat['id'] ?>" class="bb-cat-tile">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
            <strong style="font-size:0.92rem;color:var(--bb-ink);"><?= e($cat['name']) ?></strong>
            <span class="badge <?= (int)$cat['active_count'] > 0 ? 'badge-green' : 'badge-neutral' ?>"><?= (int)$cat['active_count'] ?></span>
          </div>
          <div style="font-size:0.76rem;color:var(--bb-muted);">Unit: <?= e($cat['default_unit']) ?></div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Regional Demand & End-to-End Site Workflow -->
  <section style="margin-top:46px;" class="bb-grid bb-grid-2">
    <div class="bb-card bb-card-body">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
        <div>
          <span class="eyebrow">Regional Demand Signal</span>
          <h2 style="margin:4px 0 0;font-size:1.25rem;">High-Demand Hubs &amp; Categories</h2>
        </div>
        <a href="<?= BASE_URL ?>/ai/price_predict.php#demand" class="btn btn-secondary btn-sm">Full Analytics</a>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
        <?php foreach ($demand['demand_locations'] as $loc): ?>
          <a href="<?= BASE_URL ?>/marketplace/browse.php?city=<?= urlencode($loc['city']) ?>" class="badge badge-sky">
            <?= e($loc['city']) ?> &bull; <?= (int)$loc['listings'] ?> lots &bull; <?= (int)$loc['views'] ?> views
          </a>
        <?php endforeach; ?>
      </div>
      <div class="bb-table-wrap">
        <table class="bb-table">
          <thead><tr><th>Top Category</th><th>Listings</th><th>Views</th><th>Offers</th></tr></thead>
          <tbody>
            <?php foreach (array_slice($demand['high_demand_categories'], 0, 4) as $hc): ?>
              <tr>
                <td><strong><?= e($hc['name']) ?></strong></td>
                <td><?= (int)$hc['listing_count'] ?></td>
                <td><?= (int)$hc['total_views'] ?></td>
                <td><?= (int)$hc['total_offers'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="bb-card bb-card-body" style="display:flex;flex-direction:column;justify-content:space-between;">
      <div>
        <span class="eyebrow">End-to-End Site Workflow</span>
        <h2 style="margin:4px 0 14px;font-size:1.25rem;">From Inspection to Site Delivery</h2>
        <div class="bb-grid bb-grid-2" style="gap:12px;">
          <a href="<?= BASE_URL ?>/ai/quality.php" class="bb-feature-card" style="padding:14px;">
            <span class="badge badge-green" style="align-self:flex-start;">1. Inspect</span>
            <strong style="font-size:0.92rem;">AI Quality &amp; Damage Check</strong>
            <span style="font-size:0.8rem;color:var(--bb-muted);">Detect cracks, rust &amp; surface wear from photos.</span>
          </a>
          <a href="<?= BASE_URL ?>/ai/price_predict.php" class="bb-feature-card" style="padding:14px;">
            <span class="badge badge-sky" style="align-self:flex-start;">2. Value</span>
            <strong style="font-size:0.92rem;">ML Resale Valuation</strong>
            <span style="font-size:0.8rem;color:var(--bb-muted);">Benchmark unit rates using 420+ market records.</span>
          </a>
          <a href="<?= BASE_URL ?>/chat/inbox.php" class="bb-feature-card" style="padding:14px;">
            <span class="badge badge-sand" style="align-self:flex-start;">3. Negotiate</span>
            <strong style="font-size:0.92rem;">Chat &amp; Counteroffers</strong>
            <span style="font-size:0.8rem;color:var(--bb-muted);">Lock agreed quantity and unit price directly.</span>
          </a>
          <a href="<?= BASE_URL ?>/driver/directory.php" class="bb-feature-card" style="padding:14px;">
            <span class="badge badge-terracotta" style="align-self:flex-start;">4. Dispatch</span>
            <strong style="font-size:0.92rem;">Local Fleet Booking</strong>
            <span style="font-size:0.8rem;color:var(--bb-muted);">Book tippers, lorries &amp; pickup vans nearby.</span>
          </a>
        </div>
      </div>
      <div style="margin-top:16px;padding-top:12px;border-top:1px solid var(--bb-border);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <span style="font-size:0.82rem;color:var(--bb-muted);">Ready to sell leftover site stock?</span>
        <div style="display:flex;gap:8px;">
          <a href="<?= BASE_URL ?>/pages/faq.php#safety" class="btn btn-secondary btn-sm">Safety Guide</a>
          <a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-primary btn-sm">Start Selling &rarr;</a>
        </div>
      </div>
    </div>
  </section>

  <!-- Quick FAQ Accordion -->
  <section style="margin-top:46px;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
      <div>
        <span class="eyebrow">First-Time Guide</span>
        <h2 style="margin:4px 0 0;font-size:1.5rem;">Frequently Asked Questions</h2>
      </div>
      <a href="<?= BASE_URL ?>/pages/faq.php" class="btn btn-secondary btn-sm">Full FAQ &amp; Safety &rarr;</a>
    </div>
    <div class="bb-grid bb-grid-2" style="gap:12px;">
      <details class="bb-card bb-card-body bb-faq-item">
        <summary>How do I buy surplus materials safely?</summary>
        <p style="margin:10px 0 0;font-size:0.88rem;color:var(--bb-muted);">Browse listings, check AI quality &amp; price estimates, negotiate via chat, and follow the Order &amp; Delivery Tracker (Order &rarr; Payment &rarr; Transport &rarr; Review) to keep everything tracked with a downloadable PDF receipt.</p>
      </details>
      <details class="bb-card bb-card-body bb-faq-item">
        <summary>Can one account both buy and sell?</summary>
        <p style="margin:10px 0 0;font-size:0.88rem;color:var(--bb-muted);">Yes. Every Buyer/Seller account supports dual roles with a clean panel switcher so contractors can sell leftover stock from one site and source materials for the next.</p>
      </details>
      <details class="bb-card bb-card-body bb-faq-item">
        <summary>How are seller and driver payments handled?</summary>
        <p style="margin:10px 0 0;font-size:0.88rem;color:var(--bb-muted);">Payments support Cash, UPI, and Bank Transfer with two-step confirmation: the buyer marks paid and the seller/driver confirms receipt before orders or deliveries close.</p>
      </details>
      <details class="bb-card bb-card-body bb-faq-item">
        <summary>Can I change my driver after booking?</summary>
        <p style="margin:10px 0 0;font-size:0.88rem;color:var(--bb-muted);">Yes. Both Buyer and Seller can switch drivers (or reopen to any available driver) from the Order &amp; Delivery Tracker or booking page before fare payment is finalized.</p>
      </details>
    </div>
  </section>
</main>

<script>
function switchStockTab(tab, btnEl) {
  document.querySelectorAll('.bb-tab-btn').forEach(b => b.classList.remove('active'));
  if (btnEl) btnEl.classList.add('active');
  document.getElementById('tabRecent').style.display = tab === 'recent' ? 'grid' : 'none';
  document.getElementById('tabFeatured').style.display = tab === 'featured' ? 'grid' : 'none';
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
