<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$txId = (int)($_GET['tx_id'] ?? 0);

// If no tx_id provided, load the user's most recent transaction (or show selector)
if ($txId <= 0) {
    $latestStmt = $pdo->prepare('SELECT id FROM transactions WHERE buyer_id = ? OR seller_id = ? ORDER BY created_at DESC LIMIT 1');
    $latestStmt->execute([$uid, $uid]);
    $txId = (int)$latestStmt->fetchColumn();
}

// Fetch transaction with permissions check
$tx = null;
if ($txId > 0) {
    if ($user['role'] === 'admin') {
        $stmt = $pdo->prepare(
            "SELECT t.*, m.title AS material_title, m.unit, m.city, m.location_address,
                    (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS material_image,
                    b.full_name AS buyer_name, b.phone AS buyer_phone,
                    s.full_name AS seller_name, s.phone AS seller_phone
             FROM transactions t
             INNER JOIN materials m ON m.id = t.material_id
             INNER JOIN users b ON b.id = t.buyer_id
             INNER JOIN users s ON s.id = t.seller_id
             WHERE t.id = ? LIMIT 1"
        );
        $stmt->execute([$txId]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT t.*, m.title AS material_title, m.unit, m.city, m.location_address,
                    (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS material_image,
                    b.full_name AS buyer_name, b.phone AS buyer_phone,
                    s.full_name AS seller_name, s.phone AS seller_phone
             FROM transactions t
             INNER JOIN materials m ON m.id = t.material_id
             INNER JOIN users b ON b.id = t.buyer_id
             INNER JOIN users s ON s.id = t.seller_id
             WHERE t.id = ? AND (t.buyer_id = ? OR t.seller_id = ?) LIMIT 1"
        );
        $stmt->execute([$txId, $uid, $uid]);
    }
    $tx = $stmt->fetch();
}

// Handle POST actions for all 4 steps
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tx) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $isBuyer = ((int)$tx['buyer_id'] === $uid);
    $isSeller = ((int)$tx['seller_id'] === $uid);

    if ($action === 'confirm_order' && $tx['status'] === 'pending_confirmation' && ($isBuyer || $isSeller)) {
        $pdo->beginTransaction();
        try {
            $qty = max(0.01, (float)($_POST['agreed_quantity'] ?? $tx['agreed_quantity']));
            $unitPrice = max(0.01, (float)($_POST['agreed_unit_price'] ?? $tx['agreed_unit_price']));
            $total = round($qty * $unitPrice, 2);

            $buyerConf = $isBuyer ? 1 : (int)$tx['buyer_confirmed'];
            $sellerConf = $isSeller ? 1 : (int)$tx['seller_confirmed'];
            $newStatus = ($buyerConf && $sellerConf) ? 'confirmed' : 'pending_confirmation';

            $pdo->prepare(
                'UPDATE transactions SET agreed_quantity=?, agreed_unit_price=?, total_amount=?, buyer_confirmed=?, seller_confirmed=?, status=?, confirmed_at=IF(?=1 AND ?=1, NOW(), confirmed_at) WHERE id=?'
            )->execute([$qty, $unitPrice, $total, $buyerConf, $sellerConf, $newStatus, $buyerConf, $sellerConf, $txId]);

            if ($newStatus === 'confirmed') {
                $pdo->prepare(
                    "UPDATE materials
                     SET available_stock = GREATEST(0, available_stock - ?),
                         status = IF(available_stock - ? <= 0, 'Sold', 'Reserved')
                     WHERE id = ?"
                )->execute([$qty, $qty, (int)$tx['material_id']]);

                $otherId = $isBuyer ? (int)$tx['seller_id'] : (int)$tx['buyer_id'];
                create_notification($otherId, 'deal_confirmed', 'Order Confirmed — Proceed to Payment', 'Order ' . $tx['transaction_code'] . ' is confirmed by both parties.', BASE_URL . '/pages/order_flow.php?tx_id=' . $txId);
            }
            $pdo->commit();
            set_flash('success', $newStatus === 'confirmed' ? 'Step 1 Complete! Order confirmed by both parties. Proceed to Payment.' : 'Your confirmation is saved. Waiting for the other party.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', 'Failed to confirm order.');
        }
    } elseif ($action === 'mark_paid' && $isBuyer && $tx['status'] === 'confirmed') {
        $method = $_POST['payment_method'] ?? 'Cash';
        if (!in_array($method, ['Cash', 'UPI', 'Bank Transfer'], true)) $method = 'Cash';
        $ref = trim($_POST['payment_reference'] ?? '');
        $pdo->prepare("UPDATE transactions SET payment_method=?, payment_status='marked_paid', payment_reference=? WHERE id=?")
            ->execute([$method, $ref ?: null, $txId]);
        create_notification((int)$tx['seller_id'], 'payment_marked', 'Payment Sent by Buyer', 'Buyer marked ' . format_currency($tx['total_amount']) . ' paid via ' . $method . ' for ' . $tx['transaction_code'] . '.', BASE_URL . '/pages/order_flow.php?tx_id=' . $txId);
        set_flash('success', 'Payment recorded via ' . $method . '. Waiting for seller confirmation.');
    } elseif ($action === 'confirm_paid' && $isSeller && $tx['status'] === 'confirmed') {
        $pdo->prepare("UPDATE transactions SET payment_status='paid', paid_at=NOW() WHERE id=?")->execute([$txId]);
        create_notification((int)$tx['buyer_id'], 'payment_confirmed', 'Payment Confirmed by Seller!', 'Seller confirmed receiving ' . format_currency($tx['total_amount']) . ' for ' . $tx['transaction_code'] . '.', BASE_URL . '/pages/order_flow.php?tx_id=' . $txId);
        set_flash('success', 'Step 2 Complete! Payment confirmed. You can now arrange Transport or mark Completed.');
    } elseif ($action === 'complete_order' && $tx['status'] === 'confirmed' && ($isBuyer || $isSeller)) {
        if (($tx['payment_status'] ?? 'unpaid') !== 'paid') {
            set_flash('error', 'Payment must be confirmed as Paid before completing the order.');
        } else {
            $pdo->prepare("UPDATE transactions SET status='completed', completed_at=NOW() WHERE id=?")->execute([$txId]);
            $pdo->prepare("UPDATE materials SET status = IF(available_stock <= 0, 'Sold', 'Available') WHERE id = ?")->execute([(int)$tx['material_id']]);
            set_flash('success', 'Order marked as Completed!');
        }
    } elseif ($action === 'cancel_order' && in_array($tx['status'], ['pending_confirmation', 'confirmed'], true) && ($isBuyer || $isSeller)) {
        $pdo->prepare("UPDATE transactions SET status='cancelled' WHERE id=?")->execute([$txId]);
        $pdo->prepare("UPDATE materials SET status='Available' WHERE id=? AND status='Reserved'")->execute([(int)$tx['material_id']]);
        set_flash('info', 'Order cancelled.');
    } elseif ($action === 'submit_review' && $isBuyer && in_array($tx['status'], ['confirmed', 'completed'], true)) {
        $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $comment = trim($_POST['comment'] ?? '');
        $dup = $pdo->prepare("SELECT id FROM reviews WHERE reviewer_id=? AND transaction_id=? AND review_type='seller' LIMIT 1");
        $dup->execute([$uid, $txId]);
        if (!$dup->fetch()) {
            $pdo->prepare("INSERT INTO reviews (reviewer_id, target_user_id, review_type, transaction_id, rating, comment) VALUES (?, ?, 'seller', ?, ?, ?)")
                ->execute([$uid, (int)$tx['seller_id'], $txId, $rating, $comment]);
            set_flash('success', 'Review submitted! Thank you for your feedback.');
        }
    }

    redirect(BASE_URL . '/pages/order_flow.php?tx_id=' . $txId);
}

