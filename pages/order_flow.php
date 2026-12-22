<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$txId = (int)($_GET['tx_id'] ?? 0);

// If no tx_id provided, load the user's most recent transaction
if ($txId <= 0) {
    $latestStmt = $pdo->prepare('SELECT id FROM transactions WHERE buyer_id = ? OR seller_id = ? ORDER BY created_at DESC, id DESC LIMIT 1');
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

// Handle POST actions across order stages
$postNextStage = null;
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
                create_notification($otherId, 'deal_confirmed', 'Order Confirmed — Ready for Payment', 'Order ' . $tx['transaction_code'] . ' is confirmed by both parties.', BASE_URL . '/pages/order_flow.php?tx_id=' . $txId);
                $postNextStage = 2;
            } else {
                $postNextStage = 1;
            }
            $pdo->commit();
            set_flash('success', $newStatus === 'confirmed' ? 'Order confirmed by both parties! You can now complete payment.' : 'Your confirmation is saved. Waiting for the other party.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', 'Failed to confirm order.');
        }
    } elseif ($action === 'mark_paid' && $isBuyer && $tx['status'] === 'confirmed') {
        $method = $_POST['payment_method'] ?? 'Cash';
        if (!in_array($method, ['Cash', 'UPI', 'Bank Transfer'], true)) $method = 'Cash';
        $ref = trim($_POST['payment_reference'] ?? '');
        if ($method === 'Cash') {
            $pdo->prepare("UPDATE transactions SET payment_method=?, payment_status='marked_paid', payment_reference=? WHERE id=?")
                ->execute([$method, $ref ?: null, $txId]);
            create_notification((int)$tx['seller_id'], 'payment_marked', 'Cash Payment Marked by Buyer', 'Buyer marked ' . format_currency($tx['total_amount']) . ' paid in Cash for ' . $tx['transaction_code'] . '. Confirm receipt with the switch.', BASE_URL . '/pages/order_flow.php?tx_id=' . $txId);
            set_flash('success', 'Cash payment recorded. Waiting for seller to confirm receipt.');
            $postNextStage = 2;
        } else {
            $pdo->prepare("UPDATE transactions SET payment_method=?, payment_status='paid', payment_reference=?, paid_at=NOW() WHERE id=?")
                ->execute([$method, $ref ?: null, $txId]);
            create_notification((int)$tx['seller_id'], 'payment_confirmed', 'Payment Received (' . $method . ')', 'Buyer paid ' . format_currency($tx['total_amount']) . ' via ' . $method . ' for ' . $tx['transaction_code'] . '. Automatically marked Paid.', BASE_URL . '/pages/order_flow.php?tx_id=' . $txId);
            set_flash('success', 'Paid via ' . $method . ' and automatically verified on both sides.');
            $postNextStage = 3;
        }
    } elseif ($action === 'confirm_paid' && $isSeller && $tx['status'] === 'confirmed') {
        $pdo->prepare("UPDATE transactions SET payment_status='paid', paid_at=NOW() WHERE id=?")->execute([$txId]);
        create_notification((int)$tx['buyer_id'], 'payment_confirmed', 'Payment Confirmed by Seller!', 'Seller confirmed receiving ' . format_currency($tx['total_amount']) . ' for ' . $tx['transaction_code'] . '.', BASE_URL . '/pages/order_flow.php?tx_id=' . $txId);
        set_flash('success', 'Payment confirmed! Continue to arrange transport or finish your order.');
        $postNextStage = 3;
    } elseif ($action === 'complete_order' && $tx['status'] === 'confirmed' && ($isBuyer || $isSeller)) {
        if (($tx['payment_status'] ?? 'unpaid') !== 'paid') {
            set_flash('error', 'Payment must be confirmed as Paid before completing the order.');
            $postNextStage = 2;
        } else {
            $pdo->prepare("UPDATE transactions SET status='completed', completed_at=NOW() WHERE id=?")->execute([$txId]);
            $pdo->prepare("UPDATE materials SET status = IF(available_stock <= 0, 'Sold', 'Available') WHERE id = ?")->execute([(int)$tx['material_id']]);
            set_flash('success', 'Order marked as Completed!');
            $postNextStage = 4;
        }
    } elseif ($action === 'cancel_order' && in_array($tx['status'], ['pending_confirmation', 'confirmed'], true) && ($isBuyer || $isSeller)) {
        $pdo->prepare("UPDATE transactions SET status='cancelled' WHERE id=?")->execute([$txId]);
        $pdo->prepare("UPDATE materials SET status='Available' WHERE id=? AND status='Reserved'")->execute([(int)$tx['material_id']]);
        set_flash('info', 'Order cancelled.');
        $postNextStage = 1;
    } elseif ($action === 'submit_review' && $isBuyer && in_array($tx['status'], ['confirmed', 'completed'], true)) {
        $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $comment = trim($_POST['comment'] ?? '');
        $dup = $pdo->prepare("SELECT id FROM reviews WHERE reviewer_id=? AND transaction_id=? AND review_type='seller' LIMIT 1");
        $dup->execute([$uid, $txId]);
        if (!$dup->fetch()) {
            $pdo->prepare("INSERT INTO reviews (reviewer_id, target_user_id, review_type, transaction_id, rating, comment) VALUES (?, ?, 'seller', ?, ?, ?)")
                ->execute([$uid, (int)$tx['seller_id'], $txId, $rating, $comment]);
            create_notification(
                (int)$tx['seller_id'],
                'new_review',
                'New Buyer Review (' . $rating . '★)',
                $user['full_name'] . ' rated order ' . $tx['transaction_code'] . ' (' . $rating . '/5).',
                BASE_URL . '/pages/reviews.php?view=received'
            );
            set_flash('success', 'Review submitted! Thank you for your feedback.');
        }
        $postNextStage = 4;
    }

    $redirUrl = BASE_URL . '/pages/order_flow.php?tx_id=' . $txId . ($postNextStage ? '&stage=' . $postNextStage : '');
    redirect($redirUrl);
}

