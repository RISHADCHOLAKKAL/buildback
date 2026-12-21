<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$user = require_role(['buyer', 'seller', 'admin']);
$uid = (int)$user['id'];
$pdo = db();

$favCount = (int)$pdo->query("SELECT COUNT(*) FROM favorites WHERE user_id = {$uid}")->fetchColumn();
$activeOffers = (int)$pdo->query("SELECT COUNT(*) FROM offers WHERE buyer_id = {$uid} AND status IN ('pending','countered','accepted')")->fetchColumn();
$txCount = (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE buyer_id = {$uid}")->fetchColumn();
$bookingCount = (int)$pdo->query("SELECT COUNT(*) FROM transport_bookings WHERE requester_id = {$uid}")->fetchColumn();

// Smart recommendations from actual user history
$recs = get_smart_recommendations($uid, 4);

// Newly listed materials so buyers immediately see fresh listings
$latestListings = fetch_materials_list(['sort' => 'newest'], $uid, 4, 0);

// Recently viewed materials
$recentStmt = $pdo->prepare(
    "SELECT m.*, c.name AS category_name, u.full_name AS seller_name, u.seller_verified,
            (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS primary_image,
            (SELECT COUNT(*) FROM favorites f WHERE f.material_id = m.id AND f.user_id = ?) AS is_favorited
     FROM user_activity ua
     INNER JOIN materials m ON m.id = ua.material_id
     INNER JOIN categories c ON c.id = m.category_id
     INNER JOIN users u ON u.id = m.seller_id
     WHERE ua.user_id = ? AND ua.activity_type = 'view' AND ua.material_id IS NOT NULL
     GROUP BY m.id
     ORDER BY MAX(ua.created_at) DESC
     LIMIT 4"
);
$recentStmt->execute([$uid, $uid]);
$recentlyViewed = $recentStmt->fetchAll();

// Recent orders & payment status snapshot
$myOrdersStmt = $pdo->prepare(
    "SELECT t.id, t.transaction_code, t.total_amount, t.status, t.payment_status, t.payment_method, m.title AS material_title,
            (SELECT tb.status FROM transport_bookings tb WHERE tb.transaction_id = t.id ORDER BY FIELD(tb.status,'Delivered','On the Way','Accepted','Requested','Cancelled'), tb.id DESC LIMIT 1) AS transport_status
     FROM transactions t
     INNER JOIN materials m ON m.id = t.material_id
     WHERE t.buyer_id = ?
     ORDER BY t.created_at DESC
     LIMIT 5"
);
$myOrdersStmt->execute([$uid]);
$myOrders = $myOrdersStmt->fetchAll();

// Dashboard recent activity
$actStmt = $pdo->prepare(
    "SELECT ua.*, m.title AS material_title
     FROM user_activity ua
     LEFT JOIN materials m ON m.id = ua.material_id
     WHERE ua.user_id = ?
     ORDER BY ua.created_at DESC LIMIT 8"
);
$actStmt->execute([$uid]);
$recentActivity = $actStmt->fetchAll();

$pageTitle = 'Buyer Dashboard — BuildBack';
$sidebarActive = 'buyer_dash';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:24px;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Buyer Hub</span>
        <h1 class="font-display" style="font-size:1.95rem;margin:6px 0 0;">Welcome, <?= e($user['full_name']) ?></h1>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary btn-sm">Browse Materials</a>
        <a href="<?= BASE_URL ?>/transport/book.php" class="btn btn-secondary btn-sm">Book Transport</a>
      </div>
    </div>

    <div class="bb-grid bb-grid-4">
      <div class="kpi-card"><div class="kpi-label">Saved Wishlist</div><div class="kpi-value"><?= $favCount ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Active Offers</div><div class="kpi-value" style="color:var(--bb-terracotta);"><?= $activeOffers ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Material Deals</div><div class="kpi-value" style="color:var(--bb-green-text);"><?= $txCount ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Transport Bookings</div><div class="kpi-value"><?= $bookingCount ?></div></div>
    </div>

    <!-- Newly Listed Materials -->
    <?php if (!empty($latestListings)): ?>
    <section>
      <div style="display:flex;justify-content:space-between;align-items:end;margin-bottom:14px;flex-wrap:wrap;gap:8px;">
        <div>
          <span class="eyebrow">Fresh Arrivals</span>
          <h2 style="margin:4px 0 0;font-size:1.3rem;">Newly Listed Materials</h2>
        </div>
        <a href="<?= BASE_URL ?>/marketplace/browse.php?sort=newest" class="btn btn-secondary btn-sm">View All New &rarr;</a>
      </div>
      <div class="bb-grid bb-grid-4">
        <?php foreach ($latestListings as $m): ?>
          <?php require __DIR__ . '/../includes/material_card.php'; ?>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <!-- Smart Recommendations -->
    <section>
      <div style="display:flex;justify-content:space-between;align-items:end;margin-bottom:14px;flex-wrap:wrap;gap:8px;">
        <div>
          <span class="eyebrow">Smart ML Recommendations</span>
          <h2 style="margin:4px 0 0;font-size:1.3rem;">Recommended For Your Projects</h2>
          <p style="margin:2px 0 0;font-size:0.84rem;color:var(--bb-muted);"><?= e($recs['reason']) ?></p>
        </div>
        <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-secondary btn-sm">Explore More</a>
      </div>
      <div class="bb-grid bb-grid-4">
        <?php foreach ($recs['items'] as $m): ?>
          <?php require __DIR__ . '/../includes/material_card.php'; ?>
        <?php endforeach; ?>
      </div>
    </section>

    <?php if (!empty($recentlyViewed)): ?>
    <section>
      <span class="eyebrow">History</span>
      <h2 style="margin:4px 0 14px;font-size:1.3rem;">Recently Viewed Materials</h2>
      <div class="bb-grid bb-grid-4">
        <?php foreach ($recentlyViewed as $m): ?>
          <?php require __DIR__ . '/../includes/material_card.php'; ?>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <!-- Active Orders & Payment Status Snapshot -->
    <?php if (!empty($myOrders)): ?>
    <section class="bb-card bb-card-body">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:8px;">
        <div>
          <span class="eyebrow">Orders &amp; Payments</span>
          <h2 style="margin:4px 0 0;font-size:1.25rem;">Recent Orders &amp; Delivery Status</h2>
        </div>
        <a href="<?= BASE_URL ?>/buyer/transactions.php" class="btn btn-secondary btn-sm">All Deals &rarr;</a>
      </div>
      <div class="bb-table-wrap">
        <table class="bb-table">
          <thead><tr><th>Order</th><th>Material</th><th>Amount</th><th>Payment</th><th>Transport</th><th>Action</th></tr></thead>
          <tbody>
            <?php foreach ($myOrders as $ord): ?>
              <tr>
                <td><strong><?= e($ord['transaction_code']) ?></strong></td>
                <td><?= e($ord['material_title']) ?></td>
                <td><strong><?= format_currency($ord['total_amount']) ?></strong></td>
                <td><span class="badge <?= status_badge_class($ord['payment_status'] ?? 'unpaid') ?>"><?= e(ucwords(str_replace('_', ' ', $ord['payment_status'] ?? 'unpaid'))) ?></span></td>
                <td><span class="badge <?= $ord['transport_status'] ? status_badge_class($ord['transport_status']) : 'badge-neutral' ?>"><?= e($ord['transport_status'] ?: 'Not Booked') ?></span></td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <a href="<?= BASE_URL ?>/pages/order_flow.php?tx_id=<?= (int)$ord['id'] ?>" class="btn btn-primary btn-sm">4-Step Flow</a>
                    <a href="<?= BASE_URL ?>/pages/receipt.php?tx_id=<?= (int)$ord['id'] ?>" target="_blank" class="btn btn-secondary btn-sm">Receipt</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <?php endif; ?>

    <!-- Recent Activity -->
    <section class="bb-card bb-card-body">
      <h3 style="margin-top:0;font-size:1.1rem;">Recent Dashboard Activity</h3>
      <?php if (empty($recentActivity)): ?>
        <p style="color:var(--bb-muted);font-size:0.88rem;margin:0;">Your searches, views, and alerts will appear here.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:8px;">
          <?php foreach ($recentActivity as $act): ?>
            <div style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--bb-border);font-size:0.86rem;">
              <span>
                <strong><?= e(ucwords(str_replace('_', ' ', $act['activity_type']))) ?></strong>:
                <?php if ($act['material_title']): ?>
                  <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$act['material_id'] ?>" style="text-decoration:underline;"><?= e($act['material_title']) ?></a>
                <?php elseif ($act['search_query']): ?>
                  Searched "<?= e($act['search_query']) ?>"
                <?php elseif ($act['location_query']): ?>
                  City filter: <?= e($act['location_query']) ?>
                <?php else: ?>
                  Marketplace interaction
                <?php endif; ?>
              </span>
              <span style="color:var(--bb-muted);"><?= time_ago($act['created_at']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

