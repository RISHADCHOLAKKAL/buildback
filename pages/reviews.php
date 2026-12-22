<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$isAdmin = ($user['role'] === 'admin');
$isDriver = ($user['role'] === 'driver');
$canSell = !empty($user['can_sell']) || $user['role'] === 'seller';
$canBuy = !empty($user['can_buy']) || $user['role'] === 'buyer';
$activePanel = $_SESSION['active_panel'] ?? ($user['role'] === 'seller' ? 'seller' : 'buyer');
$isSellerMode = !$isAdmin && !$isDriver && $canSell && ($activePanel === 'seller' || !$canBuy);
$pdo = db();

$sellerProfileId = (int)($_GET['seller_id'] ?? 0);
$viewTab = $_GET['view'] ?? '';

// Handle Buyer submitting a seller review directly from Reviews page
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_seller_review' && !$isAdmin) {
    require_csrf();
    $txId = (int)($_POST['tx_id'] ?? 0);
    $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $comment = trim($_POST['comment'] ?? '');
    $redirectSellerId = (int)($_POST['redirect_seller_id'] ?? 0);

    $txStmt = $pdo->prepare(
        "SELECT id, seller_id, transaction_code FROM transactions WHERE id = ? AND buyer_id = ? AND status IN ('confirmed', 'completed') LIMIT 1"
    );
    $txStmt->execute([$txId, $uid]);
    $txRow = $txStmt->fetch();

    if ($txRow) {
        $dup = $pdo->prepare("SELECT id FROM reviews WHERE reviewer_id = ? AND transaction_id = ? AND review_type = 'seller' LIMIT 1");
        $dup->execute([$uid, $txId]);
        if (!$dup->fetch()) {
            $pdo->prepare("INSERT INTO reviews (reviewer_id, target_user_id, review_type, transaction_id, rating, comment) VALUES (?, ?, 'seller', ?, ?, ?)")
                ->execute([$uid, (int)$txRow['seller_id'], $txId, $rating, $comment]);
            create_notification(
                (int)$txRow['seller_id'],
                'new_review',
                'New Buyer Review (' . $rating . '★)',
                $user['full_name'] . ' rated your order ' . $txRow['transaction_code'] . ' (' . $rating . '/5).',
                BASE_URL . '/pages/reviews.php'
            );
            set_flash('success', 'Thank you! Your review for the seller has been submitted.');
        } else {
            set_flash('info', 'You have already reviewed this order.');
        }
    } else {
        set_flash('error', 'Order not eligible for review.');
    }

    $redir = BASE_URL . '/pages/reviews.php';
    if ($redirectSellerId > 0) {
        $redir .= '?seller_id=' . $redirectSellerId;
    }
    redirect($redir);
}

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

// Determine effective scope
// Modes: 'admin' | 'driver' | 'seller_received' | 'seller_public' | 'buyer_written'
$mode = 'buyer_written';
if ($isAdmin) {
    $mode = 'admin';
} elseif ($sellerProfileId > 0) {
    $mode = 'seller_public';
} elseif ($isDriver) {
    $mode = 'driver';
} elseif ($isSellerMode && $viewTab !== 'written') {
    $mode = 'seller_received';
} elseif ($canSell && $viewTab === 'received') {
    $mode = 'seller_received';
}

$publicSeller = null;
if ($mode === 'seller_public') {
    $psStmt = $pdo->prepare('SELECT id, full_name, city, seller_verified FROM users WHERE id = ? LIMIT 1');
    $psStmt->execute([$sellerProfileId]);
    $publicSeller = $psStmt->fetch();
    if (!$publicSeller) {
        set_flash('error', 'Seller not found.');
        redirect(BASE_URL . '/marketplace/browse.php');
    }
}

