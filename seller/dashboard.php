<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role(['seller']);
$uid = (int)$user['id'];
$pdo = db();

$totalListings = (int)$pdo->query("SELECT COUNT(*) FROM materials WHERE seller_id = {$uid}")->fetchColumn();
$activeListings = (int)$pdo->query("SELECT COUNT(*) FROM materials WHERE seller_id = {$uid} AND status = 'Available'")->fetchColumn();
$reservedListings = (int)$pdo->query("SELECT COUNT(*) FROM materials WHERE seller_id = {$uid} AND status = 'Reserved'")->fetchColumn();
$soldListings = (int)$pdo->query("SELECT COUNT(*) FROM materials WHERE seller_id = {$uid} AND status = 'Sold'")->fetchColumn();
$pendingOffers = (int)$pdo->query("SELECT COUNT(*) FROM offers WHERE seller_id = {$uid} AND status IN ('pending','countered')")->fetchColumn();
$paidRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM transactions WHERE seller_id = {$uid} AND payment_status = 'paid' AND status != 'cancelled'")->fetchColumn();
$pendingRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM transactions WHERE seller_id = {$uid} AND payment_status IN ('unpaid','marked_paid') AND status IN ('pending_confirmation','confirmed')")->fetchColumn();
$salesTotal = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM transactions WHERE seller_id = {$uid} AND status IN ('confirmed','completed')")->fetchColumn();

$recentOffersStmt = $pdo->prepare(
    "SELECT o.*, m.title AS material_title, u.full_name AS buyer_name
     FROM offers o
     INNER JOIN materials m ON m.id = o.material_id
     INNER JOIN users u ON u.id = o.buyer_id
     WHERE o.seller_id = ?
     ORDER BY o.created_at DESC LIMIT 6"
);
$recentOffersStmt->execute([$uid]);
$recentOffers = $recentOffersStmt->fetchAll();