// Fetch user's transactions for quick switcher
$allTxStmt = $pdo->prepare("SELECT id, transaction_code, status, payment_status FROM transactions WHERE buyer_id = ? OR seller_id = ? ORDER BY created_at DESC LIMIT 20");
$allTxStmt->execute([$uid, $uid]);
$allTx = $allTxStmt->fetchAll();

// Fetch linked transport booking and seller review
$booking = null;
$review = null;
$availableDrivers = [];
if ($tx) {
    $bStmt = $pdo->prepare(
        "SELECT tb.*, du.full_name AS driver_name, d.vehicle_type, d.vehicle_registration
         FROM transport_bookings tb
         LEFT JOIN drivers d ON d.id = tb.driver_id
         LEFT JOIN users du ON du.id = d.user_id
         WHERE tb.transaction_id = ?
         ORDER BY FIELD(tb.status, 'Delivered', 'On the Way', 'Accepted', 'Requested', 'Cancelled'), tb.id DESC
         LIMIT 1"
    );
    $bStmt->execute([(int)$tx['id']]);
    $booking = $bStmt->fetch();

    if ($booking && !in_array($booking['status'], ['Delivered', 'Cancelled'], true) && (($booking['payment_status'] ?? 'unpaid') !== 'paid')) {
        $availableDrivers = $pdo->query(
            "SELECT d.id, d.vehicle_type, d.vehicle_capacity, d.availability_status, u.full_name, u.city
             FROM drivers d
             INNER JOIN users u ON u.id = d.user_id
             ORDER BY FIELD(d.availability_status, 'Available', 'Busy', 'Offline'), u.full_name ASC"
        )->fetchAll();
    }

    $rStmt = $pdo->prepare("SELECT * FROM reviews WHERE transaction_id = ? AND review_type = 'seller' LIMIT 1");
    $rStmt->execute([(int)$tx['id']]);
    $review = $rStmt->fetch();
}

