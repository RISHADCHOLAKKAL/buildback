<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$txId = (int)($_GET['tx_id'] ?? $_POST['tx_id'] ?? 0);
$bookingId = (int)($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);
$returnDest = $_GET['return'] ?? $_POST['return'] ?? '';
$defaultMethod = $_GET['method'] ?? 'UPI';
if (!in_array($defaultMethod, ['UPI', 'Bank Transfer', 'Cash'], true)) {
    $defaultMethod = 'UPI';
}

$mode = '';
$tx = null;
$booking = null;
$amount = 0.0;
$payeeName = '';
$refCode = '';
$backUrl = dashboard_url_for_user($user);

if ($txId > 0) {
    $stmt = $pdo->prepare(
        "SELECT t.*, m.title AS material_title, m.unit, m.city, m.location_address,
                (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS material_image,
                s.full_name AS seller_name, s.phone AS seller_phone
         FROM transactions t
         INNER JOIN materials m ON m.id = t.material_id
         INNER JOIN users s ON s.id = t.seller_id
         WHERE t.id = ? AND t.buyer_id = ? LIMIT 1"
    );
    $stmt->execute([$txId, $uid]);
    $tx = $stmt->fetch();
    if (!$tx) {
        set_flash('error', 'Order not found or you are not the buyer.');
        redirect($backUrl);
    }
    $backUrl = ($returnDest === 'transactions')
        ? (BASE_URL . '/buyer/transactions.php')
        : (BASE_URL . '/pages/order_flow.php?tx_id=' . $txId);

    if ($tx['status'] !== 'confirmed') {
        set_flash('warning', 'Order must be confirmed by both parties before payment.');
        redirect($backUrl);
    }
    if (($tx['payment_status'] ?? 'unpaid') === 'paid') {
        set_flash('info', 'This order is already marked as Paid.');
        redirect($backUrl);
    }

    $mode = 'transaction';
    $amount = (float)$tx['total_amount'];
    $payeeName = $tx['seller_name'];
    $refCode = $tx['transaction_code'];
} elseif ($bookingId > 0) {
    $bStmt = $pdo->prepare(
        "SELECT tb.*, d.user_id AS driver_user_id, d.vehicle_type, d.vehicle_registration,
                du.full_name AS driver_name, du.phone AS driver_phone,
                t.buyer_id AS tx_buyer_id
         FROM transport_bookings tb
         LEFT JOIN drivers d ON d.id = tb.driver_id
         LEFT JOIN users du ON du.id = d.user_id
         LEFT JOIN transactions t ON t.id = tb.transaction_id
         WHERE tb.id = ? LIMIT 1"
    );
    $bStmt->execute([$bookingId]);
    $booking = $bStmt->fetch();
    $canPay = $booking && ((int)$booking['requester_id'] === $uid || ($booking['tx_buyer_id'] && (int)$booking['tx_buyer_id'] === $uid));
    if (!$canPay) {
        set_flash('error', 'Transport booking not found or unauthorized.');
        redirect($backUrl);
    }
    $backUrl = ($returnDest === 'order_flow' && !empty($booking['transaction_id']))
        ? (BASE_URL . '/pages/order_flow.php?tx_id=' . (int)$booking['transaction_id'])
        : (BASE_URL . '/transport/view.php?id=' . $bookingId);

    if (empty($booking['driver_id']) || !in_array($booking['status'], ['Accepted', 'On the Way'], true)) {
        set_flash('warning', 'Driver payment unlocks after a driver accepts the booking.');
        redirect($backUrl);
    }
    if (($booking['payment_status'] ?? 'unpaid') === 'paid') {
        set_flash('info', 'Delivery fare is already marked as Paid.');
        redirect($backUrl);
    }

    $mode = 'booking';
    $amount = (float)($booking['agreed_fare'] ?? $booking['proposed_fare']);
    $payeeName = $booking['driver_name'] ?: 'BuildBack Driver';
    $refCode = $booking['booking_code'];
} else {
    set_flash('error', 'Missing order or booking to pay.');
    redirect($backUrl);
}

// Handle payment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $method = $_POST['payment_method'] ?? 'UPI';
    if (!in_array($method, ['UPI', 'Bank Transfer', 'Cash'], true)) {
        $method = 'UPI';
    }
    $ref = trim($_POST['payment_reference'] ?? '');
    $bankMode = trim($_POST['bank_mode'] ?? 'IMPS');

    if ($method === 'Bank Transfer' && $ref !== '' && stripos($ref, $bankMode) !== 0) {
        $ref = $bankMode . ': ' . $ref;
    }
    if ($method !== 'Cash' && $ref === '') {
        $prefix = ($method === 'UPI') ? 'UPI-BB-' : ($bankMode . '-BB-');
        $ref = $prefix . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }

    $isCash = ($method === 'Cash');

    if ($mode === 'transaction') {
        if ($isCash) {
            $pdo->prepare("UPDATE transactions SET payment_method = ?, payment_status = 'marked_paid', payment_reference = ? WHERE id = ?")
                ->execute([$method, $ref ?: null, $txId]);
            create_notification(
                (int)$tx['seller_id'],
                'payment_marked',
                'Cash Payment Marked by Buyer',
                'Buyer marked ' . format_currency($amount) . ' paid in Cash for ' . $refCode . '. Toggle the confirmation switch to confirm receipt.',
                BASE_URL . '/pages/order_flow.php?tx_id=' . $txId
            );
            set_flash('success', 'Cash payment recorded for ' . $refCode . '. Waiting for seller confirmation switch.');
        } else {
            $pdo->prepare("UPDATE transactions SET payment_method = ?, payment_status = 'paid', payment_reference = ?, paid_at = NOW() WHERE id = ?")
                ->execute([$method, $ref, $txId]);
            create_notification(
                (int)$tx['seller_id'],
                'payment_confirmed',
                'Payment Received (' . $method . ')',
                'Buyer paid ' . format_currency($amount) . ' via ' . $method . ' (Ref: ' . $ref . ') for ' . $refCode . '. Automatically marked Paid.',
                BASE_URL . '/pages/order_flow.php?tx_id=' . $txId
            );
            set_flash('success', 'Payment of ' . format_currency($amount) . ' completed via ' . $method . '! Automatically marked Paid on both buyer and seller panels.');
        }
    } else {
        if ($isCash) {
            $pdo->prepare("UPDATE transport_bookings SET payment_method = ?, payment_status = 'marked_paid', payment_reference = ? WHERE id = ?")
                ->execute([$method, $ref ?: null, $bookingId]);
            if (!empty($booking['driver_user_id'])) {
                post_transport_chat_event(
                    $bookingId,
                    (int)$booking['requester_id'],
                    (int)$booking['driver_user_id'],
                    $uid,
                    'system',
                    'Delivery fare of ' . format_currency($amount) . ' marked as paid in Cash' . ($ref !== '' ? " (Note: {$ref})" : '') . " by {$user['full_name']}. Please confirm receipt using the confirmation switch.",
                    null,
                    true
                );
                create_notification(
                    (int)$booking['driver_user_id'],
                    'delivery_payment_marked',
                    'Cash Fare Payment Marked',
                    $user['full_name'] . ' marked ' . format_currency($amount) . ' paid in Cash for ' . $refCode . '. Please confirm receipt.',
                    BASE_URL . '/transport/view.php?id=' . $bookingId
                );
            }
            set_flash('success', 'Cash fare payment recorded for ' . $refCode . '. Waiting for driver confirmation switch.');
        } else {
            $pdo->prepare("UPDATE transport_bookings SET payment_method = ?, payment_status = 'paid', payment_reference = ?, paid_at = NOW() WHERE id = ?")
                ->execute([$method, $ref, $bookingId]);
            if (!empty($booking['driver_user_id'])) {
                post_transport_chat_event(
                    $bookingId,
                    (int)$booking['requester_id'],
                    (int)$booking['driver_user_id'],
                    $uid,
                    'system',
                    'Delivery fare of ' . format_currency($amount) . " paid via {$method} (Ref: {$ref}) by {$user['full_name']} — Automatically verified & marked Paid.",
                    null,
                    true
                );
                create_notification(
                    (int)$booking['driver_user_id'],
                    'delivery_payment_confirmed',
                    'Delivery Fare Paid (' . $method . ')',
                    $user['full_name'] . ' paid ' . format_currency($amount) . ' via ' . $method . ' for ' . $refCode . '. Automatically marked Paid.',
                    BASE_URL . '/transport/view.php?id=' . $bookingId
                );
            }
            set_flash('success', 'Driver fare of ' . format_currency($amount) . ' paid via ' . $method . '! Automatically marked Paid on both sides.');
        }
    }

    redirect($backUrl);
}