// Single individual review detail view (?id=...)
$singleId = (int)($_GET['id'] ?? 0);
$singleReview = null;
if ($singleId > 0) {
    if ($isAdmin) {
        $sWhere = 'r.id = ?';
        $sParams = [$singleId];
    } elseif ($sellerProfileId > 0) {
        $sWhere = "r.id = ? AND r.target_user_id = ? AND r.review_type = 'seller'";
        $sParams = [$singleId, $sellerProfileId];
    } else {
        $sWhere = 'r.id = ? AND (r.target_user_id = ? OR r.reviewer_id = ?)';
        $sParams = [$singleId, $uid, $uid];
    }

    $sStmt = $pdo->prepare(
        "SELECT r.*,
                rev.full_name AS reviewer_name, rev.email AS reviewer_email, rev.phone AS reviewer_phone, rev.role AS reviewer_role,
                tgt.full_name AS target_name, tgt.role AS target_role,
                tb.id AS booking_id_val, tb.booking_code, tb.material_summary, tb.pickup_address, tb.delivery_address, tb.agreed_fare, tb.proposed_fare,
                tx.id AS tx_id_val, tx.transaction_code, tx.total_amount, m.title AS material_title
         FROM reviews r
         INNER JOIN users rev ON rev.id = r.reviewer_id
         INNER JOIN users tgt ON tgt.id = r.target_user_id
         LEFT JOIN transport_bookings tb ON tb.id = r.booking_id
         LEFT JOIN transactions tx ON tx.id = r.transaction_id
         LEFT JOIN materials m ON m.id = tx.material_id
         WHERE {$sWhere}
         LIMIT 1"
    );
    $sStmt->execute($sParams);
    $singleReview = $sStmt->fetch();
}

// Filters & query for list view
$typeFilter = $isAdmin ? ($_GET['type'] ?? 'all') : ($mode === 'driver' ? 'driver' : ($mode === 'buyer_written' ? ($_GET['type'] ?? 'all') : 'seller'));
$starFilter = (int)($_GET['rating'] ?? 0);
$targetFilter = $isAdmin ? (int)($_GET['target_id'] ?? 0) : 0;

$where = ['1=1'];
$params = [];

if ($mode === 'driver') {
    $where[] = "r.target_user_id = ? AND r.review_type = 'driver'";
    $params[] = $uid;
} elseif ($mode === 'seller_received') {
    $where[] = "r.target_user_id = ? AND r.review_type = 'seller'";
    $params[] = $uid;
} elseif ($mode === 'seller_public') {
    $where[] = "r.target_user_id = ? AND r.review_type = 'seller'";
    $params[] = $sellerProfileId;
} elseif ($mode === 'buyer_written') {
    $where[] = 'r.reviewer_id = ?';
    $params[] = $uid;
    if (in_array($typeFilter, ['driver', 'seller'], true)) {
        $where[] = 'r.review_type = ?';
        $params[] = $typeFilter;
    }
} else {
    if (in_array($typeFilter, ['driver', 'seller'], true)) {
        $where[] = 'r.review_type = ?';
        $params[] = $typeFilter;
    }
    if ($targetFilter > 0) {
        $where[] = 'r.target_user_id = ?';
        $params[] = $targetFilter;
    }
}

$bdWhereSql = implode(' AND ', $where);
$bdParams = $params;

if ($starFilter >= 1 && $starFilter <= 5) {
    $where[] = 'r.rating = ?';
    $params[] = $starFilter;
}

$listStmt = $pdo->prepare(
    "SELECT r.*,
            rev.full_name AS reviewer_name, rev.role AS reviewer_role,
            tgt.full_name AS target_name,
            tb.booking_code, tb.material_summary,
            tx.transaction_code, m.title AS material_title
     FROM reviews r
     INNER JOIN users rev ON rev.id = r.reviewer_id
     INNER JOIN users tgt ON tgt.id = r.target_user_id
     LEFT JOIN transport_bookings tb ON tb.id = r.booking_id
     LEFT JOIN transactions tx ON tx.id = r.transaction_id
     LEFT JOIN materials m ON m.id = tx.material_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY r.created_at DESC"
);
$listStmt->execute($params);
$reviews = $listStmt->fetchAll();

// Star breakdown for current scope (excluding starFilter so breakdown stays intact)
$bdStmt = $pdo->prepare("SELECT r.rating, COUNT(*) AS cnt FROM reviews r WHERE {$bdWhereSql} GROUP BY r.rating");
$bdStmt->execute($bdParams);
$bdRows = $bdStmt->fetchAll();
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