$pageTitle = '4-Step Order & Payment Flow — BuildBack';
$sidebarActive = 'transactions';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:20px;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Order Management</span>
        <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 4px;">4-Step Order &amp; Payment Flow</h1>
        <p style="margin:0;color:var(--bb-muted);">Track Order, Payment, Transport, and Review in one clean step-by-step view.</p>
      </div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <?php if (count($allTx) > 1): ?>
          <select class="form-select" style="width:auto;" onchange="if(this.value) location.href='order_flow.php?tx_id='+this.value;">
            <?php foreach ($allTx as $item): ?>
              <option value="<?= (int)$item['id'] ?>" <?= ($tx && (int)$tx['id'] === (int)$item['id']) ? 'selected' : '' ?>>
                <?= e($item['transaction_code']) ?> (<?= e(ucfirst($item['payment_status'] ?? 'unpaid')) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
        <?php if ($tx): ?>
          <a href="<?= BASE_URL ?>/pages/receipt.php?tx_id=<?= (int)$tx['id'] ?>" target="_blank" class="btn btn-secondary btn-sm">Receipt / PDF &nearr;</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/buyer/transactions.php" class="btn btn-secondary btn-sm">&larr; All Deals</a>
      </div>
    </div>

    <?php if (!$tx): ?>
      <div class="bb-card bb-card-body" style="text-align:center;padding:48px 20px;">
        <h3 style="margin-top:0;">No active orders yet</h3>
        <p style="color:var(--bb-muted);">Accept a price offer in Messages &amp; Offers to start your 4-step Order → Payment → Transport → Review workflow.</p>
        <a href="<?= BASE_URL ?>/chat/inbox.php" class="btn btn-primary">Go to Messages &amp; Offers</a>
      </div>
    <?php else: ?>
      <?php
        $isBuyer = ((int)$tx['buyer_id'] === $uid);
        $isSeller = ((int)$tx['seller_id'] === $uid);
        $paySt = $tx['payment_status'] ?? 'unpaid';

        $step1Done = in_array($tx['status'], ['confirmed', 'completed'], true);
        $step2Done = ($paySt === 'paid');
        $step3Done = ($booking && $booking['status'] === 'Delivered') || ($tx['status'] === 'completed' && !$booking);
        $step4Done = (bool)$review || ($tx['status'] === 'completed');

        $step1Active = ($tx['status'] === 'pending_confirmation');
        $step2Active = ($step1Done && !$step2Done);
        $step3Active = ($step2Done && !$step3Done);
        $step4Active = ($step2Done && !$step4Done);
      ?>

      <!-- Visual 4-Step Progress Bar -->
      <div class="bb-surface-frame" style="padding:20px;">
        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:12px;" class="bb-stepper-grid">
          <?php
            $stepsMeta = [
              ['num' => 1, 'title' => 'Order',     'sub' => $step1Done ? 'Confirmed' : ($tx['status'] === 'cancelled' ? 'Cancelled' : 'Confirm qty & price'), 'done' => $step1Done, 'active' => $step1Active],
              ['num' => 2, 'title' => 'Payment',   'sub' => $step2Done ? 'Paid (' . ($tx['payment_method'] ?? 'Cash') . ')' : ($paySt === 'marked_paid' ? 'Awaiting confirm' : 'Pay seller'), 'done' => $step2Done, 'active' => $step2Active],
              ['num' => 3, 'title' => 'Transport', 'sub' => ($booking && $booking['status'] === 'Delivered') ? 'Delivered' : ($booking ? $booking['status'] : ($tx['status'] === 'completed' ? 'Completed' : 'Book driver')), 'done' => $step3Done, 'active' => $step3Active],
              ['num' => 4, 'title' => 'Review',    'sub' => $review ? ($review['rating'] . '/5 Rated') : ($tx['status'] === 'completed' ? 'Completed' : 'Rate & close'), 'done' => $step4Done, 'active' => $step4Active],
            ];
            foreach ($stepsMeta as $st):
              $bg = $st['done'] ? 'var(--bb-green-soft)' : ($st['active'] ? 'var(--bb-sand-light)' : 'var(--bb-bg)');
              $border = $st['done'] ? 'var(--bb-green)' : ($st['active'] ? 'var(--bb-terracotta)' : 'var(--bb-border)');
              $dotBg = $st['done'] ? 'var(--bb-green)' : ($st['active'] ? 'var(--bb-terracotta)' : '#D1D5DB');
          ?>
            <div style="background:<?= $bg ?>;border:1.5px solid <?= $border ?>;border-radius:14px;padding:12px 14px;display:flex;align-items:center;gap:10px;">
              <div style="width:30px;height:30px;border-radius:50%;background:<?= $dotBg ?>;color:#fff;font-weight:700;font-size:0.85rem;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <?= $st['done'] ? '&#10003;' : $st['num'] ?>
              </div>
              <div style="min-width:0;">
                <div style="font-weight:700;font-size:0.9rem;">Step <?= $st['num'] ?>: <?= $st['title'] ?></div>
                <div style="font-size:0.75rem;color:var(--bb-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($st['sub']) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Order Summary Header -->
      <div class="bb-card bb-card-body" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;">
        <div style="display:flex;gap:14px;align-items:center;">
          <img src="<?= asset_url($tx['material_image']) ?>" style="width:68px;height:68px;border-radius:12px;object-fit:cover;border:1px solid var(--bb-border);">
          <div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <strong><?= e($tx['transaction_code']) ?></strong>
              <span class="badge <?= status_badge_class($tx['status']) ?>"><?= e(ucwords(str_replace('_', ' ', $tx['status']))) ?></span>
              <span class="badge badge-neutral"><?= $isBuyer ? 'Buyer View' : ($isSeller ? 'Seller View' : 'Admin View') ?></span>
            </div>
            <h2 style="margin:4px 0;font-size:1.15rem;"><?= e($tx['material_title']) ?></h2>
            <div style="font-size:0.82rem;color:var(--bb-muted);">
              Buyer: <strong><?= e($tx['buyer_name']) ?></strong> &bull; Seller: <strong><?= e($tx['seller_name']) ?></strong>
            </div>
          </div>
        </div>
        <div style="text-align:right;">
          <div class="eyebrow">Total Order Amount</div>
          <div style="font-size:1.65rem;font-weight:700;color:var(--bb-green-text);"><?= format_currency($tx['total_amount']) ?></div>
          <div style="font-size:0.8rem;color:var(--bb-muted);"><?= e($tx['agreed_quantity']) ?> <?= e($tx['unit']) ?> &times; <?= format_currency($tx['agreed_unit_price']) ?></div>
        </div>
      </div>

      <!-- STEP 1: ORDER -->
      <section class="bb-card bb-card-body" style="border-left:4px solid <?= $step1Done ? 'var(--bb-green)' : 'var(--bb-terracotta)' ?>;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
          <h3 style="margin:0;font-size:1.1rem;">1. Order Confirmation</h3>
          <span class="badge <?= $step1Done ? 'badge-green' : 'badge-sand' ?>"><?= $step1Done ? 'Confirmed ✓' : ucwords(str_replace('_', ' ', $tx['status'])) ?></span>
        </div>
        <p style="margin:0 0 12px;font-size:0.86rem;color:var(--bb-muted);">
          Buyer: <strong><?= $tx['buyer_confirmed'] ? 'Confirmed ✓' : 'Pending' ?></strong> &bull;
          Seller: <strong><?= $tx['seller_confirmed'] ? 'Confirmed ✓' : 'Pending' ?></strong>
        </p>
        <?php if ($tx['status'] === 'pending_confirmation' && ($isBuyer || $isSeller)): ?>
          <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="confirm_order">
            <div>
              <label class="form-label">Final Quantity (<?= e($tx['unit']) ?>)</label>
              <input type="number" step="0.01" name="agreed_quantity" class="form-control" value="<?= e($tx['agreed_quantity']) ?>" style="width:140px;">
            </div>
            <div>
              <label class="form-label">Unit Price (₹)</label>
              <input type="number" step="0.01" name="agreed_unit_price" class="form-control" value="<?= e($tx['agreed_unit_price']) ?>" style="width:150px;">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Confirm Order Details</button>
          </form>
        <?php endif; ?>
        <?php if (in_array($tx['status'], ['pending_confirmation', 'confirmed'], true) && ($isBuyer || $isSeller)): ?>
          <form method="post" style="margin-top:10px;" onsubmit="return confirm('Cancel this order?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel_order">
            <button type="submit" class="btn btn-ghost btn-sm" style="color:#DC2626;padding-left:0;">Cancel Order</button>
          </form>
        <?php endif; ?>
      </section>

      <!-- STEP 2: PAYMENT -->
      <section class="bb-card bb-card-body" style="border-left:4px solid <?= $step2Done ? 'var(--bb-green)' : ($step2Active ? 'var(--bb-terracotta)' : 'var(--bb-border)') ?>;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
          <h3 style="margin:0;font-size:1.1rem;">2. Payment (Buyer &rarr; Seller)</h3>
          <span class="badge <?= status_badge_class($paySt) ?>"><?= e(ucwords(str_replace('_', ' ', $paySt))) ?></span>
        </div>

        <?php if (!$step1Done): ?>
          <p style="margin:0;font-size:0.86rem;color:var(--bb-muted);">Locked until Step 1 (Order) is confirmed by both Buyer and Seller.</p>
        <?php else: ?>
          <div style="font-size:0.86rem;color:var(--bb-muted);margin-bottom:12px;">
            Amount Due: <strong style="color:var(--bb-ink);"><?= format_currency($tx['total_amount']) ?></strong>
            <?php if (!empty($tx['payment_method'])): ?> &bull; Method: <strong><?= e($tx['payment_method']) ?></strong><?php endif; ?>
            <?php if (!empty($tx['payment_reference'])): ?> &bull; Ref: <strong><?= e($tx['payment_reference']) ?></strong><?php endif; ?>
            <?php if (!empty($tx['paid_at'])): ?> &bull; Confirmed: <?= e($tx['paid_at']) ?><?php endif; ?>
          </div>

          <?php if ($isBuyer && $paySt === 'unpaid' && $tx['status'] === 'confirmed'): ?>
            <form method="post" onsubmit="return handleOrderUpiSubmit(event, this, <?= json_encode($tx['seller_name']) ?>, <?= (float)$tx['total_amount'] ?>, <?= json_encode($tx['transaction_code']) ?>);" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="mark_paid">
              <div>
                <label class="form-label">Payment Method</label>
                <select name="payment_method" class="form-select" style="width:160px;">
                  <option value="Cash">Cash</option>
                  <option value="UPI">UPI</option>
                  <option value="Bank Transfer">Bank Transfer</option>
                </select>
              </div>
              <div style="flex:1;min-width:200px;">
                <label class="form-label">Reference / Note (Optional)</label>
                <input type="text" name="payment_reference" class="form-control" placeholder="Cash handed over / UPI transaction ID">
              </div>
              <button type="submit" class="btn btn-primary btn-sm">Pay Seller (Mark Paid)</button>
            </form>
          <?php elseif ($isBuyer && $paySt === 'marked_paid'): ?>
            <div class="bb-alert bb-alert-warning" style="margin:0;">Payment marked as sent. Waiting for <strong><?= e($tx['seller_name']) ?></strong> to confirm receipt.</div>
          <?php elseif ($isSeller && $paySt !== 'paid' && $tx['status'] === 'confirmed'): ?>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="confirm_paid">
              <button type="submit" class="btn btn-primary btn-sm">Confirm Payment Received (<?= format_currency($tx['total_amount']) ?>)</button>
            </form>
          <?php elseif ($step2Done): ?>
            <div class="bb-alert bb-alert-success" style="margin:0;">Payment verified and confirmed! &#10003;</div>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <!-- STEP 3: TRANSPORT -->
      <section class="bb-card bb-card-body" style="border-left:4px solid <?= $step3Done ? 'var(--bb-green)' : ($booking ? 'var(--bb-terracotta)' : 'var(--bb-border)') ?>;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
          <h3 style="margin:0;font-size:1.1rem;">3. Transport &amp; Driver Payment</h3>
          <span class="badge <?= $booking ? status_badge_class($booking['status']) : 'badge-neutral' ?>"><?= $booking ? e($booking['status']) : 'Not Booked' ?></span>
        </div>

        <?php if (!$booking): ?>
          <p style="margin:0 0 12px;font-size:0.86rem;color:var(--bb-muted);">
            <?= $step2Done ? 'Ready to schedule pickup and pay the driver for delivery.' : 'Confirm payment first, or arrange a driver now for pickup.' ?>
          </p>
          <?php if ($step1Done): ?>
            <a href="<?= BASE_URL ?>/transport/book.php?material_id=<?= (int)$tx['material_id'] ?>&transaction_id=<?= (int)$tx['id'] ?>" class="btn btn-secondary btn-sm">Book Transport Driver &rarr;</a>
          <?php endif; ?>
        <?php else: ?>
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <div style="font-size:0.86rem;color:var(--bb-muted);">
              Booking: <strong><?= e($booking['booking_code']) ?></strong> &bull;
              Driver: <strong><?= e($booking['driver_name'] ?: 'Open Request') ?></strong>
              <?= $booking['vehicle_type'] ? '(' . e($booking['vehicle_type']) . ')' : '' ?><br>
              Fare: <strong style="color:var(--bb-green-text);"><?= format_currency($booking['agreed_fare'] ?? $booking['proposed_fare']) ?></strong> &bull;
              Driver Payment: <span class="badge <?= status_badge_class($booking['payment_status'] ?? 'unpaid') ?>"><?= e(ucwords(str_replace('_', ' ', $booking['payment_status'] ?? 'unpaid'))) ?></span>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <?php if ($booking['status'] === 'Cancelled' && $step1Done): ?>
                <a href="<?= BASE_URL ?>/transport/book.php?material_id=<?= (int)$tx['material_id'] ?>&transaction_id=<?= (int)$tx['id'] ?>" class="btn btn-secondary btn-sm">Book New Driver</a>
              <?php endif; ?>
              <?php if ($isBuyer): ?>
                <a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$booking['id'] ?>" class="btn btn-primary btn-sm">Open Booking &amp; Pay Driver &rarr;</a>
              <?php endif; ?>
            </div>
          </div>
          <?php
            $drvPaySt = $booking['payment_status'] ?? 'unpaid';
            if ($isBuyer && !empty($booking['driver_id']) && $booking['status'] === 'Requested'):
          ?>
            <div style="margin-top:12px;padding:10px 14px;background:var(--bb-sand-light);border:1px solid var(--bb-border-warm);border-radius:10px;font-size:0.84rem;color:#7C512B;">
              Waiting for driver to accept this booking &mdash; payment unlocks after driver acceptance.
            </div>
          <?php elseif ($isBuyer && !empty($booking['driver_id']) && in_array($booking['status'], ['Accepted', 'On the Way'], true) && $drvPaySt === 'unpaid'): ?>
            <form onsubmit="payFlowDriver(event, <?= (int)$booking['id'] ?>)" style="margin-top:12px;padding:12px;background:var(--bb-bg);border:1px solid var(--bb-border);border-radius:12px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
              <strong style="font-size:0.84rem;">Pay Driver (<?= format_currency($booking['agreed_fare'] ?? $booking['proposed_fare']) ?>):</strong>
              <select id="flowDrvPayMethod" class="form-select" style="width:auto;padding:6px 10px;">
                <option value="Cash">Cash</option>
                <option value="UPI">UPI</option>
                <option value="Bank Transfer">Bank Transfer</option>
              </select>
              <input type="text" id="flowDrvPayRef" class="form-control" style="flex:1;min-width:160px;padding:6px 10px;" placeholder="Ref / Cash note (optional)">
              <button type="submit" class="btn btn-primary btn-sm">Pay Driver (Mark Paid)</button>
            </form>
          <?php endif; ?>
          <?php if (!empty($availableDrivers) && ($isBuyer || $isSeller || $user['role'] === 'admin')): ?>
            <form onsubmit="changeFlowDriver(event, <?= (int)$booking['id'] ?>)" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--bb-border);display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
              <strong style="font-size:0.84rem;">Change Driver:</strong>
              <select id="flowChangeDriverSelect" class="form-select" style="flex:1;min-width:220px;max-width:400px;padding:6px 10px;">
                <option value="">Open Request (Any Available Driver)</option>
                <?php foreach ($availableDrivers as $drv): ?>
                  <option value="<?= (int)$drv['id'] ?>" <?= (int)($booking['driver_id'] ?? 0) === (int)$drv['id'] ? 'selected' : '' ?>>
                    <?= e($drv['full_name']) ?> &mdash; <?= e($drv['vehicle_type']) ?> (<?= e($drv['vehicle_capacity']) ?>, <?= e($drv['city']) ?>) [<?= e($drv['availability_status']) ?>]
                  </option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-secondary btn-sm">Update Driver</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <!-- STEP 4: REVIEW & CLOSE -->
      <section class="bb-card bb-card-body" style="border-left:4px solid <?= $step4Done ? 'var(--bb-green)' : ($step4Active ? 'var(--bb-terracotta)' : 'var(--bb-border)') ?>;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
          <h3 style="margin:0;font-size:1.1rem;">4. Review &amp; Complete Order</h3>
          <span class="badge <?= $step4Done ? 'badge-green' : 'badge-neutral' ?>"><?= $review ? 'Reviewed ✓' : ($tx['status'] === 'completed' ? 'Completed ✓' : 'Pending') ?></span>
        </div>

        <?php if ($review): ?>
          <div class="bb-sand-box" style="padding:12px 14px;margin-bottom:12px;">
            <strong>&#9733; <?= (int)$review['rating'] ?>/5</strong> &mdash; <?= e($review['comment'] ?: 'Rated seller.') ?>
          </div>
        <?php elseif ($isBuyer && $step2Done): ?>
          <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:12px;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="submit_review">
            <select name="rating" class="form-select" style="width:auto;">
              <option value="5">5 ★ Excellent</option>
              <option value="4">4 ★ Good</option>
              <option value="3">3 ★ Average</option>
              <option value="2">2 ★ Poor</option>
              <option value="1">1 ★ Bad</option>
            </select>
            <input type="text" name="comment" class="form-control" style="flex:1;min-width:220px;" placeholder="Share your experience with this seller...">
            <button type="submit" class="btn btn-terracotta btn-sm">Submit Review</button>
          </form>
        <?php elseif (!$step2Done): ?>
          <p style="margin:0;font-size:0.86rem;color:var(--bb-muted);">Available once Step 2 (Payment) is confirmed.</p>
        <?php endif; ?>

        <?php if ($tx['status'] === 'confirmed' && ($isBuyer || $isSeller)): ?>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="complete_order">
            <button type="submit" class="btn btn-primary btn-sm" <?= !$step2Done ? 'disabled title="Complete payment first"' : '' ?>>Mark Order Completed</button>
          </form>
        <?php elseif ($tx['status'] === 'completed'): ?>
          <span class="badge badge-green">Order Completed &#10003;</span>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </main>
