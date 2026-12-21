<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role(['driver', 'admin']);
$uid = (int)$user['id'];
$isAdmin = ($user['role'] === 'admin');
$pdo = db();

// Admin delete review handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_review' && $isAdmin) {
    require_csrf();
    $rid = (int)($_POST['review_id'] ?? 0);
    $rStmt = $pdo->prepare('SELECT id, target_user_id, review_type FROM reviews WHERE id = ? LIMIT 1');
    $rStmt->execute([$rid]);
    $rev = $rStmt->fetch();
    if ($rev) {
        $pdo->prepare('DELETE FROM reviews WHERE id = ?')->execute([$rid]);
        if ($rev['review_type'] === 'driver') {
            $avgStmt = $pdo->prepare("SELECT COALESCE(ROUND(AVG(rating), 2), 0.00) FROM reviews WHERE target_user_id = ? AND review_type = 'driver'");
            $avgStmt->execute([(int)$rev['target_user_id']]);
            $pdo->prepare('UPDATE drivers SET rating_avg = ? WHERE user_id = ?')->execute([(float)$avgStmt->fetchColumn(), (int)$rev['target_user_id']]);
        }
        set_flash('success', 'Review deleted and average rating updated.');
    }
    redirect(BASE_URL . '/pages/reviews.php');
}

// Single individual review detail view (?id=...)
$singleId = (int)($_GET['id'] ?? 0);
$singleReview = null;
if ($singleId > 0) {
    $sWhere = $isAdmin ? 'r.id = ?' : "r.id = ? AND r.target_user_id = ? AND r.review_type = 'driver'";
    $sParams = $isAdmin ? [$singleId] : [$singleId, $uid];
    $sStmt = $pdo->prepare(
        "SELECT r.*,
                rev.full_name AS reviewer_name, rev.email AS reviewer_email, rev.phone AS reviewer_phone, rev.role AS reviewer_role,
                tgt.full_name AS target_name, tgt.role AS target_role,
                tb.id AS booking_id_val, tb.booking_code, tb.material_summary, tb.pickup_address, tb.delivery_address, tb.agreed_fare, tb.proposed_fare,
                tx.id AS tx_id_val, tx.transaction_code, tx.total_amount
         FROM reviews r
         INNER JOIN users rev ON rev.id = r.reviewer_id
         INNER JOIN users tgt ON tgt.id = r.target_user_id
         LEFT JOIN transport_bookings tb ON tb.id = r.booking_id
         LEFT JOIN transactions tx ON tx.id = r.transaction_id
         WHERE {$sWhere}
         LIMIT 1"
    );
    $sStmt->execute($sParams);
    $singleReview = $sStmt->fetch();
}

// Filters for list view
$typeFilter = $isAdmin ? ($_GET['type'] ?? 'all') : 'driver';
$starFilter = (int)($_GET['rating'] ?? 0);
$targetFilter = $isAdmin ? (int)($_GET['target_id'] ?? 0) : $uid;

$where = ['1=1'];
$params = [];
if (in_array($typeFilter, ['driver', 'seller'], true)) {
    $where[] = 'r.review_type = ?';
    $params[] = $typeFilter;
}
if ($starFilter >= 1 && $starFilter <= 5) {
    $where[] = 'r.rating = ?';
    $params[] = $starFilter;
}
if ($targetFilter > 0) {
    $where[] = 'r.target_user_id = ?';
    $params[] = $targetFilter;
}

$listStmt = $pdo->prepare(
    "SELECT r.*,
            rev.full_name AS reviewer_name, rev.role AS reviewer_role,
            tgt.full_name AS target_name,
            tb.booking_code, tb.material_summary,
            tx.transaction_code
     FROM reviews r
     INNER JOIN users rev ON rev.id = r.reviewer_id
     INNER JOIN users tgt ON tgt.id = r.target_user_id
     LEFT JOIN transport_bookings tb ON tb.id = r.booking_id
     LEFT JOIN transactions tx ON tx.id = r.transaction_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY r.created_at DESC"
);
$listStmt->execute($params);
$reviews = $listStmt->fetchAll();