// Pending seller reviews for Buyer (either all pending or for the viewed sellerProfileId)
$pendingSellerOrders = [];
if ($mode === 'buyer_written' || ($mode === 'seller_public' && $sellerProfileId !== $uid)) {
    $pSql = "SELECT t.id, t.transaction_code, t.total_amount, t.status, t.seller_id,
                    s.full_name AS seller_name, m.title AS material_title
             FROM transactions t
             INNER JOIN users s ON s.id = t.seller_id
             INNER JOIN materials m ON m.id = t.material_id
             WHERE t.buyer_id = ?
               AND t.status IN ('confirmed', 'completed')
               " . ($mode === 'seller_public' ? 'AND t.seller_id = ?' : '') . "
               AND NOT EXISTS (
                 SELECT 1 FROM reviews r
                 WHERE r.transaction_id = t.id AND r.reviewer_id = ? AND r.review_type = 'seller'
               )
             ORDER BY t.created_at DESC LIMIT 10";
    $pStmt = $pdo->prepare($pSql);
    $pStmt->execute($mode === 'seller_public' ? [$uid, $sellerProfileId, $uid] : [$uid, $uid]);
    $pendingSellerOrders = $pStmt->fetchAll();
}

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

$headingEyebrow = match ($mode) {
    'admin' => 'Platform Moderation',
    'driver' => 'Customer Feedback',
    'seller_received' => 'Buyer Feedback on Your Listings',
    'seller_public' => 'Verified Seller Ratings',
    default => 'My Reviews & Ratings',
};
$headingTitle = match ($mode) {
    'admin' => 'Detailed Reviews & Feedback',
    'driver' => 'My Driver Reviews & Feedback',
    'seller_received' => 'My Seller Reviews & Feedback',
    'seller_public' => 'Reviews for ' . ($publicSeller['full_name'] ?? 'Seller'),
    default => 'Seller & Driver Reviews',
};