</div>

<style>
@media (max-width: 900px) {
  .bb-stepper-grid { grid-template-columns: repeat(2, 1fr) !important; }
}
@media (max-width: 520px) {
  .bb-stepper-grid { grid-template-columns: 1fr !important; }
}
</style>
<script>
async function payFlowDriver(e, bookingId) {
  e.preventDefault();
  const method = document.getElementById('flowDrvPayMethod').value;
  const refEl = document.getElementById('flowDrvPayRef');
  const sendNow = async (refVal) => {
    const fd = new FormData();
    fd.append('action', 'mark_delivery_paid');
    fd.append('booking_id', bookingId);
    fd.append('payment_method', method);
    fd.append('payment_reference', refVal);
    fd.append('csrf_token', window.BUILDBACK_CSRF);
    try {
      const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
      showToast(res.message, 'success');
      location.reload();
    } catch (err) { showToast(err.message, 'error'); }
  };
  if (method === 'UPI' && typeof openUpiModal === 'function') {
    openUpiModal({
      payee: <?= json_encode($booking['driver_name'] ?? 'BuildBack Driver') ?>,
      amount: <?= (float)(($booking['agreed_fare'] ?? $booking['proposed_fare'] ?? 0)) ?>,
      refCode: <?= json_encode($booking['booking_code'] ?? 'Transport') ?>,
      defaultUtr: refEl.value,
      onConfirm: (utr) => sendNow(utr)
    });
    return;
  }
  sendNow(refEl.value);
}

function handleOrderUpiSubmit(e, form, payee, amount, refCode) {
  const methodSel = form.querySelector('select[name="payment_method"]');
  const refInput = form.querySelector('input[name="payment_reference"]');
  if (methodSel && methodSel.value === 'UPI' && !form.dataset.upiConfirmed && typeof openUpiModal === 'function') {
    e.preventDefault();
    openUpiModal({
      payee, amount, refCode,
      defaultUtr: refInput ? refInput.value : '',
      onConfirm: (utr) => {
        if (refInput) refInput.value = utr;
        form.dataset.upiConfirmed = '1';
        form.submit();
      }
    });
    return false;
  }
  return true;
}

async function changeFlowDriver(e, bookingId) {
  e.preventDefault();
  const fd = new FormData();
  fd.append('action', 'change_driver');
  fd.append('booking_id', bookingId);
  fd.append('driver_id', document.getElementById('flowChangeDriverSelect').value);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    location.reload();
  } catch (err) { showToast(err.message, 'error'); }
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

