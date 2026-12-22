<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $txId = (int)($_POST['tx_id'] ?? 0);

    $txStmt = $pdo->prepare('SELECT * FROM transactions WHERE id = ? AND (buyer_id = ? OR seller_id = ?) LIMIT 1');
    $txStmt->execute([$txId, $uid, $uid]);
    $tx = $txStmt->fetch();

    if ($tx) {
        if ($action === 'confirm_deal') {
            $pdo->beginTransaction();
            try {
                $qty = max(0.01, (float)($_POST['agreed_quantity'] ?? $tx['agreed_quantity']));
                $unitPrice = max(0.01, (float)($_POST['agreed_unit_price'] ?? $tx['agreed_unit_price']));
                $total = round($qty * $unitPrice, 2);

                $isBuyer = ((int)$tx['buyer_id'] === $uid);
                $buyerConf = $isBuyer ? 1 : (int)$tx['buyer_confirmed'];
                $sellerConf = !$isBuyer ? 1 : (int)$tx['seller_confirmed'];

                $newStatus = ($buyerConf && $sellerConf) ? 'confirmed' : 'pending_confirmation';
                $pdo->prepare(
                    'UPDATE transactions SET agreed_quantity=?, agreed_unit_price=?, total_amount=?, buyer_confirmed=?, seller_confirmed=?, status=?, confirmed_at=IF(?=1 AND ?=1, NOW(), confirmed_at) WHERE id=?'
                )->execute([$qty, $unitPrice, $total, $buyerConf, $sellerConf, $newStatus, $buyerConf, $sellerConf, $txId]);

                if ($newStatus === 'confirmed') {
                    // Deduct available stock safely inside transaction
                    $pdo->prepare(
                        "UPDATE materials
                         SET available_stock = GREATEST(0, available_stock - ?),
                             status = IF(available_stock - ? <= 0, 'Sold', 'Reserved')
                         WHERE id = ?"
                    )->execute([$qty, $qty, (int)$tx['material_id']]);

                    $otherId = $isBuyer ? (int)$tx['seller_id'] : (int)$tx['buyer_id'];
                    create_notification($otherId, 'deal_confirmed', 'Deal Confirmed!', 'Transaction ' . $tx['transaction_code'] . ' is confirmed by both parties.', BASE_URL . '/buyer/transactions.php');
                }
                $pdo->commit();
                set_flash('success', $newStatus === 'confirmed' ? 'Deal confirmed by both parties!' : 'Your confirmation has been recorded. Waiting for the other party.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                set_flash('error', 'Failed to confirm deal: ' . $e->getMessage());
            }
        } elseif ($action === 'mark_seller_paid' && (int)$tx['buyer_id'] === $uid && $tx['status'] === 'confirmed') {
            $method = $_POST['payment_method'] ?? 'Cash';
            if (!in_array($method, ['Cash', 'UPI', 'Bank Transfer'], true)) $method = 'Cash';
            $ref = trim($_POST['payment_reference'] ?? '');
            if ($method === 'Cash') {
                $pdo->prepare("UPDATE transactions SET payment_method = ?, payment_status = 'marked_paid', payment_reference = ? WHERE id = ?")
                    ->execute([$method, $ref ?: null, $txId]);
                create_notification(
                    (int)$tx['seller_id'],
                    'payment_marked',
                    'Cash Payment Marked by Buyer',
                    'Buyer marked ' . format_currency($tx['total_amount']) . ' as paid in Cash for ' . $tx['transaction_code'] . '. Confirm receipt with the switch.',
                    BASE_URL . '/buyer/transactions.php'
                );
                set_flash('success', 'Cash payment recorded. Waiting for seller confirmation.');
            } else {
                $pdo->prepare("UPDATE transactions SET payment_method = ?, payment_status = 'paid', payment_reference = ?, paid_at = NOW() WHERE id = ?")
                    ->execute([$method, $ref ?: null, $txId]);
                create_notification(
                    (int)$tx['seller_id'],
                    'payment_confirmed',
                    'Payment Received (' . $method . ')',
                    'Buyer paid ' . format_currency($tx['total_amount']) . ' via ' . $method . ' for ' . $tx['transaction_code'] . '. Automatically marked Paid.',
                    BASE_URL . '/buyer/transactions.php'
                );
                set_flash('success', 'Paid via ' . $method . '! Automatically marked Paid for both you and the seller.');
            }
        } elseif ($action === 'confirm_seller_payment' && (int)$tx['seller_id'] === $uid && $tx['status'] === 'confirmed' && $tx['payment_status'] !== 'paid') {
            $pdo->prepare("UPDATE transactions SET payment_status = 'paid', paid_at = NOW() WHERE id = ?")->execute([$txId]);
            create_notification(
                (int)$tx['buyer_id'],
                'payment_confirmed',
                'Seller Confirmed Payment!',
                'Seller confirmed receiving ' . format_currency($tx['total_amount']) . ' for ' . $tx['transaction_code'] . '.',
                BASE_URL . '/buyer/transactions.php'
            );
            set_flash('success', 'Payment confirmed as received! You can now mark the order Completed.');
        } elseif ($action === 'complete_deal' && $tx['status'] === 'confirmed') {
            if (($tx['payment_status'] ?? 'unpaid') !== 'paid') {
                set_flash('error', 'Seller payment must be confirmed as Paid before completing this order.');
            } else {
                $pdo->prepare("UPDATE transactions SET status = 'completed', completed_at = NOW() WHERE id = ?")->execute([$txId]);
                $pdo->prepare("UPDATE materials SET status = IF(available_stock <= 0, 'Sold', 'Available') WHERE id = ?")->execute([(int)$tx['material_id']]);
                set_flash('success', 'Transaction marked as Completed!');
            }
        } elseif ($action === 'cancel_deal' && in_array($tx['status'], ['pending_confirmation', 'confirmed'], true)) {
            $pdo->prepare("UPDATE transactions SET status = 'cancelled' WHERE id = ?")->execute([$txId]);
            $pdo->prepare("UPDATE materials SET status = 'Available' WHERE id = ? AND status = 'Reserved'")->execute([(int)$tx['material_id']]);
            set_flash('info', 'Transaction cancelled.');
        } elseif ($action === 'rate_seller' && (int)$tx['buyer_id'] === $uid && in_array($tx['status'], ['confirmed', 'completed'], true)) {
            $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
            $comment = trim($_POST['comment'] ?? '');
            $dup = $pdo->prepare("SELECT id FROM reviews WHERE reviewer_id=? AND transaction_id=? AND review_type='seller' LIMIT 1");
            $dup->execute([$uid, $txId]);
            if (!$dup->fetch()) {
                $pdo->prepare("INSERT INTO reviews (reviewer_id, target_user_id, review_type, transaction_id, rating, comment) VALUES (?, ?, 'seller', ?, ?, ?)")
                    ->execute([$uid, (int)$tx['seller_id'], $txId, $rating, $comment]);
                set_flash('success', 'Thank you for rating the seller!');
            }
        }
    }
    redirect(BASE_URL . '/buyer/transactions.php');
}

