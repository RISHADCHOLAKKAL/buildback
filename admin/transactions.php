<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

$transactions = $pdo->query(
    "SELECT t.*, m.title AS material_title, b.full_name AS buyer_name, s.full_name AS seller_name
     FROM transactions t
     INNER JOIN materials m ON m.id = t.material_id
     INNER JOIN users b ON b.id = t.buyer_id
     INNER JOIN users s ON s.id = t.seller_id
     ORDER BY t.created_at DESC"
)->fetchAll();

$reviews = $pdo->query(
    "SELECT r.*, rev.full_name AS reviewer_name, tgt.full_name AS target_name
     FROM reviews r
     INNER JOIN users rev ON rev.id = r.reviewer_id
     INNER JOIN users tgt ON tgt.id = r.target_user_id
     ORDER BY r.created_at DESC LIMIT 30"
)->fetchAll();

$pageTitle = 'Transactions & Reviews — BuildBack Admin';
$sidebarActive = 'admin_tx';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:22px;">
    <div>
      <span class="eyebrow">Commerce Oversight</span>
      <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 14px;">Material Transactions</h1>
      <div class="bb-table-wrap">
        <table class="bb-table">
          <thead><tr><th>Code</th><th>Material</th><th>Buyer</th><th>Seller</th><th>Amount</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($transactions as $t): ?>
              <tr>
                <td><strong><?= e($t['transaction_code']) ?></strong></td>
                <td><?= e($t['material_title']) ?></td>
                <td><?= e($t['buyer_name']) ?></td>
                <td><?= e($t['seller_name']) ?></td>
                <td><strong><?= format_currency($t['total_amount']) ?></strong></td>
                <td><span class="badge <?= status_badge_class($t['status']) ?>"><?= e(ucwords(str_replace('_', ' ', $t['status']))) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div>
      <h2 style="font-size:1.3rem;margin-bottom:12px;">Platform Reviews &amp; Ratings</h2>
      <div class="bb-table-wrap">
        <table class="bb-table">
          <thead><tr><th>Type</th><th>Reviewer</th><th>Target</th><th>Rating</th><th>Comment</th></tr></thead>
          <tbody>
            <?php foreach ($reviews as $rv): ?>
              <tr>
                <td><span class="badge badge-neutral"><?= e(ucfirst($rv['review_type'])) ?></span></td>
                <td><?= e($rv['reviewer_name']) ?></td>
                <td><?= e($rv['target_name']) ?></td>
                <td><strong>&#9733; <?= (int)$rv['rating'] ?>/5</strong></td>
                <td><?= e($rv['comment']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