// Fetch user's transactions for quick switcher
$allTxStmt = $pdo->prepare("SELECT id, transaction_code, status, payment_status FROM transactions WHERE buyer_id = ? OR seller_id = ? ORDER BY created_at DESC, id DESC LIMIT 20");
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

$pageTitle = 'Order & Delivery Tracker — BuildBack';
$sidebarActive = 'order_flow';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:18px;min-width:0;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Order Management</span>
        <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 4px;">Order &amp; Delivery Tracker</h1>
        <p style="margin:0;color:var(--bb-muted);">Confirm order details, complete payment, coordinate transport, and rate your experience.</p>
      </div>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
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
          <a href="<?= BASE_URL ?>/pages/receipt.php?tx_id=<?= (int)$tx['id'] ?>&amp;download=pdf" class="btn btn-primary btn-sm">Download PDF &darr;</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/buyer/transactions.php" class="btn btn-secondary btn-sm">&larr; All Deals</a>
      </div>
    </div>

    <?php if (!$tx): ?>
      <div class="bb-card bb-card-body" style="text-align:center;padding:48px 20px;">
        <h3 style="margin-top:0;">No active orders yet</h3>
        <p style="color:var(--bb-muted);">Accept a price offer in Messages or place an order on any material listing to track it here.</p>
        <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary">Browse Materials</a>
      </div>
    <?php else: ?>
      <?php
        $isBuyer = ((int)$tx['buyer_id'] === $uid);
        $isSeller = ((int)$tx['seller_id'] === $uid);
        $paySt = $tx['payment_status'] ?? 'unpaid';

        $stage1Done = in_array($tx['status'], ['confirmed', 'completed'], true);
        $stage2Done = ($paySt === 'paid');
        $stage3Done = ($booking && $booking['status'] === 'Delivered') || ($tx['status'] === 'completed' && !$booking);
        $stage4Done = (bool)$review || ($tx['status'] === 'completed');

        $autoStage = 1;
        if ($stage1Done && !$stage2Done) {
            $autoStage = 2;
        } elseif ($stage2Done && !$stage3Done && $tx['status'] !== 'completed') {
            $autoStage = 3;
        } elseif ($stage2Done) {
            $autoStage = 4;
        }

        $requestedStage = isset($_GET['stage']) ? (int)$_GET['stage'] : 0;
        $activeStage = ($requestedStage >= 1 && $requestedStage <= 4) ? $requestedStage : $autoStage;

        $stagesMeta = [
          1 => ['title' => 'Order Confirmation', 'sub' => $stage1Done ? 'Confirmed' : ($tx['status'] === 'cancelled' ? 'Cancelled' : 'Confirm qty & price'), 'done' => $stage1Done],
          2 => ['title' => 'Payment', 'sub' => $stage2Done ? 'Paid (' . ($tx['payment_method'] ?? 'Cash') . ')' : ($paySt === 'marked_paid' ? 'Awaiting switch' : 'Pay seller'), 'done' => $stage2Done],
          3 => ['title' => 'Transport', 'sub' => ($booking && $booking['status'] === 'Delivered') ? 'Delivered' : ($booking ? $booking['status'] : 'Optional / Book driver'), 'done' => $stage3Done],
          4 => ['title' => 'Review & Close', 'sub' => $review ? ($review['rating'] . '/5 Rated') : ($tx['status'] === 'completed' ? 'Completed' : 'Rate & finish'), 'done' => $stage4Done],
        ];
      ?>

      <!-- Order Summary Banner -->
      <div class="bb-card bb-card-body" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;padding:18px 22px;">
        <div style="display:flex;gap:14px;align-items:center;min-width:0;">
          <img src="<?= asset_url($tx['material_image']) ?>" alt="" style="width:62px;height:62px;border-radius:12px;object-fit:cover;border:1px solid var(--bb-border);flex-shrink:0;">
          <div style="min-width:0;">
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <strong><?= e($tx['transaction_code']) ?></strong>
              <span class="badge <?= status_badge_class($tx['status']) ?>"><?= e(ucwords(str_replace('_', ' ', $tx['status']))) ?></span>
              <span class="badge badge-neutral"><?= $isBuyer ? 'Buyer View' : ($isSeller ? 'Seller View' : 'Admin View') ?></span>
            </div>
            <h2 style="margin:4px 0 2px;font-size:1.12rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($tx['material_title']) ?></h2>
            <div style="font-size:0.82rem;color:var(--bb-muted);">
              Buyer: <strong><?= e($tx['buyer_name']) ?></strong> &bull; Seller: <strong><?= e($tx['seller_name']) ?></strong>
            </div>
          </div>
        </div>
        <div style="text-align:right;">
          <div class="eyebrow">Order Total</div>
          <div style="font-size:1.6rem;font-weight:800;color:var(--bb-green-text);"><?= format_currency($tx['total_amount']) ?></div>
          <div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($tx['agreed_quantity']) ?> <?= e($tx['unit']) ?> &times; <?= format_currency($tx['agreed_unit_price']) ?></div>
        </div>
      </div>

      <!-- Interactive Progress Stepper -->
      <nav class="bb-wizard-stepper" aria-label="Order progress">
        <?php foreach ($stagesMeta as $sNum => $st):
          $cls = 'bb-wizard-step';
          if ($st['done']) $cls .= ' is-done';
          if ($sNum === $activeStage) $cls .= ' is-active';
        ?>
          <a href="<?= BASE_URL ?>/pages/order_flow.php?tx_id=<?= (int)$tx['id'] ?>&amp;stage=<?= $sNum ?>" class="<?= $cls ?>">
            <span class="bb-wizard-dot"><?= $st['done'] ? '&#10003;' : $sNum ?></span>
            <span style="min-width:0;">
              <span style="display:block;font-weight:700;font-size:0.9rem;"><?= e($st['title']) ?></span>
              <span style="display:block;font-size:0.75rem;color:var(--bb-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($st['sub']) ?></span>
            </span>
          </a>
        <?php endforeach; ?>
      </nav>

      <!-- Focused Active Stage Card -->
      <section class="bb-surface-frame bb-card-body" style="padding:26px;">
        <?php if ($activeStage === 1): ?>
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
            <div>
              <span class="eyebrow">Stage 1 of 4</span>
              <h2 style="margin:4px 0 0;font-size:1.35rem;">Order Confirmation</h2>
            </div>
            <span class="badge <?= $stage1Done ? 'badge-green' : 'badge-sand' ?>"><?= $stage1Done ? 'Confirmed ✓' : ucwords(str_replace('_', ' ', $tx['status'])) ?></span>
          </div>

          <div class="bb-grid bb-grid-2" style="gap:12px;margin-bottom:18px;">
            <div style="padding:14px 16px;border-radius:12px;background:var(--bb-bg);border:1px solid var(--bb-border);display:flex;justify-content:space-between;align-items:center;">
              <div>
                <div class="eyebrow">Buyer</div>
                <strong><?= e($tx['buyer_name']) ?></strong>
              </div>
              <span class="badge <?= $tx['buyer_confirmed'] ? 'badge-green' : 'badge-sand' ?>"><?= $tx['buyer_confirmed'] ? 'Confirmed ✓' : 'Pending' ?></span>
            </div>
            <div style="padding:14px 16px;border-radius:12px;background:var(--bb-bg);border:1px solid var(--bb-border);display:flex;justify-content:space-between;align-items:center;">
              <div>
                <div class="eyebrow">Seller</div>
                <strong><?= e($tx['seller_name']) ?></strong>
              </div>
              <span class="badge <?= $tx['seller_confirmed'] ? 'badge-green' : 'badge-sand' ?>"><?= $tx['seller_confirmed'] ? 'Confirmed ✓' : 'Pending' ?></span>
            </div>
          </div>

          <?php if ($tx['status'] === 'pending_confirmation' && ($isBuyer || $isSeller)): ?>
            <form method="post" style="padding:18px;border:1px solid var(--bb-border);border-radius:14px;background:var(--bb-bg);">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="confirm_order">
              <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:end;">
                <div>
                  <label class="form-label">Final Quantity (<?= e($tx['unit']) ?>)</label>
                  <input type="number" step="0.01" name="agreed_quantity" class="form-control" value="<?= e($tx['agreed_quantity']) ?>" style="width:160px;">
                </div>
                <div>
                  <label class="form-label">Unit Rate (₹)</label>
                  <input type="number" step="0.01" name="agreed_unit_price" class="form-control" value="<?= e($tx['agreed_unit_price']) ?>" style="width:160px;">
                </div>
                <button type="submit" class="btn btn-primary">Confirm Order &amp; Continue &rarr;</button>
              </div>
            </form>
          <?php elseif ($stage1Done): ?>
            <div class="bb-alert bb-alert-success" style="margin:0;">
              <span>Both buyer and seller have confirmed <strong><?= e($tx['agreed_quantity']) ?> <?= e($tx['unit']) ?></strong> for <strong><?= format_currency($tx['total_amount']) ?></strong>.</span>
            </div>
          <?php endif; ?>

          <?php if (in_array($tx['status'], ['pending_confirmation', 'confirmed'], true) && ($isBuyer || $isSeller)): ?>
            <form method="post" style="margin-top:14px;" onsubmit="return confirm('Cancel this order?');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="cancel_order">
              <button type="submit" class="btn btn-ghost btn-sm" style="color:#DC2626;padding-left:0;">Cancel Order</button>
            </form>
          <?php endif; ?>

        <?php elseif ($activeStage === 2): ?>
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
            <div>
              <span class="eyebrow">Stage 2 of 4</span>
              <h2 style="margin:4px 0 0;font-size:1.35rem;">Payment (Buyer &rarr; Seller)</h2>
            </div>
            <span class="badge <?= status_badge_class($paySt) ?>"><?= e(ucwords(str_replace('_', ' ', $paySt))) ?></span>
          </div>

          <?php if (!$stage1Done): ?>
            <div class="bb-alert bb-alert-warning" style="margin:0;">
              <span>Please complete <strong>Order Confirmation</strong> first before making payment.</span>
            </div>
          <?php else: ?>
            <div style="padding:18px;border-radius:14px;background:var(--bb-bg);border:1px solid var(--bb-border);margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
              <div>
                <div class="eyebrow">Payable to <?= e($tx['seller_name']) ?></div>
                <div style="font-size:1.65rem;font-weight:800;color:var(--bb-green-text);"><?= format_currency($tx['total_amount']) ?></div>
                <div style="font-size:0.82rem;color:var(--bb-muted);">
                  Status: <strong><?= e(ucwords(str_replace('_', ' ', $paySt))) ?></strong>
                  <?php if (!empty($tx['payment_method']) && $paySt !== 'unpaid'): ?> &bull; Method: <strong><?= e($tx['payment_method']) ?></strong><?php endif; ?>
                  <?php if (!empty($tx['payment_reference'])): ?> &bull; Ref: <strong><?= e($tx['payment_reference']) ?></strong><?php endif; ?>
                  <?php if (!empty($tx['paid_at'])): ?> &bull; Confirmed: <?= e($tx['paid_at']) ?><?php endif; ?>
                </div>
              </div>
              <?php if ($stage2Done): ?>
                <span class="badge badge-green" style="font-size:0.86rem;padding:7px 14px;">Payment Verified &#10003;</span>
              <?php endif; ?>
            </div>

            <?php if ($isBuyer && $paySt === 'unpaid' && $tx['status'] === 'confirmed'): ?>
              <form method="get" action="<?= BASE_URL ?>/pages/payment.php" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end;">
                <input type="hidden" name="tx_id" value="<?= (int)$tx['id'] ?>">
                <div>
                  <label class="form-label">Select Payment Method</label>
                  <select name="method" class="form-select" style="width:200px;">
                    <option value="UPI">UPI (Instant Auto-Paid)</option>
                    <option value="Bank Transfer">Bank Transfer (IMPS/NEFT)</option>
                    <option value="Cash">Cash on Handover</option>
                  </select>
                </div>
                <button type="submit" class="btn btn-primary">Make Payment &rarr;</button>
              </form>
            <?php elseif ($isBuyer && $paySt === 'marked_paid'): ?>
              <div class="bb-alert bb-alert-warning" style="margin:0;">
                <span>Cash payment recorded. Waiting for <strong><?= e($tx['seller_name']) ?></strong> to toggle the confirmation switch.</span>
              </div>
            <?php elseif ($isSeller && $paySt !== 'paid' && $tx['status'] === 'confirmed'): ?>
              <form method="post" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="confirm_paid">
                <label class="bb-confirm-switch">
                  <input type="checkbox" onchange="if(this.checked) this.form.submit();">
                  <span class="bb-switch-track"></span>
                  <span>Confirm Cash Received (<?= format_currency($tx['total_amount']) ?>)</span>
                </label>
              </form>
            <?php endif; ?>
          <?php endif; ?>

        <?php elseif ($activeStage === 3): ?>
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
            <div>
              <span class="eyebrow">Stage 3 of 4</span>
              <h2 style="margin:4px 0 0;font-size:1.35rem;">Transport &amp; Delivery</h2>
            </div>
            <span class="badge <?= $booking ? status_badge_class($booking['status']) : 'badge-neutral' ?>"><?= $booking ? e($booking['status']) : 'Not Booked' ?></span>
          </div>

          <?php if (!$booking): ?>
            <div style="padding:20px;border-radius:14px;background:var(--bb-bg);border:1px solid var(--bb-border);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;">
              <div>
                <strong style="font-size:1rem;">Need a vehicle to haul these materials?</strong>
                <p style="margin:4px 0 0;font-size:0.86rem;color:var(--bb-muted);">Book a verified BuildBack driver or click Next if you are picking up in person.</p>
              </div>
              <?php if ($stage1Done): ?>
                <a href="<?= BASE_URL ?>/transport/book.php?material_id=<?= (int)$tx['material_id'] ?>&amp;transaction_id=<?= (int)$tx['id'] ?>" class="btn btn-primary">Book Transport Driver &rarr;</a>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <div style="padding:18px;border-radius:14px;background:var(--bb-bg);border:1px solid var(--bb-border);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;">
              <div style="font-size:0.9rem;">
                <div style="margin-bottom:4px;">
                  Booking: <strong><?= e($booking['booking_code']) ?></strong> &bull;
                  Driver: <strong><?= e($booking['driver_name'] ?: 'Open Request') ?></strong>
                  <?= $booking['vehicle_type'] ? '(' . e($booking['vehicle_type']) . ')' : '' ?>
                </div>
                <div style="color:var(--bb-muted);">
                  Fare: <strong style="color:var(--bb-green-text);"><?= format_currency($booking['agreed_fare'] ?? $booking['proposed_fare']) ?></strong> &bull;
                  Driver Payment: <span class="badge <?= status_badge_class($booking['payment_status'] ?? 'unpaid') ?>"><?= e(ucwords(str_replace('_', ' ', $booking['payment_status'] ?? 'unpaid'))) ?></span>
                </div>
              </div>
              <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <?php if ($booking['status'] === 'Cancelled' && $stage1Done): ?>
                  <a href="<?= BASE_URL ?>/transport/book.php?material_id=<?= (int)$tx['material_id'] ?>&amp;transaction_id=<?= (int)$tx['id'] ?>" class="btn btn-secondary btn-sm">Book New Driver</a>
                <?php endif; ?>
                <?php if (!empty($booking['driver_id']) && ($isBuyer || $isSeller)): ?>
                  <a href="<?= BASE_URL ?>/chat/start.php?booking_id=<?= (int)$booking['id'] ?>" class="btn btn-secondary btn-sm">Message Driver</a>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$booking['id'] ?>" class="btn btn-primary btn-sm">Track Booking &rarr;</a>
              </div>
            </div>

            <?php $drvPaySt = $booking['payment_status'] ?? 'unpaid'; ?>
            <?php if ($isBuyer && !empty($booking['driver_id']) && $booking['status'] === 'Requested'): ?>
              <div style="margin-top:12px;padding:10px 14px;background:var(--bb-sand-light);border:1px solid var(--bb-border-warm);border-radius:10px;font-size:0.84rem;color:#7C512B;">
                Waiting for driver to accept this booking &mdash; fare payment unlocks after acceptance.
              </div>
            <?php elseif ($isBuyer && !empty($booking['driver_id']) && in_array($booking['status'], ['Accepted', 'On the Way'], true) && $drvPaySt === 'unpaid'): ?>
              <form method="get" action="<?= BASE_URL ?>/pages/payment.php" style="margin-top:14px;padding:14px;background:var(--bb-bg);border:1px solid var(--bb-border);border-radius:12px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <input type="hidden" name="booking_id" value="<?= (int)$booking['id'] ?>">
                <input type="hidden" name="return" value="order_flow">
                <strong style="font-size:0.86rem;">Pay Driver (<?= format_currency($booking['agreed_fare'] ?? $booking['proposed_fare']) ?>):</strong>
                <select name="method" class="form-select" style="width:auto;padding:6px 10px;">
                  <option value="UPI">UPI (Instant)</option>
                  <option value="Bank Transfer">Bank Transfer</option>
                  <option value="Cash">Cash</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm">Make Fare Payment &rarr;</button>
              </form>
            <?php endif; ?>

            <?php if (!empty($availableDrivers) && ($isBuyer || $isSeller || $user['role'] === 'admin')): ?>
              <form onsubmit="changeFlowDriver(event, <?= (int)$booking['id'] ?>)" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--bb-border);display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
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

        <?php else: ?>
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
            <div>
              <span class="eyebrow">Stage 4 of 4</span>
              <h2 style="margin:4px 0 0;font-size:1.35rem;">Review &amp; Complete Order</h2>
            </div>
            <span class="badge <?= $stage4Done ? 'badge-green' : 'badge-neutral' ?>"><?= $review ? 'Reviewed ✓' : ($tx['status'] === 'completed' ? 'Completed ✓' : 'Pending') ?></span>
          </div>

          <?php if ($review): ?>
            <div class="bb-sand-box" style="padding:14px 16px;margin-bottom:16px;">
              <div style="color:#F59E0B;font-size:1.25rem;letter-spacing:2px;margin-bottom:4px;">
                <?= str_repeat('&#9733;', (int)$review['rating']) . str_repeat('&#9734;', 5 - (int)$review['rating']) ?>
                <strong style="font-size:0.9rem;color:var(--bb-ink);letter-spacing:0;margin-left:6px;"><?= (int)$review['rating'] ?>/5</strong>
              </div>
              <div style="font-size:0.92rem;color:var(--bb-ink);"><?= e($review['comment'] ?: 'Rated seller.') ?></div>
            </div>
          <?php elseif ($isBuyer && $stage2Done): ?>
            <form method="post" style="padding:18px;border:1px solid var(--bb-border);border-radius:14px;background:var(--bb-bg);margin-bottom:16px;display:flex;flex-direction:column;gap:12px;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="submit_review">
              <div>
                <label class="form-label" style="margin-bottom:6px;">Rate Your Experience with <?= e($tx['seller_name']) ?></label>
                <?= render_star_picker('orderflow_' . (int)$tx['id'], 5) ?>
              </div>
              <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <input type="text" name="comment" class="form-control" style="flex:1;min-width:220px;" placeholder="Share your feedback on material quality &amp; handover...">
                <button type="submit" class="btn btn-terracotta">Submit Review</button>
              </div>
            </form>
          <?php elseif (!$stage2Done): ?>
            <div class="bb-alert bb-alert-warning" style="margin-bottom:16px;">
              <span>Review and completion unlock after payment is verified.</span>
            </div>
          <?php endif; ?>

          <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
            <?php if ($tx['status'] === 'confirmed' && ($isBuyer || $isSeller)): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="complete_order">
                <button type="submit" class="btn btn-primary" <?= !$stage2Done ? 'disabled title="Complete payment first"' : '' ?>>Mark Order Completed &#10003;</button>
              </form>
            <?php elseif ($tx['status'] === 'completed'): ?>
              <span class="badge badge-green" style="font-size:0.86rem;padding:7px 14px;">Order Completed &#10003;</span>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/pages/receipt.php?tx_id=<?= (int)$tx['id'] ?>&amp;download=pdf" class="btn btn-secondary">Download PDF &darr;</a>
          </div>
        <?php endif; ?>

        <!-- Wizard Bottom Navigation (Back / Next) -->
        <div class="bb-wizard-footer">
          <div>
            <?php if ($activeStage > 1): ?>
              <a href="<?= BASE_URL ?>/pages/order_flow.php?tx_id=<?= (int)$tx['id'] ?>&amp;stage=<?= $activeStage - 1 ?>" class="btn btn-secondary">
                &larr; Back: <?= e($stagesMeta[$activeStage - 1]['title']) ?>
              </a>
            <?php else: ?>
              <a href="<?= BASE_URL ?>/buyer/transactions.php" class="btn btn-ghost btn-sm">&larr; All Deals</a>
            <?php endif; ?>
          </div>

          <span style="font-size:0.82rem;color:var(--bb-muted);font-weight:600;">
            <?= $activeStage ?> of 4 &bull; <?= e($stagesMeta[$activeStage]['title']) ?>
          </span>

          <div>
            <?php if ($activeStage < 4): ?>
              <?php $nextBtnClass = $stagesMeta[$activeStage]['done'] || $activeStage === 3 ? 'btn-primary' : 'btn-secondary'; ?>
              <a href="<?= BASE_URL ?>/pages/order_flow.php?tx_id=<?= (int)$tx['id'] ?>&amp;stage=<?= $activeStage + 1 ?>" class="btn <?= $nextBtnClass ?>">
                Next: <?= e($stagesMeta[$activeStage + 1]['title']) ?> &rarr;
              </a>
            <?php else: ?>
              <a href="<?= BASE_URL ?>/buyer/transactions.php" class="btn btn-primary">Done &rarr;</a>
            <?php endif; ?>
          </div>
        </div>
      </section>
    <?php endif; ?>
  </main>
</div>

<script>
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

<?php if ($tx && (($tx['payment_status'] ?? 'unpaid') !== 'paid' || ($booking && ($booking['payment_status'] ?? 'unpaid') !== 'paid'))): ?>
setInterval(async () => {
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/payment_status.php?tx_id=<?= (int)$tx['id'] ?>`);
    const curPay = <?= json_encode($tx['payment_status'] ?? 'unpaid') ?>;
    const curBPay = <?= json_encode($booking['payment_status'] ?? null) ?>;
    if (res.payment_status !== curPay || (curBPay !== null && res.booking_payment_status !== curBPay)) {
      location.reload();
    }
  } catch (_) {}
}, 3500);
<?php endif; ?>
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
