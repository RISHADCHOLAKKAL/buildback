<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

// Admin Review Moderation (Delete abusive/invalid reviews & recalculate driver rating)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_review') {
    require_csrf();
    $reviewId = (int)($_POST['review_id'] ?? 0);
    $rStmt = $pdo->prepare('SELECT id, target_user_id, review_type FROM reviews WHERE id = ? LIMIT 1');
    $rStmt->execute([$reviewId]);
    $rev = $rStmt->fetch();
    if ($rev) {
        $pdo->prepare('DELETE FROM reviews WHERE id = ?')->execute([$reviewId]);
        if ($rev['review_type'] === 'driver') {
            $avgStmt = $pdo->prepare("SELECT COALESCE(ROUND(AVG(rating), 2), 0.00) FROM reviews WHERE target_user_id = ? AND review_type = 'driver'");
            $avgStmt->execute([(int)$rev['target_user_id']]);
            $newAvg = (float)$avgStmt->fetchColumn();
            $pdo->prepare('UPDATE drivers SET rating_avg = ? WHERE user_id = ?')->execute([$newAvg, (int)$rev['target_user_id']]);
        }
        set_flash('success', 'Review removed and ratings updated.');
    }
    redirect(BASE_URL . '/admin/transactions.php');
}

$transactions = $pdo->query(
    "SELECT t.*, m.title AS material_title, c.name AS category_name, b.full_name AS buyer_name, s.full_name AS seller_name
     FROM transactions t
     INNER JOIN materials m ON m.id = t.material_id
     LEFT JOIN categories c ON c.id = m.category_id
     INNER JOIN users b ON b.id = t.buyer_id
     INNER JOIN users s ON s.id = t.seller_id
     ORDER BY t.created_at DESC"
)->fetchAll();