$recentListingsStmt = $pdo->prepare(
    "SELECT m.*, c.name AS category_name,
            (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS primary_image
     FROM materials m
     INNER JOIN categories c ON c.id = m.category_id
     WHERE m.seller_id = ?
     ORDER BY m.created_at DESC LIMIT 5"
);
$recentListingsStmt->execute([$uid]);
$recentListings = $recentListingsStmt->fetchAll();

$recentSalesStmt = $pdo->prepare(
    "SELECT t.id, t.transaction_code, t.total_amount, t.status, t.payment_status, t.payment_method,
            m.title AS material_title, b.full_name AS buyer_name
     FROM transactions t
     INNER JOIN materials m ON m.id = t.material_id
     INNER JOIN users b ON b.id = t.buyer_id
     WHERE t.seller_id = ?
     ORDER BY t.created_at DESC LIMIT 6"
);
$recentSalesStmt->execute([$uid]);
$recentSales = $recentSalesStmt->fetchAll();

$sellerRevStmt = $pdo->prepare(
    "SELECT r.*, u.full_name AS reviewer_name, tx.transaction_code, m.title AS material_title
     FROM reviews r
     INNER JOIN users u ON u.id = r.reviewer_id
     LEFT JOIN transactions tx ON tx.id = r.transaction_id
     LEFT JOIN materials m ON m.id = tx.material_id
     WHERE r.target_user_id = ? AND r.review_type = 'seller'
     ORDER BY r.created_at DESC
     LIMIT 10"
);
$sellerRevStmt->execute([$uid]);
$sellerReviews = $sellerRevStmt->fetchAll();
$sellerRatingAvg = (float)($pdo->query("SELECT COALESCE(ROUND(AVG(rating), 1), 0) FROM reviews WHERE target_user_id = {$uid} AND review_type = 'seller'")->fetchColumn() ?: 0);

$pageTitle = 'Seller Dashboard — BuildBack';
$sidebarActive = 'seller_dash';
$includeChartJs = true;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:22px;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Seller Workspace</span>
        <h1 class="font-display" style="font-size:1.95rem;margin:6px 0 0;">Seller Dashboard</h1>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/ai/price_predict.php" class="btn btn-secondary btn-sm">ML Price Estimator</a>
        <a href="<?= BASE_URL ?>/seller/add_material.php" class="btn btn-primary btn-sm">+ Add New Material</a>
      </div>
    </div>

    <?php if (!$user['seller_verified']): ?>
      <div class="bb-alert bb-alert-warning">
        <span>Your seller profile is not yet verified. <a href="<?= BASE_URL ?>/pages/profile.php#kyc-verification" style="text-decoration:underline;font-weight:700;">Fill Seller KYC Verification</a> to earn the Verified Seller badge.</span>
      </div>
    <?php endif; ?>

    <div class="bb-grid bb-grid-4">
      <div class="kpi-card"><div class="kpi-label">Total Listings</div><div class="kpi-value"><?= $totalListings ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Available / Reserved</div><div class="kpi-value" style="color:var(--bb-green-text);"><?= $activeListings ?> / <?= $reservedListings ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Sold Lots</div><div class="kpi-value" style="color:var(--bb-sky-text);"><?= $soldListings ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Active Offers</div><div class="kpi-value" style="color:var(--bb-terracotta);"><?= $pendingOffers ?></div></div>
    </div>

    <div class="bb-grid bb-grid-2">
      <div class="kpi-card" style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
        <div>
          <div class="kpi-label">Verified Paid Earnings</div>
          <div class="kpi-value" style="color:var(--bb-green-text);"><?= format_currency($paidRevenue) ?></div>
          <div style="font-size:0.8rem;color:var(--bb-muted);margin-top:4px;">Pending Payment: <strong><?= format_currency($pendingRevenue) ?></strong></div>
        </div>
        <a href="<?= BASE_URL ?>/buyer/transactions.php" class="btn btn-primary btn-sm">Sales &amp; Deals &rarr;</a>
      </div>
      <div class="bb-card bb-card-body" style="padding:16px 20px;">
        <div class="kpi-label" style="margin-bottom:8px;">Inventory Breakdown</div>
        <canvas id="sellerStockChart" height="90"></canvas>
      </div>
    </div>

    <div class="bb-grid bb-grid-2">
      <div class="bb-card bb-card-body">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
          <h2 style="margin:0;font-size:1.15rem;">Recent Buyer Offers</h2>
          <a href="<?= BASE_URL ?>/chat/inbox.php" style="font-size:0.84rem;font-weight:600;color:var(--bb-green-text);">Open Inbox &rarr;</a>
        </div>
        <?php if (empty($recentOffers)): ?>
          <p style="color:var(--bb-muted);font-size:0.88rem;">No offers received yet.</p>
        <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:10px;">
            <?php foreach ($recentOffers as $of): ?>
              <div style="padding:12px;border:1px solid var(--bb-border);border-radius:12px;display:flex;justify-content:space-between;align-items:center;gap:10px;">
                <div>
                  <div style="font-weight:700;font-size:0.9rem;"><?= e($of['material_title']) ?></div>
                  <div style="font-size:0.8rem;color:var(--bb-muted);">
                    From <?= e($of['buyer_name']) ?> &bull; Qty <?= e($of['quantity']) ?> &bull; <strong><?= format_currency($of['total_price']) ?></strong>
                  </div>
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                  <span class="badge <?= status_badge_class($of['status']) ?>"><?= e(ucfirst($of['status'])) ?></span>
                  <a href="<?= BASE_URL ?>/chat/inbox.php?conv_id=<?= (int)$of['conversation_id'] ?>" class="btn btn-secondary btn-sm">Reply</a>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="bb-card bb-card-body">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
          <h2 style="margin:0;font-size:1.15rem;">My Recent Listings</h2>
          <a href="<?= BASE_URL ?>/seller/listings.php" style="font-size:0.84rem;font-weight:600;color:var(--bb-green-text);">Manage All &rarr;</a>
        </div>
        <?php if (empty($recentListings)): ?>
          <p style="color:var(--bb-muted);font-size:0.88rem;">You have not listed any materials yet.</p>
        <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:10px;">
            <?php foreach ($recentListings as $rl): ?>
              <div style="padding:10px;border:1px solid var(--bb-border);border-radius:12px;display:flex;align-items:center;gap:12px;">
                <img src="<?= asset_url($rl['primary_image']) ?>" style="width:54px;height:54px;border-radius:10px;object-fit:cover;">
                <div style="flex:1;min-width:0;">
                  <div style="font-weight:700;font-size:0.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($rl['title']) ?></div>
                  <div style="font-size:0.8rem;color:var(--bb-muted);"><?= format_currency($rl['expected_price']) ?> &bull; <?= e($rl['available_stock']) ?> <?= e($rl['unit']) ?></div>
                </div>
                <span class="badge <?= status_badge_class($rl['status']) ?>"><?= e($rl['status']) ?></span>
                <a href="<?= BASE_URL ?>/seller/edit_material.php?id=<?= (int)$rl['id'] ?>" class="btn btn-ghost btn-sm">Edit</a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Recent Sales & Live Payment Status -->
    <?php if (!empty($recentSales)): ?>
    <section class="bb-card bb-card-body">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:8px;">
        <div>
          <span class="eyebrow">Live Payment Tracking</span>
          <h2 style="margin:4px 0 0;font-size:1.2rem;">Recent Deals &amp; Payments</h2>
        </div>
        <a href="<?= BASE_URL ?>/buyer/transactions.php" class="btn btn-secondary btn-sm">All Sales &amp; Deals &rarr;</a>
      </div>
      <div class="bb-table-wrap">
        <table class="bb-table">
          <thead><tr><th>Order</th><th>Material &amp; Buyer</th><th>Amount</th><th>Payment Status</th><th>Action</th></tr></thead>
          <tbody>
            <?php foreach ($recentSales as $rs): ?>
              <?php $sPaySt = $rs['payment_status'] ?? 'unpaid'; ?>
              <tr>
                <td><strong><?= e($rs['transaction_code']) ?></strong><div style="font-size:0.74rem;color:var(--bb-muted);"><?= e(ucwords(str_replace('_', ' ', $rs['status']))) ?></div></td>
                <td>
                  <div style="font-weight:600;"><?= e($rs['material_title']) ?></div>
                  <div style="font-size:0.78rem;color:var(--bb-muted);">Buyer: <?= e($rs['buyer_name']) ?></div>
                </td>
                <td><strong><?= format_currency($rs['total_amount']) ?></strong></td>
                <td>
                  <span class="badge <?= status_badge_class($sPaySt) ?>"><?= e(ucwords(str_replace('_', ' ', $sPaySt))) ?></span>
                  <?php if (!empty($rs['payment_method'])): ?><div style="font-size:0.74rem;color:var(--bb-muted);"><?= e($rs['payment_method']) ?></div><?php endif; ?>
                </td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                    <?php if ($rs['status'] === 'confirmed' && $sPaySt !== 'paid'): ?>
                      <form method="post" action="<?= BASE_URL ?>/buyer/transactions.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="confirm_seller_payment">
                        <input type="hidden" name="tx_id" value="<?= (int)$rs['id'] ?>">
                        <label class="bb-confirm-switch" style="padding:5px 11px 5px 7px;font-size:0.78rem;">
                          <input type="checkbox" onchange="if(this.checked) this.form.submit();">
                          <span class="bb-switch-track"></span>
                          <span>Confirm Cash</span>
                        </label>
                      </form>
                    <?php endif; ?>
                    <a href="<?= BASE_URL ?>/pages/order_flow.php?tx_id=<?= (int)$rs['id'] ?>" class="btn btn-secondary btn-sm">Track Order</a>
                    <a href="<?= BASE_URL ?>/pages/receipt.php?tx_id=<?= (int)$rs['id'] ?>&amp;download=pdf" class="btn btn-secondary btn-sm">PDF &darr;</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <?php endif; ?>

    <!-- Buyer Feedback & Ratings -->
    <section class="bb-card bb-card-body">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:8px;">
        <h2 style="margin:0;font-size:1.2rem;">Buyer Feedback &amp; Ratings (<?= count($sellerReviews) ?>)</h2>
        <div style="display:flex;gap:8px;align-items:center;">
          <span class="badge badge-sand">Average: &#9733; <?= number_format($sellerRatingAvg, 1) ?> / 5</span>
          <a href="<?= BASE_URL ?>/pages/reviews.php?view=received" class="btn btn-secondary btn-sm">View All Reviews &rarr;</a>
        </div>
      </div>
      <?php if (empty($sellerReviews)): ?>
        <p style="color:var(--bb-muted);margin:0;">No buyer reviews received yet. Buyers can rate you after confirming/paying for an order.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:10px;">
          <?php foreach ($sellerReviews as $rv): ?>
            <div style="padding:12px 14px;border:1px solid var(--bb-border);border-radius:12px;background:var(--bb-bg);">
              <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                <div>
                  <strong><?= e($rv['reviewer_name']) ?></strong>
                  <?php if (!empty($rv['transaction_code'])): ?>
                    <span class="badge badge-neutral" style="margin-left:6px;"><?= e($rv['transaction_code']) ?></span>
                  <?php endif; ?>
                  <?php if (!empty($rv['material_title'])): ?>
                    <span style="font-size:0.8rem;color:var(--bb-muted);margin-left:4px;"><?= e($rv['material_title']) ?></span>
                  <?php endif; ?>
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                  <strong style="color:#B57A4E;">&#9733; <?= (int)$rv['rating'] ?>/5</strong>
                  <span style="font-size:0.76rem;color:var(--bb-muted);"><?= time_ago($rv['created_at']) ?></span>
                  <a href="<?= BASE_URL ?>/pages/reviews.php?id=<?= (int)$rv['id'] ?>" class="btn btn-secondary btn-sm" style="padding:3px 10px;font-size:0.75rem;">View Detail</a>
                </div>
              </div>
              <p style="margin:6px 0 0;font-size:0.88rem;color:var(--bb-ink);"><?= e($rv['comment'] ?: 'Rated seller.') ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </main>
</div>
<script>
const SELLER_PAY_SIG = <?= json_encode(user_payment_state_signature($uid)) ?>;
setInterval(async () => {
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/payment_status.php?scope=user`);
    if (res.signature && res.signature !== SELLER_PAY_SIG) {
      location.reload();
    }
  } catch (_) {}
}, 3500);
document.addEventListener('DOMContentLoaded', () => {
  const ctx = document.getElementById('sellerStockChart');
  if (!ctx || typeof Chart === 'undefined') return;
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: ['Available', 'Reserved', 'Sold'],
      datasets: [{
        label: 'Listings',
        data: [<?= $activeListings ?>, <?= $reservedListings ?>, <?= $soldListings ?>],
        backgroundColor: ['#15803D', '#B45309', '#1E3A8A'],
        borderRadius: 6
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
  });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