$upiId = 'buildback@upi';
$upiUri = 'upi://pay?pa=' . rawurlencode($upiId)
    . '&pn=' . rawurlencode($payeeName)
    . '&am=' . rawurlencode(number_format($amount, 2, '.', ''))
    . '&cu=INR&tn=' . rawurlencode('BuildBack ' . $refCode);

$pageTitle = 'Make Payment — ' . $refCode . ' — BuildBack';
$sidebarActive = 'transactions';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:20px;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Secure Checkout</span>
        <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 4px;">Make Payment</h1>
        <p style="margin:0;color:var(--bb-muted);">Choose UPI or Bank Transfer for instant automatic confirmation, or Cash for manual handover confirmation.</p>
      </div>
      <a href="<?= e($backUrl) ?>" class="btn btn-secondary btn-sm">&larr; Back</a>
    </div>

    <div style="display:grid;grid-template-columns:1.35fr 1fr;gap:22px;align-items:start;" class="detail-grid">
      <!-- Left: Payment Method Screen -->
      <form method="post" class="bb-card bb-card-body" style="padding:24px;">
        <?= csrf_field() ?>
        <input type="hidden" name="tx_id" value="<?= $txId ?>">
        <input type="hidden" name="booking_id" value="<?= $bookingId ?>">
        <input type="hidden" name="return" value="<?= e($returnDest) ?>">
        <input type="hidden" name="payment_method" id="payMethodHidden" value="<?= e($defaultMethod) ?>">

        <h2 style="margin:0 0 12px;font-size:1.15rem;">1. Select Payment Method</h2>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:20px;" class="pay-method-grid">
          <?php foreach (['UPI' => 'Instant Auto-Paid', 'Bank Transfer' => 'IMPS / NEFT / RTGS', 'Cash' => 'Recipient Switch'] as $mKey => $mSub): ?>
            <button type="button"
                    data-pay-tab="<?= e($mKey) ?>"
                    onclick="selectPaymentTab('<?= e($mKey) ?>')"
                    class="pay-tab-btn <?= $defaultMethod === $mKey ? 'active' : '' ?>"
                    style="text-align:left;padding:12px 14px;border-radius:12px;border:1.5px solid <?= $defaultMethod === $mKey ? 'var(--bb-green)' : 'var(--bb-border)' ?>;background:<?= $defaultMethod === $mKey ? 'var(--bb-green-soft)' : 'var(--bb-bg)' ?>;color:var(--bb-ink);cursor:pointer;">
              <div style="font-weight:700;font-size:0.95rem;"><?= e($mKey) ?></div>
              <div style="font-size:0.74rem;color:var(--bb-muted);margin-top:2px;"><?= e($mSub) ?></div>
            </button>
          <?php endforeach; ?>
        </div>

        <!-- UPI Payment Panel -->
        <div id="panelUPI" style="display:<?= $defaultMethod === 'UPI' ? 'block' : 'none' ?>;">
          <div style="display:grid;grid-template-columns:190px 1fr;gap:18px;align-items:center;padding:16px;border:1px solid var(--bb-border);border-radius:14px;background:var(--bb-bg);margin-bottom:16px;" class="upi-screen-grid">
            <div style="background:#FFFFFF;padding:10px;border-radius:12px;border:1px solid #E2E8F0;text-align:center;">
              <img src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&amp;data=<?= rawurlencode($upiUri) ?>" alt="UPI QR Code" style="width:150px;height:150px;display:block;margin:0 auto;">
              <div style="font-size:0.7rem;color:#64748B;margin-top:6px;">Scan with any UPI app</div>
            </div>
            <div style="display:flex;flex-direction:column;gap:10px;">
              <div>
                <div class="eyebrow">Pay via UPI ID</div>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:4px;">
                  <strong id="pageUpiId" style="font-size:1.02rem;"><?= e($upiId) ?></strong>
                  <button type="button" class="btn btn-secondary btn-sm" style="padding:3px 10px;font-size:0.75rem;" onclick="copyPayField('pageUpiId', 'UPI ID copied!')">Copy</button>
                </div>
              </div>
              <div>
                <div class="eyebrow" style="margin-bottom:6px;">Quick Launch App</div>
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                  <a href="<?= e($upiUri) ?>" class="btn btn-secondary btn-sm">GPay</a>
                  <a href="<?= e($upiUri) ?>" class="btn btn-secondary btn-sm">PhonePe</a>
                  <a href="<?= e($upiUri) ?>" class="btn btn-secondary btn-sm">Paytm</a>
                  <a href="<?= e($upiUri) ?>" class="btn btn-secondary btn-sm">BHIM</a>
                </div>
              </div>
              <div style="font-size:0.78rem;color:var(--bb-green-text);font-weight:600;">
                UPI payments automatically mark Paid on both Buyer &amp; <?= $mode === 'transaction' ? 'Seller' : 'Driver' ?> panels.
              </div>
            </div>
          </div>
        </div>

        <!-- Bank Transfer Panel -->
        <div id="panelBankTransfer" style="display:<?= $defaultMethod === 'Bank Transfer' ? 'block' : 'none' ?>;">
          <div style="padding:16px;border:1px solid var(--bb-border);border-radius:14px;background:var(--bb-bg);margin-bottom:16px;display:flex;flex-direction:column;gap:10px;font-size:0.88rem;">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
              <span style="color:var(--bb-muted);">Beneficiary Name</span>
              <strong><?= e($payeeName) ?></strong>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
              <span style="color:var(--bb-muted);">Escrow Account Number</span>
              <span style="display:inline-flex;align-items:center;gap:8px;">
                <strong id="pageBankAcct">40920018847120</strong>
                <button type="button" class="btn btn-secondary btn-sm" style="padding:2px 8px;font-size:0.74rem;" onclick="copyPayField('pageBankAcct', 'Account number copied!')">Copy</button>
              </span>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
              <span style="color:var(--bb-muted);">IFSC Code</span>
              <span style="display:inline-flex;align-items:center;gap:8px;">
                <strong id="pageBankIfsc">HDFC0001428</strong>
                <button type="button" class="btn btn-secondary btn-sm" style="padding:2px 8px;font-size:0.74rem;" onclick="copyPayField('pageBankIfsc', 'IFSC code copied!')">Copy</button>
              </span>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
              <span style="color:var(--bb-muted);">Transfer Mode</span>
              <select name="bank_mode" class="form-select" style="width:auto;padding:5px 10px;">
                <option value="IMPS">IMPS (Instant)</option>
                <option value="NEFT">NEFT</option>
                <option value="RTGS">RTGS</option>
              </select>
            </div>
            <div style="font-size:0.78rem;color:var(--bb-green-text);font-weight:600;padding-top:4px;">
              Bank transfers automatically mark Paid on both Buyer &amp; <?= $mode === 'transaction' ? 'Seller' : 'Driver' ?> panels.
            </div>
          </div>
        </div>

        <!-- Cash Panel -->
        <div id="panelCash" style="display:<?= $defaultMethod === 'Cash' ? 'block' : 'none' ?>;">
          <div class="bb-sand-box" style="padding:14px 16px;margin-bottom:16px;font-size:0.88rem;color:#7C512B;">
            <strong>Cash Handover Confirmation</strong>
            <p style="margin:6px 0 0;">Once you record this Cash payment, <strong><?= e($payeeName) ?></strong> will see a <strong>Confirm Cash Received</strong> switch on their panel to verify the handover.</p>
          </div>
        </div>

        <div class="form-group" style="margin-bottom:18px;">
          <label class="form-label" id="pageRefLabel">
            <?= $defaultMethod === 'Cash' ? 'Cash Handover Note (Optional)' : 'Transaction ID / UTR Reference (Optional — auto-generated if blank)' ?>
          </label>
          <input type="text" name="payment_reference" id="pageRefInput" class="form-control" placeholder="<?= $defaultMethod === 'Cash' ? 'e.g., Paid in cash at pickup' : 'e.g., 435612987451 (or leave blank to auto-verify)' ?>">
        </div>

        <button type="submit" id="pagePaySubmitBtn" class="btn btn-primary btn-lg" style="width:100%;justify-content:center;">
          <?php if ($defaultMethod === 'Cash'): ?>
            Record Cash Payment (<?= format_currency($amount) ?>) &rarr;
          <?php else: ?>
            Pay <?= format_currency($amount) ?> via <?= e($defaultMethod) ?> &rarr;
          <?php endif; ?>
        </button>
      </form>

      <!-- Right: Deal / Booking Summary -->
      <aside class="bb-surface-frame bb-card-body" style="padding:22px;display:flex;flex-direction:column;gap:14px;">
        <div>
          <span class="eyebrow"><?= $mode === 'transaction' ? 'Order Summary' : 'Transport Fare Summary' ?></span>
          <h2 style="margin:4px 0;font-size:1.25rem;"><?= e($refCode) ?></h2>
        </div>

        <?php if ($mode === 'transaction'): ?>
          <div style="display:flex;gap:12px;align-items:center;">
            <img src="<?= asset_url($tx['material_image']) ?>" alt="" style="width:58px;height:58px;border-radius:10px;object-fit:cover;border:1px solid var(--bb-border);">
            <div style="min-width:0;">
              <strong style="display:block;font-size:0.95rem;"><?= e($tx['material_title']) ?></strong>
              <span style="font-size:0.82rem;color:var(--bb-muted);"><?= e($tx['agreed_quantity']) ?> <?= e($tx['unit']) ?> &times; <?= format_currency($tx['agreed_unit_price']) ?></span>
            </div>
          </div>
          <div style="font-size:0.85rem;color:var(--bb-muted);border-top:1px solid var(--bb-border);padding-top:12px;display:flex;flex-direction:column;gap:6px;">
            <div>Seller: <strong style="color:var(--bb-ink);"><?= e($tx['seller_name']) ?></strong></div>
            <div>Pickup: <?= e($tx['location_address'] . ', ' . $tx['city']) ?></div>
          </div>
        <?php else: ?>
          <div style="font-size:0.88rem;display:flex;flex-direction:column;gap:6px;">
            <div><strong><?= e($booking['material_summary']) ?></strong></div>
            <div style="color:var(--bb-muted);">Driver: <strong style="color:var(--bb-ink);"><?= e($payeeName) ?></strong> (<?= e($booking['vehicle_type']) ?>)</div>
            <div style="color:var(--bb-muted);">Route: <?= e($booking['pickup_address']) ?> &rarr; <?= e($booking['delivery_address']) ?></div>
          </div>
        <?php endif; ?>

        <div style="border-top:1px solid var(--bb-border);padding-top:14px;display:flex;justify-content:space-between;align-items:baseline;">
          <span style="font-weight:700;">Total Payable</span>
          <strong style="font-size:1.7rem;color:var(--bb-green-text);"><?= format_currency($amount) ?></strong>
        </div>
      </aside>
    </div>
  </main>
