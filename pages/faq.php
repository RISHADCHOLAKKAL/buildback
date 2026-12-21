<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pageTitle = 'FAQ, Help & Safety Guidelines — BuildBack';
$activeNav = 'faq';
$sidebarActive = 'faq';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if (current_user()): ?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="min-width:0;">
<?php else: ?>
<main class="bb-container bb-page-shell" style="max-width:960px;">
<?php endif; ?>
  <div class="bb-surface-frame bb-card-body" style="padding:32px;margin-bottom:24px;">
    <span class="eyebrow">Platform Guide</span>
    <h1 class="font-display" style="font-size:2.1rem;margin:6px 0 8px;">Frequently Asked Questions &amp; Safety</h1>
    <p style="color:var(--bb-muted);margin:0;">Everything you need to buy, sell, inspect, and transport surplus construction materials safely on BuildBack.</p>
  </div>

  <div class="bb-sand-box" id="safety" style="padding:26px;margin-bottom:26px;">
    <span class="badge badge-terracotta">Important Safety Reminder</span>
    <h2 style="margin:10px 0 12px;font-size:1.45rem;">Material Safety &amp; Inspection Checklist</h2>
    <ul style="margin:0;padding-left:20px;display:flex;flex-direction:column;gap:8px;color:#4B3826;">
      <li><strong>Structural Steel &amp; Rebars:</strong> Check for deep pitting corrosion, weld cracks, or bent sections. Surface dust is normal, flaking rust weakens load capacity.</li>
      <li><strong>Cement Bags:</strong> Always verify manufacturing/batch dates and press bags to ensure no moisture hardening or lumps before loading.</li>
      <li><strong>Bricks &amp; Blocks:</strong> Inspect corners for excessive chipping and run a sample tap test for soundness.</li>
      <li><strong>Electrical &amp; Plumbing:</strong> Verify insulation integrity, pressure ratings, and brand markings before installation.</li>
      <li><strong>Use AI Inspection &amp; On-Site Verification:</strong> Run our AI Quality Analyzer on seller photos, then verify the physical stock in person before confirming final payment.</li>
    </ul>
  </div>

  <div style="display:flex;flex-direction:column;gap:14px;">
    <div class="bb-card bb-card-body">
      <h3 style="margin-top:0;font-size:1.05rem;">Can one account both buy and sell materials?</h3>
      <p style="margin:0;color:var(--bb-muted);">Yes. Every registered Buyer or Seller account on BuildBack has dual permissions enabled by default so contractors can sell leftover stock from one site and purchase surplus for the next.</p>
    </div>
    <div class="bb-card bb-card-body">
      <h3 style="margin-top:0;font-size:1.05rem;">How does price bargaining and deal confirmation work?</h3>
      <p style="margin:0;color:var(--bb-muted);">Open any material listing, click <strong>Chat with Seller / Make Offer</strong>, and send a quantity + unit price offer. Sellers can accept, reject, or counteroffer. Once accepted, both buyer and seller confirm final quantity and total price in <strong>Deals &amp; Transactions</strong>.</p>
    </div>
    <div class="bb-card bb-card-body">
      <h3 style="margin-top:0;font-size:1.05rem;">How do AI Quality Analysis and ML Price Prediction work?</h3>
      <p style="margin:0;color:var(--bb-muted);">Our Python computer-vision engine scans uploaded material images for cracks, rust hue coverage, voids, and surface irregularity. Our Random Forest Regression model trains strictly on real marketplace records in MySQL—if insufficient records exist, it transparently informs you instead of showing fake estimates.</p>
    </div>
    <div class="bb-card bb-card-body">
      <h3 style="margin-top:0;font-size:1.05rem;">How do I book and negotiate transport?</h3>
      <p style="margin:0;color:var(--bb-muted);">Visit <strong>Transport</strong> or click <strong>Book Transport</strong> on any confirmed deal. Enter pickup and delivery addresses, propose a fare, and negotiate directly with local tipper, lorry, or pickup van drivers.</p>
    </div>
  </div>
<?php if (current_user()): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