$stmt = $pdo->prepare(
    "SELECT t.*, m.title AS material_title, m.unit,
            b.full_name AS buyer_name, s.full_name AS seller_name,
            (SELECT COUNT(*) FROM reviews r WHERE r.transaction_id = t.id AND r.reviewer_id = ? AND r.review_type = 'seller') AS already_rated
     FROM transactions t
     INNER JOIN materials m ON m.id = t.material_id
     INNER JOIN users b ON b.id = t.buyer_id
     INNER JOIN users s ON s.id = t.seller_id
     WHERE t.buyer_id = ? OR t.seller_id = ?
     ORDER BY t.created_at DESC"
);
$stmt->execute([$uid, $uid, $uid]);
$transactions = $stmt->fetchAll();

// Personal Payment & Earnings Statement CSV Export (Feature #15)
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="buildback_statement_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order Code', 'Role', 'Material', 'Counterparty', 'Qty', 'Unit Price (INR)', 'Total Amount (INR)', 'Payment Method', 'Payment Status', 'Paid At', 'Order Status', 'Date']);
    foreach ($transactions as $t) {
        $roleLbl = ((int)$t['buyer_id'] === $uid) ? 'Buyer' : 'Seller';
        $peer = ($roleLbl === 'Buyer') ? $t['seller_name'] : $t['buyer_name'];
        fputcsv($out, [
            $t['transaction_code'], $roleLbl, $t['material_title'], $peer,
            $t['agreed_quantity'] . ' ' . $t['unit'], $t['agreed_unit_price'], $t['total_amount'],
            $t['payment_method'] ?? 'Cash', $t['payment_status'] ?? 'unpaid', $t['paid_at'] ?? '',
            $t['status'], $t['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Transactions & Deal Confirmation — BuildBack';
$sidebarActive = 'transactions';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:20px;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Deals &amp; Orders</span>
        <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 4px;">Transactions &amp; Deal Confirmation</h1>
        <p style="margin:0;color:var(--bb-muted);">Confirm final agreed quantity &amp; price, track status, book transport, and rate sellers.</p>
      </div>
      <?php if (!empty($transactions)): ?>
        <a href="<?= BASE_URL ?>/buyer/transactions.php?export=csv" class="btn btn-secondary btn-sm">Download Statement CSV &darr;</a>
      <?php endif; ?>
    </div>

    <?php if (empty($transactions)): ?>
      <div class="bb-card bb-card-body" style="text-align:center;padding:48px 20px;">
        <h3 style="margin-top:0;">No transactions yet</h3>
        <p style="color:var(--bb-muted);">Accept an offer in Chat &amp; Bargaining to generate a transaction for final confirmation.</p>
        <a href="<?= BASE_URL ?>/chat/inbox.php" class="btn btn-primary">Go to Messages &amp; Offers</a>
      </div>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:16px;">
        <?php foreach ($transactions as $tx): ?>
          <?php $isBuyer = ((int)$tx['buyer_id'] === $uid); ?>
          <div class="bb-card bb-card-body">
            <div style="display:flex;justify-content:space-between;align-items:start;flex-wrap:wrap;gap:12px;">
              <div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                  <strong><?= e($tx['transaction_code']) ?></strong>
                  <span class="badge <?= status_badge_class($tx['status']) ?>"><?= e(ucwords(str_replace('_', ' ', $tx['status']))) ?></span>
                  <?php $paySt = $tx['payment_status'] ?? 'unpaid'; ?>
                  <span class="badge <?= status_badge_class($paySt) ?>">
                    Payment: <?= e(ucwords(str_replace('_', ' ', $paySt))) ?>
                    <?= !empty($tx['payment_method']) ? ' (' . e($tx['payment_method']) . ')' : '' ?>
                  </span>
                  <span class="badge badge-neutral"><?= $isBuyer ? 'You are Buyer' : 'You are Seller' ?></span>
                </div>
                <h3 style="margin:6px 0 4px;font-size:1.12rem;">
                  <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$tx['material_id'] ?>" style="text-decoration:underline;"><?= e($tx['material_title']) ?></a>
                </h3>
                <div style="font-size:0.86rem;color:var(--bb-muted);">
                  Buyer: <strong><?= e($tx['buyer_name']) ?></strong> (<?= $tx['buyer_confirmed'] ? 'Confirmed' : 'Pending' ?>) &bull;
                  Seller: <strong><?= e($tx['seller_name']) ?></strong> (<?= $tx['seller_confirmed'] ? 'Confirmed' : 'Pending' ?>)
                </div>
              </div>
              <div style="text-align:right;">
                <div style="font-size:1.35rem;font-weight:700;color:var(--bb-green-text);"><?= format_currency($tx['total_amount']) ?></div>
                <div style="font-size:0.82rem;color:var(--bb-muted);"><?= e($tx['agreed_quantity']) ?> <?= e($tx['unit']) ?> &times; <?= format_currency($tx['agreed_unit_price']) ?></div>
              </div>
            </div>

            <?php if ($tx['status'] === 'pending_confirmation'): ?>
              <form method="post" style="margin-top:16px;padding-top:14px;border-top:1px solid var(--bb-border);display:flex;gap:10px;flex-wrap:wrap;align-items:end;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="confirm_deal">
                <input type="hidden" name="tx_id" value="<?= (int)$tx['id'] ?>">
                <div>
                  <label class="form-label">Final Quantity (<?= e($tx['unit']) ?>)</label>
                  <input type="number" step="0.01" name="agreed_quantity" class="form-control" value="<?= e($tx['agreed_quantity']) ?>" style="width:140px;">
                </div>
                <div>
                  <label class="form-label">Final Unit Price (₹)</label>
                  <input type="number" step="0.01" name="agreed_unit_price" class="form-control" value="<?= e($tx['agreed_unit_price']) ?>" style="width:150px;">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Confirm Quantity &amp; Final Price</button>
              </form>
            <?php endif; ?>

            <?php if ($tx['status'] === 'confirmed'): ?>
              <?php $paySt = $tx['payment_status'] ?? 'unpaid'; ?>
              <div style="margin-top:14px;padding:12px 14px;background:var(--bb-bg);border:1px solid var(--bb-border);border-radius:12px;">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                  <div>
                    <strong style="font-size:0.88rem;">Material Payment (Buyer &rarr; Seller): <?= format_currency($tx['total_amount']) ?></strong>
                    <div style="font-size:0.8rem;color:var(--bb-muted);">
                      Status: <strong><?= e(ucwords(str_replace('_', ' ', $paySt))) ?></strong>
                      <?php if (!empty($tx['payment_method'])): ?> &bull; Method: <?= e($tx['payment_method']) ?><?php endif; ?>
                      <?php if (!empty($tx['payment_reference'])): ?> &bull; Ref: <?= e($tx['payment_reference']) ?><?php endif; ?>
                      <?php if (!empty($tx['paid_at'])): ?> &bull; Paid: <?= e($tx['paid_at']) ?><?php endif; ?>
                    </div>
                  </div>

                  <?php if ($isBuyer && $paySt === 'unpaid'): ?>
                    <form method="get" action="<?= BASE_URL ?>/pages/payment.php" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                      <input type="hidden" name="tx_id" value="<?= (int)$tx['id'] ?>">
                      <input type="hidden" name="return" value="transactions">
                      <select name="method" class="form-select" style="width:auto;padding:6px 10px;">
                        <option value="UPI">UPI (Instant)</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Cash">Cash</option>
                      </select>
                      <button type="submit" class="btn btn-primary btn-sm">Proceed to Payment &rarr;</button>
                    </form>
                  <?php elseif ($isBuyer && $paySt === 'marked_paid'): ?>
                    <span class="badge badge-sand">Waiting for seller confirmation switch</span>
                  <?php elseif (!$isBuyer && $paySt !== 'paid'): ?>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="confirm_seller_payment">
                      <input type="hidden" name="tx_id" value="<?= (int)$tx['id'] ?>">
                      <label class="bb-confirm-switch">
                        <input type="checkbox" onchange="if(this.checked) this.form.submit();">
                        <span class="bb-switch-track"></span>
                        <span>Confirm Cash Received</span>
                      </label>
                    </form>
                  <?php elseif ($paySt === 'paid'): ?>
                    <span class="badge badge-green">Payment Verified &#10003;</span>
                  <?php endif; ?>
                </div>
              </div>
            <?php endif; ?>

            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
              <a href="<?= BASE_URL ?>/pages/order_flow.php?tx_id=<?= (int)$tx['id'] ?>" class="btn btn-primary btn-sm">Manage Order &rarr;</a>
              <a href="<?= BASE_URL ?>/pages/receipt.php?tx_id=<?= (int)$tx['id'] ?>&amp;download=pdf" class="btn btn-secondary btn-sm">Download PDF &darr;</a>
              <?php if (in_array($tx['status'], ['confirmed', 'completed'], true)): ?>
                <a href="<?= BASE_URL ?>/transport/book.php?material_id=<?= (int)$tx['material_id'] ?>&transaction_id=<?= (int)$tx['id'] ?>" class="btn btn-secondary btn-sm">Book Transport</a>
              <?php endif; ?>
              <?php if ($tx['status'] === 'confirmed'): ?>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="complete_deal">
                  <input type="hidden" name="tx_id" value="<?= (int)$tx['id'] ?>">
                  <button type="submit" class="btn btn-primary btn-sm" <?= ($tx['payment_status'] ?? 'unpaid') !== 'paid' ? 'disabled title="Confirm seller payment first"' : '' ?>>Mark Completed</button>
                </form>
              <?php endif; ?>
              <?php if (in_array($tx['status'], ['pending_confirmation', 'confirmed'], true)): ?>
                <form method="post" onsubmit="return confirm('Cancel this deal?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="cancel_deal">
                  <input type="hidden" name="tx_id" value="<?= (int)$tx['id'] ?>">
                  <button type="submit" class="btn btn-ghost btn-sm" style="color:#DC2626;">Cancel Deal</button>
                </form>
              <?php endif; ?>
            </div>

            <?php if ($isBuyer && in_array($tx['status'], ['confirmed', 'completed'], true) && !$tx['already_rated']): ?>
              <form method="post" style="margin-top:14px;padding:14px;background:var(--bb-sand-light);border-radius:12px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="rate_seller">
                <input type="hidden" name="tx_id" value="<?= (int)$tx['id'] ?>">
                <strong style="font-size:0.86rem;">Rate Seller:</strong>
                <?= render_star_picker('tx_' . (int)$tx['id'], 5) ?>
                <input type="text" name="comment" class="form-control" style="flex:1;min-width:200px;" placeholder="Share your experience with this seller...">
                <button type="submit" class="btn btn-terracotta btn-sm">Submit Review</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</div>
<script>
function handleTxUpiSubmit(e, form, payee, amount, refCode) {
  const methodSel = form.querySelector('select[name="payment_method"]');
  const refInput = form.querySelector('input[name="payment_reference"]');
  const method = methodSel ? methodSel.value : 'Cash';
  if (method !== 'Cash' && !form.dataset.upiConfirmed && typeof openPaymentModal === 'function') {
    e.preventDefault();
    openPaymentModal({
      method, payee, amount, refCode,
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

const TX_PAY_SIG = <?= json_encode(user_payment_state_signature($uid)) ?>;
setInterval(async () => {
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/payment_status.php?scope=user`);
    if (res.signature && res.signature !== TX_PAY_SIG) {
      const activeTag = document.activeElement ? document.activeElement.tagName : '';
      if (!['INPUT', 'SELECT', 'TEXTAREA'].includes(activeTag)) {
        location.reload();
      }
    }
  } catch (_) {}
}, 3500);
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