// CSV Export for Sales Transactions
if (($_GET['export'] ?? '') === 'sales_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="buildback_sales_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Transaction Code', 'Material', 'Category', 'Buyer', 'Seller', 'Quantity', 'Unit Price', 'Total Amount', 'Payment Method', 'Payment Status', 'Paid At', 'Status', 'Created At']);
    foreach ($transactions as $t) {
        fputcsv($out, [
            $t['transaction_code'],
            $t['material_title'],
            $t['category_name'] ?? '',
            $t['buyer_name'],
            $t['seller_name'],
            $t['agreed_quantity'],
            $t['agreed_unit_price'],
            $t['total_amount'],
            $t['payment_method'] ?? 'Cash',
            $t['payment_status'] ?? 'unpaid',
            $t['paid_at'] ?? '',
            $t['status'],
            $t['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

$totalConfirmedRevenue = 0.0;
$confirmedCount = 0;
foreach ($transactions as $t) {
    if (in_array($t['status'], ['confirmed', 'completed'], true)) {
        $totalConfirmedRevenue += (float)$t['total_amount'];
        $confirmedCount++;
    }
}

$reviewFilter = $_GET['review_type'] ?? 'all';
$revWhere = '';
$revParams = [];
if (in_array($reviewFilter, ['driver', 'seller'], true)) {
    $revWhere = ' WHERE r.review_type = ?';
    $revParams[] = $reviewFilter;
}
$revStmt = $pdo->prepare(
    "SELECT r.*, rev.full_name AS reviewer_name, tgt.full_name AS target_name, tb.booking_code
     FROM reviews r
     INNER JOIN users rev ON rev.id = r.reviewer_id
     INNER JOIN users tgt ON tgt.id = r.target_user_id
     LEFT JOIN transport_bookings tb ON tb.id = r.booking_id
     {$revWhere}
     ORDER BY r.created_at DESC LIMIT 50"
);
$revStmt->execute($revParams);
$reviews = $revStmt->fetchAll();

$pageTitle = 'Transactions & Reviews — BuildBack Admin';
$sidebarActive = 'admin_tx';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:22px;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Commerce Oversight</span>
        <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 0;">Material Transactions &amp; Review Moderation</h1>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
        <span class="badge badge-green" style="font-size:0.82rem;padding:6px 12px;">
          Confirmed Sales: <?= format_currency($totalConfirmedRevenue) ?> (<?= $confirmedCount ?> deals)
        </span>
        <a href="<?= BASE_URL ?>/admin/transactions.php?export=sales_csv" class="btn btn-primary btn-sm">Export Sales CSV &darr;</a>
      </div>
    </div>

    <div class="bb-table-wrap">
      <table class="bb-table">
        <thead><tr><th>Code</th><th>Material</th><th>Buyer</th><th>Seller</th><th>Qty</th><th>Amount</th><th>Payment</th><th>Status</th><th>Receipt</th></tr></thead>
        <tbody>
          <?php if (empty($transactions)): ?>
            <tr><td colspan="9" style="text-align:center;color:var(--bb-muted);">No transactions recorded yet.</td></tr>
          <?php else: ?>
            <?php foreach ($transactions as $t): ?>
              <tr>
                <td><strong><?= e($t['transaction_code']) ?></strong></td>
                <td><?= e($t['material_title']) ?><div style="font-size:0.75rem;color:var(--bb-muted);"><?= e($t['category_name'] ?? '') ?></div></td>
                <td><?= e($t['buyer_name']) ?></td>
                <td><?= e($t['seller_name']) ?></td>
                <td><?= e(number_format((float)$t['agreed_quantity'], 0)) ?></td>
                <td><strong><?= format_currency($t['total_amount']) ?></strong></td>
                <td>
                  <?php $paySt = $t['payment_status'] ?? 'unpaid'; ?>
                  <span class="badge <?= status_badge_class($paySt) ?>"><?= e(ucwords(str_replace('_', ' ', $paySt))) ?></span>
                  <div style="font-size:0.74rem;color:var(--bb-muted);"><?= e($t['payment_method'] ?? 'Cash') ?></div>
                </td>
                <td><span class="badge <?= status_badge_class($t['status']) ?>"><?= e(ucwords(str_replace('_', ' ', $t['status']))) ?></span></td>
                <td><a href="<?= BASE_URL ?>/pages/receipt.php?tx_id=<?= (int)$t['id'] ?>&amp;download=pdf" class="btn btn-secondary btn-sm">PDF &darr;</a></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div id="reviews">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px;">
        <h2 style="font-size:1.3rem;margin:0;">Platform Reviews &amp; Driver Feedback (<?= count($reviews) ?>)</h2>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <a href="transactions.php#reviews" class="btn btn-sm <?= $reviewFilter === 'all' ? 'btn-primary' : 'btn-secondary' ?>">All Reviews</a>
          <a href="transactions.php?review_type=driver#reviews" class="btn btn-sm <?= $reviewFilter === 'driver' ? 'btn-primary' : 'btn-secondary' ?>">Driver Feedback</a>
          <a href="transactions.php?review_type=seller#reviews" class="btn btn-sm <?= $reviewFilter === 'seller' ? 'btn-primary' : 'btn-secondary' ?>">Seller Reviews</a>
        </div>
      </div>
      <div class="bb-table-wrap">
        <table class="bb-table">
          <thead><tr><th>Type</th><th>Reviewer</th><th>Target</th><th>Rating</th><th>Comment</th><th>Date</th><th>Action</th></tr></thead>
          <tbody>
            <?php if (empty($reviews)): ?>
              <tr><td colspan="7" style="text-align:center;color:var(--bb-muted);">No reviews submitted yet.</td></tr>
            <?php else: ?>
              <?php foreach ($reviews as $rv): ?>
                <tr>
                  <td><span class="badge badge-neutral"><?= e(ucfirst($rv['review_type'])) ?></span></td>
                  <td><?= e($rv['reviewer_name']) ?></td>
                  <td><?= e($rv['target_name']) ?></td>
                  <td><strong>&#9733; <?= (int)$rv['rating'] ?>/5</strong></td>
                  <td><?= e($rv['comment']) ?></td>
                  <td style="font-size:0.78rem;color:var(--bb-muted);"><?= e(date('Y-m-d', strtotime($rv['created_at']))) ?></td>
                  <td>
                    <div style="display:flex;gap:6px;align-items:center;">
                      <a href="<?= BASE_URL ?>/pages/reviews.php?id=<?= (int)$rv['id'] ?>" class="btn btn-secondary btn-sm">View</a>
                      <form method="post" onsubmit="return confirm('Delete this review permanently?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_review">
                        <input type="hidden" name="review_id" value="<?= (int)$rv['id'] ?>">
                        <button type="submit" class="btn btn-ghost btn-sm" style="color:#DC2626;">Remove</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