$pageTitle = $headingTitle . ' — BuildBack';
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
        <a href="<?= BASE_URL ?>/pages/reviews.php<?= $sellerProfileId > 0 ? '?seller_id=' . $sellerProfileId : '' ?>" class="btn btn-secondary btn-sm">&larr; Back to All Reviews</a>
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
              <div style="font-weight:700;margin-top:2px;"><?= e($singleReview['transaction_code']) ?><?= !empty($singleReview['material_title']) ? ' &mdash; ' . e($singleReview['material_title']) : '' ?> &bull; <?= format_currency($singleReview['total_amount']) ?></div>
            </div>
            <?php if ($isAdmin || (int)$singleReview['reviewer_id'] === $uid || (int)$singleReview['target_user_id'] === $uid): ?>
              <a href="<?= BASE_URL ?>/pages/order_flow.php?tx_id=<?= (int)$singleReview['tx_id_val'] ?>" class="btn btn-secondary btn-sm">View Order &rarr;</a>
            <?php endif; ?>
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
          <span class="eyebrow"><?= e($headingEyebrow) ?></span>
          <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 0;"><?= e($headingTitle) ?></h1>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <?php if (!$isAdmin && !$isDriver && $canSell && $canBuy && $mode !== 'seller_public'): ?>
            <a href="<?= BASE_URL ?>/pages/reviews.php?view=received" class="btn btn-sm <?= $mode === 'seller_received' ? 'btn-primary' : 'btn-secondary' ?>">Received (Seller)</a>
            <a href="<?= BASE_URL ?>/pages/reviews.php?view=written" class="btn btn-sm <?= $mode === 'buyer_written' ? 'btn-primary' : 'btn-secondary' ?>">Written (Buyer)</a>
          <?php endif; ?>
          <span class="badge badge-sand" style="font-size:0.86rem;padding:6px 12px;">&#9733; <?= number_format($avgRating, 2) ?> / 5 (<?= $totalRev ?> reviews)</span>
        </div>
      </div>

      <!-- Pending Seller Reviews (for Buyers) -->
      <?php if (!empty($pendingSellerOrders)): ?>
        <div class="bb-sand-box" style="padding:18px 20px;">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
            <div>
              <span class="eyebrow" style="color:#7C512B;">Rate Your Seller</span>
              <h2 style="margin:2px 0 0;font-size:1.15rem;color:var(--bb-ink);">Orders Ready for Seller Review (<?= count($pendingSellerOrders) ?>)</h2>
            </div>
          </div>
          <div style="display:flex;flex-direction:column;gap:12px;">
            <?php foreach ($pendingSellerOrders as $po): ?>
              <form method="post" style="padding:14px;background:var(--bb-surface);border:1px solid var(--bb-border);border-radius:12px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="submit_seller_review">
                <input type="hidden" name="tx_id" value="<?= (int)$po['id'] ?>">
                <input type="hidden" name="redirect_seller_id" value="<?= $mode === 'seller_public' ? $sellerProfileId : 0 ?>">
                <div style="min-width:200px;flex:1;">
                  <strong><?= e($po['transaction_code']) ?></strong> &mdash; <?= e($po['material_title']) ?>
                  <div style="font-size:0.78rem;color:var(--bb-muted);">Seller: <strong><?= e($po['seller_name']) ?></strong> &bull; <?= format_currency($po['total_amount']) ?></div>
                </div>
                <?= render_star_picker('pending_' . (int)$po['id'], 5) ?>
                <input type="text" name="comment" class="form-control" style="flex:1.2;min-width:200px;" placeholder="Share your experience with this seller...">
                <button type="submit" class="btn btn-primary btn-sm">Submit Review</button>
              </form>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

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
        <?php if ($sellerProfileId > 0): ?>
          <input type="hidden" name="seller_id" value="<?= $sellerProfileId ?>">
        <?php elseif ($viewTab !== ''): ?>
          <input type="hidden" name="view" value="<?= e($viewTab) ?>">
        <?php endif; ?>
        <?php if ($isAdmin || $mode === 'buyer_written'): ?>
          <div>
            <label class="form-label">Review Type</label>
            <select name="type" class="form-select" style="width:160px;">
              <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All Reviews</option>
              <option value="seller" <?= $typeFilter === 'seller' ? 'selected' : '' ?>>Seller Reviews</option>
              <option value="driver" <?= $typeFilter === 'driver' ? 'selected' : '' ?>>Driver Feedback</option>
            </select>
          </div>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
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
        <a href="reviews.php<?= $sellerProfileId > 0 ? '?seller_id=' . $sellerProfileId : ($viewTab !== '' ? '?view=' . e($viewTab) : '') ?>" class="btn btn-ghost btn-sm">Reset</a>
      </form>

      <!-- Individual Review Cards -->
      <?php if (empty($reviews)): ?>
        <div class="bb-card bb-card-body" style="text-align:center;padding:42px 20px;">
          <h3 style="margin-top:0;">No reviews found</h3>
          <p style="color:var(--bb-muted);margin:0;">
            <?= $mode === 'seller_received' ? 'Buyer reviews submitted on your confirmed or completed orders will appear here.' : 'Reviews submitted after completed deliveries or orders will appear here.' ?>
          </p>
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
                    <?php if ($isAdmin || $mode === 'buyer_written'): ?>
                      <span style="font-size:0.82rem;color:var(--bb-muted);">reviewed</span>
                      <strong><?= e($rv['target_name']) ?></strong>
                      <span class="badge <?= $rv['review_type'] === 'driver' ? 'badge-sky' : 'badge-sand' ?>"><?= e(ucfirst($rv['review_type'])) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($rv['booking_code'])): ?>
                      <span class="badge badge-neutral"><?= e($rv['booking_code']) ?></span>
                    <?php elseif (!empty($rv['transaction_code'])): ?>
                      <span class="badge badge-neutral"><?= e($rv['transaction_code']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($rv['material_title'])): ?>
                      <span style="font-size:0.8rem;color:var(--bb-muted);"><?= e($rv['material_title']) ?></span>
                    <?php endif; ?>
                  </div>
                  <div style="color:#B57A4E;margin:6px 0;font-size:0.95rem;"><?= render_stars((int)$rv['rating']) ?> <strong style="color:var(--bb-ink);"><?= (int)$rv['rating'] ?>/5</strong></div>
                  <p style="margin:0;font-size:0.92rem;color:var(--bb-ink);"><?= e($rv['comment'] ?: 'No written comment provided.') ?></p>
                  <div style="font-size:0.76rem;color:var(--bb-muted);margin-top:6px;"><?= e($rv['created_at']) ?></div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;">
                  <a href="<?= BASE_URL ?>/pages/reviews.php?id=<?= (int)$rv['id'] ?><?= $sellerProfileId > 0 ? '&amp;seller_id=' . $sellerProfileId : '' ?>" class="btn btn-secondary btn-sm">View Full Review &rarr;</a>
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