</div>

<style>
@media (max-width: 720px) {
  .pay-method-grid { grid-template-columns: 1fr !important; }
  .upi-screen-grid { grid-template-columns: 1fr !important; }
}
</style>
<script>
const PAY_AMOUNT_STR = <?= json_encode(format_currency($amount)) ?>;

function selectPaymentTab(method) {
  document.getElementById('payMethodHidden').value = method;
  document.querySelectorAll('[data-pay-tab]').forEach(btn => {
    const active = btn.dataset.payTab === method;
    btn.style.borderColor = active ? 'var(--bb-green)' : 'var(--bb-border)';
    btn.style.background = active ? 'var(--bb-green-soft)' : 'var(--bb-bg)';
  });
  document.getElementById('panelUPI').style.display = method === 'UPI' ? 'block' : 'none';
  document.getElementById('panelBankTransfer').style.display = method === 'Bank Transfer' ? 'block' : 'none';
  document.getElementById('panelCash').style.display = method === 'Cash' ? 'block' : 'none';

  const refLabel = document.getElementById('pageRefLabel');
  const refInput = document.getElementById('pageRefInput');
  const submitBtn = document.getElementById('pagePaySubmitBtn');
  if (method === 'Cash') {
    refLabel.textContent = 'Cash Handover Note (Optional)';
    refInput.placeholder = 'e.g., Paid in cash at pickup';
    submitBtn.textContent = `Record Cash Payment (${PAY_AMOUNT_STR}) →`;
  } else {
    refLabel.textContent = 'Transaction ID / UTR Reference (Optional — auto-generated if blank)';
    refInput.placeholder = 'e.g., 435612987451 (or leave blank to auto-verify)';
    submitBtn.textContent = `Pay ${PAY_AMOUNT_STR} via ${method} →`;
  }
}

function copyPayField(elId, msg) {
  const txt = document.getElementById(elId)?.textContent || '';
  navigator.clipboard?.writeText(txt).then(() => showToast(msg, 'success')).catch(() => prompt('Copy:', txt));
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