// Star breakdown for current scope
$breakdownWhere = $isAdmin ? (in_array($typeFilter, ['driver', 'seller'], true) ? "review_type = '{$typeFilter}'" : '1=1') : "target_user_id = {$uid} AND review_type = 'driver'";
if ($isAdmin && $targetFilter > 0) {
    $breakdownWhere .= " AND target_user_id = {$targetFilter}";
}
$bdRows = $pdo->query("SELECT rating, COUNT(*) AS cnt FROM reviews WHERE {$breakdownWhere} GROUP BY rating")->fetchAll();
$starCounts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
$totalRev = 0;
$sumStars = 0;
foreach ($bdRows as $br) {
    $st = (int)$br['rating'];
    $ct = (int)$br['cnt'];
    if (isset($starCounts[$st])) $starCounts[$st] = $ct;
    $totalRev += $ct;
    $sumStars += $st * $ct;
}
$avgRating = $totalRev > 0 ? round($sumStars / $totalRev, 2) : 0.0;

// Admin target user selector list
$targetUsers = [];
if ($isAdmin) {
    $targetUsers = $pdo->query(
        "SELECT DISTINCT u.id, u.full_name, u.role
         FROM reviews r
         INNER JOIN users u ON u.id = r.target_user_id
         ORDER BY u.full_name ASC"
    )->fetchAll();
}

function render_stars(int $n): string {
    $n = max(0, min(5, $n));
    return str_repeat('★', $n) . str_repeat('☆', 5 - $n);
}

$pageTitle = 'Reviews & Feedback — BuildBack';
$sidebarActive = 'reviews';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:20px;">
    <?php if ($singleReview): ?>
      <!-- Individual Review Detail View -->
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <div>
          <span class="eyebrow">Individual Review Detail</span>
          <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 0;">Review #<?= (int)$singleReview['id'] ?></h1>
        </div>
        <a href="<?= BASE_URL ?>/pages/reviews.php" class="btn btn-secondary btn-sm">&larr; Back to All Reviews</a>
      </div>

      <div class="bb-surface-frame bb-card-body" style="padding:28px;">
        <div style="display:flex;justify-content:space-between;align-items:start;flex-wrap:wrap;gap:14px;padding-bottom:18px;border-bottom:1px solid var(--bb-border);">
          <div>
            <span class="badge <?= $singleReview['review_type'] === 'driver' ? 'badge-sky' : 'badge-sand' ?>"><?= e(ucfirst($singleReview['review_type'])) ?> Review</span>
            <div style="font-size:1.6rem;color:#B57A4E;margin-top:8px;letter-spacing:2px;"><?= render_stars((int)$singleReview['rating']) ?> <strong style="font-size:1.15rem;color:var(--bb-ink);"><?= (int)$singleReview['rating'] ?>/5</strong></div>
          </div>
          <div style="text-align:right;font-size:0.84rem;color:var(--bb-muted);">
            Submitted on<br>
            <strong style="color:var(--bb-ink);"><?= e($singleReview['created_at']) ?></strong>
          </div>
        </div>

        <div class="bb-grid bb-grid-2" style="margin-top:18px;">
          <div style="padding:14px;background:var(--bb-bg);border-radius:12px;border:1px solid var(--bb-border);">
            <div class="eyebrow">Reviewed By</div>
            <div style="font-weight:700;font-size:1.05rem;margin-top:4px;"><?= e($singleReview['reviewer_name']) ?></div>
            <div style="font-size:0.82rem;color:var(--bb-muted);">Role: <?= e(ucfirst($singleReview['reviewer_role'])) ?></div>
            <?php if ($isAdmin): ?>
              <div style="font-size:0.8rem;color:var(--bb-muted);margin-top:4px;"><?= e($singleReview['reviewer_email']) ?><?= $singleReview['reviewer_phone'] ? ' &bull; ' . e($singleReview['reviewer_phone']) : '' ?></div>
            <?php endif; ?>
          </div>
          <div style="padding:14px;background:var(--bb-bg);border-radius:12px;border:1px solid var(--bb-border);">
            <div class="eyebrow">Review For (<?= e(ucfirst($singleReview['review_type'])) ?>)</div>
            <div style="font-weight:700;font-size:1.05rem;margin-top:4px;"><?= e($singleReview['target_name']) ?></div>
            <div style="font-size:0.82rem;color:var(--bb-muted);">Role: <?= e(ucfirst($singleReview['target_role'])) ?></div>
          </div>
        </div>

        <div style="margin-top:18px;padding:18px;background:var(--bb-sand-light);border:1px solid var(--bb-border-warm);border-radius:14px;">
          <div class="eyebrow" style="color:#7C512B;">Written Feedback</div>
          <p style="margin:8px 0 0;font-size:1rem;color:var(--bb-ink);white-space:pre-line;"><?= e($singleReview['comment'] ?: 'No written comment provided.') ?></p>
        </div>

        <?php if (!empty($singleReview['booking_code'])): ?>
          <div style="margin-top:18px;padding:14px;border:1px solid var(--bb-border);border-radius:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <div>
              <div class="eyebrow">Linked Delivery Booking</div>
              <div style="font-weight:700;margin-top:2px;"><?= e($singleReview['booking_code']) ?> &mdash; <?= e($singleReview['material_summary']) ?></div>
              <div style="font-size:0.82rem;color:var(--bb-muted);"><?= e($singleReview['pickup_address']) ?> &rarr; <?= e($singleReview['delivery_address']) ?> &bull; Fare: <?= format_currency($singleReview['agreed_fare'] ?? $singleReview['proposed_fare']) ?></div>
            </div>
            <a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$singleReview['booking_id_val'] ?>" class="btn btn-secondary btn-sm">Open Booking &rarr;</a>
          </div>
        <?php endif; ?>

        <?php if (!empty($singleReview['transaction_code'])): ?>
          <div style="margin-top:12px;padding:14px;border:1px solid var(--bb-border);border-radius:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <div>
              <div class="eyebrow">Linked Material Order</div>
              <div style="font-weight:700;margin-top:2px;"><?= e($singleReview['transaction_code']) ?> &bull; <?= format_currency($singleReview['total_amount']) ?></div>
            </div>
            <a href="<?= BASE_URL ?>/pages/order_flow.php?tx_id=<?= (int)$singleReview['tx_id_val'] ?>" class="btn btn-secondary btn-sm">Open 4-Step Order &rarr;</a>
          </div>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
          <form method="post" style="margin-top:20px;" onsubmit="return confirm('Delete this review permanently?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_review">
            <input type="hidden" name="review_id" value="<?= (int)$singleReview['id'] ?>">
            <button type="submit" class="btn btn-danger btn-sm">Delete Review</button>
          </form>
        <?php endif; ?>
      </div>

    <?php else: ?>
      <!-- Reviews List & Breakdown -->
      <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;">
        <div>
          <span class="eyebrow"><?= $isAdmin ? 'Platform Moderation' : 'Customer Feedback' ?></span>
          <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 0;"><?= $isAdmin ? 'Detailed Reviews &amp; Driver Feedback' : 'My Reviews &amp; Customer Feedback' ?></h1>
        </div>
        <span class="badge badge-sand" style="font-size:0.86rem;padding:6px 12px;">&#9733; <?= number_format($avgRating, 2) ?> / 5 (<?= $totalRev ?> reviews)</span>
      </div>

      <!-- Rating Summary Breakdown -->
      <div class="bb-card bb-card-body">
        <div style="display:grid;grid-template-columns:160px 1fr;gap:24px;align-items:center;" class="rev-summary-grid">
          <div style="text-align:center;">
            <div style="font-size:2.4rem;font-weight:700;color:var(--bb-ink);line-height:1;"><?= number_format($avgRating, 1) ?></div>
            <div style="color:#B57A4E;font-size:1.1rem;margin:4px 0;"><?= render_stars((int)round($avgRating)) ?></div>
            <div style="font-size:0.8rem;color:var(--bb-muted);"><?= $totalRev ?> total review(s)</div>
          </div>
          <div style="display:flex;flex-direction:column;gap:6px;">
            <?php foreach ([5, 4, 3, 2, 1] as $star):
              $cnt = $starCounts[$star];
              $pct = $totalRev > 0 ? round(($cnt / $totalRev) * 100) : 0;
            ?>
              <div style="display:flex;align-items:center;gap:10px;font-size:0.82rem;">
                <span style="width:36px;font-weight:600;"><?= $star ?> &#9733;</span>
                <div style="flex:1;height:10px;background:#EEF0EE;border-radius:999px;overflow:hidden;">
                  <div style="height:100%;width:<?= $pct ?>%;background:var(--bb-green);border-radius:999px;"></div>
                </div>
                <span style="width:52px;text-align:right;color:var(--bb-muted);"><?= $cnt ?> (<?= $pct ?>%)</span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- Filters -->
      <form method="get" class="bb-card bb-card-body" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end;">
        <?php if ($isAdmin): ?>
          <div>
            <label class="form-label">Review Type</label>
            <select name="type" class="form-select" style="width:160px;">
              <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All Reviews</option>
              <option value="driver" <?= $typeFilter === 'driver' ? 'selected' : '' ?>>Driver Feedback</option>
              <option value="seller" <?= $typeFilter === 'seller' ? 'selected' : '' ?>>Seller Reviews</option>
            </select>
          </div>
          <div>
            <label class="form-label">Person (Driver / Seller)</label>
            <select name="target_id" class="form-select" style="min-width:200px;">
              <option value="0">All People</option>
              <?php foreach ($targetUsers as $tu): ?>
                <option value="<?= (int)$tu['id'] ?>" <?= $targetFilter === (int)$tu['id'] ? 'selected' : '' ?>>
                  <?= e($tu['full_name']) ?> (<?= e(ucfirst($tu['role'])) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div>
          <label class="form-label">Star Rating</label>
          <select name="rating" class="form-select" style="width:140px;">
            <option value="0">All Ratings</option>
            <?php foreach ([5, 4, 3, 2, 1] as $s): ?>
              <option value="<?= $s ?>" <?= $starFilter === $s ? 'selected' : '' ?>><?= $s ?> Star<?= $s > 1 ? 's' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Apply Filter</button>
        <a href="reviews.php" class="btn btn-ghost btn-sm">Reset</a>
      </form>

      <!-- Individual Review Cards -->
      <?php if (empty($reviews)): ?>
        <div class="bb-card bb-card-body" style="text-align:center;padding:42px 20px;">
          <h3 style="margin-top:0;">No reviews found</h3>
          <p style="color:var(--bb-muted);margin:0;">Reviews submitted after completed deliveries or orders will appear here with full details.</p>
        </div>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:12px;">
          <?php foreach ($reviews as $rv): ?>
            <div class="bb-card bb-card-body">
              <div style="display:flex;justify-content:space-between;align-items:start;flex-wrap:wrap;gap:12px;">
                <div style="flex:1;min-width:240px;">
                  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <strong style="font-size:1rem;"><?= e($rv['reviewer_name']) ?></strong>
                    <span class="badge badge-neutral"><?= e(ucfirst($rv['reviewer_role'])) ?></span>
                    <?php if ($isAdmin): ?>
                      <span style="font-size:0.82rem;color:var(--bb-muted);">reviewed</span>
                      <strong><?= e($rv['target_name']) ?></strong>
                      <span class="badge <?= $rv['review_type'] === 'driver' ? 'badge-sky' : 'badge-sand' ?>"><?= e(ucfirst($rv['review_type'])) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($rv['booking_code'])): ?>
                      <span class="badge badge-neutral"><?= e($rv['booking_code']) ?></span>
                    <?php elseif (!empty($rv['transaction_code'])): ?>
                      <span class="badge badge-neutral"><?= e($rv['transaction_code']) ?></span>
                    <?php endif; ?>
                  </div>
                  <div style="color:#B57A4E;margin:6px 0;font-size:0.95rem;"><?= render_stars((int)$rv['rating']) ?> <strong style="color:var(--bb-ink);"><?= (int)$rv['rating'] ?>/5</strong></div>
                  <p style="margin:0;font-size:0.92rem;color:var(--bb-ink);"><?= e($rv['comment'] ?: 'No written comment provided.') ?></p>
                  <div style="font-size:0.76rem;color:var(--bb-muted);margin-top:6px;"><?= e($rv['created_at']) ?></div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;">
                  <a href="<?= BASE_URL ?>/pages/reviews.php?id=<?= (int)$rv['id'] ?>" class="btn btn-secondary btn-sm">View Full Review &rarr;</a>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </main>
</div>

<style>
@media (max-width: 700px) { .rev-summary-grid { grid-template-columns: 1fr !important; } }
</style>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

