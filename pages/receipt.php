<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$isAdmin = ($user['role'] === 'admin');
$pdo = db();

$txId = (int)($_GET['tx_id'] ?? 0);
if ($txId <= 0) {
    set_flash('error', 'Invalid receipt reference.');
    redirect(dashboard_url_for_user($user));
}

$sql = "SELECT t.*,
               m.title AS material_title, m.unit, m.material_condition, m.city, m.location_address,
               c.name AS category_name,
               b.full_name AS buyer_name, b.email AS buyer_email, b.phone AS buyer_phone, b.address AS buyer_address, b.city AS buyer_city,
               s.full_name AS seller_name, s.email AS seller_email, s.phone AS seller_phone, s.address AS seller_address, s.city AS seller_city
        FROM transactions t
        INNER JOIN materials m ON m.id = t.material_id
        LEFT JOIN categories c ON c.id = m.category_id
        INNER JOIN users b ON b.id = t.buyer_id
        INNER JOIN users s ON s.id = t.seller_id
        WHERE t.id = ?" . ($isAdmin ? '' : ' AND (t.buyer_id = ? OR t.seller_id = ?)') . ' LIMIT 1';

$stmt = $pdo->prepare($sql);
$stmt->execute($isAdmin ? [$txId] : [$txId, $uid, $uid]);
$tx = $stmt->fetch();

if (!$tx) {
    set_flash('error', 'Receipt not found or you are not authorized to view it.');
    redirect(dashboard_url_for_user($user));
}

// Fetch linked transport booking (prioritize Delivered / active)
$bStmt = $pdo->prepare(
    "SELECT tb.*, du.full_name AS driver_name, d.vehicle_type, d.vehicle_registration
     FROM transport_bookings tb
     LEFT JOIN drivers d ON d.id = tb.driver_id
     LEFT JOIN users du ON du.id = d.user_id
     WHERE tb.transaction_id = ?
     ORDER BY FIELD(tb.status, 'Delivered', 'On the Way', 'Accepted', 'Requested', 'Cancelled'), tb.id DESC
     LIMIT 1"
);
$bStmt->execute([$txId]);
$booking = $bStmt->fetch();

$materialTotal = (float)$tx['total_amount'];
$transportTotal = ($booking && $booking['status'] !== 'Cancelled') ? (float)($booking['agreed_fare'] ?? $booking['proposed_fare']) : 0.0;
$grandTotal = $materialTotal + $transportTotal;

$pageTitle = 'Receipt ' . $tx['transaction_code'] . ' — BuildBack';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 24px 16px 48px;
      font-family: 'Inter', system-ui, sans-serif;
      background: #F4F6F8;
      color: #0F172A;
      line-height: 1.5;
    }
    .receipt-actions {
      max-width: 820px;
      margin: 0 auto 16px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 9px 16px;
      border-radius: 8px;
      border: 1px solid #D8E0E8;
      background: #FFFFFF;
      color: #0F172A;
      font-weight: 600;
      font-size: 0.88rem;
      text-decoration: none;
      cursor: pointer;
    }
    .btn-primary {
      background: #15803D;
      border-color: #15803D;
      color: #FFFFFF;
    }
    .receipt-sheet {
      max-width: 820px;
      margin: 0 auto;
      background: #FFFFFF;
      border: 1px solid #D8E0E8;
      border-radius: 14px;
      padding: 36px;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
    }
    .receipt-header {
      display: flex;
      justify-content: space-between;
      align-items: start;
      gap: 18px;
      flex-wrap: wrap;
      padding-bottom: 22px;
      border-bottom: 2px solid #0F172A;
    }
    .brand {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 1.5rem;
      font-weight: 800;
      color: #15803D;
      margin: 0;
    }
    .badge {
      display: inline-block;
      padding: 3px 10px;
      border-radius: 6px;
      font-size: 0.74rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }
    .badge-paid { background: #ECFDF5; color: #14532D; border: 1px solid #BBF7D0; }
    .badge-pending { background: #FFFBEB; color: #92400E; border: 1px solid #FDE68A; }
    .badge-unpaid { background: #FEF2F2; color: #991B1B; border: 1px solid #FECACA; }
    .grid-2 {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 18px;
      margin-top: 22px;
    }
    .info-box {
      background: #F8FAFC;
      border: 1px solid #E2E8F0;
      border-radius: 10px;
      padding: 14px 16px;
      font-size: 0.88rem;
    }
    .label {
      font-size: 0.7rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: #64748B;
      margin-bottom: 4px;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 22px;
      font-size: 0.9rem;
    }
    th, td {
      padding: 12px 10px;
      border-bottom: 1px solid #E2E8F0;
      text-align: left;
    }
    th {
      font-size: 0.74rem;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #475569;
      background: #F8FAFC;
    }
    .num { text-align: right; font-variant-numeric: tabular-nums; }
    .totals {
      margin-top: 18px;
      margin-left: auto;
      max-width: 320px;
      font-size: 0.92rem;
    }
    .totals-row {
      display: flex;
      justify-content: space-between;
      padding: 6px 0;
    }
    .totals-grand {
      border-top: 2px solid #0F172A;
      margin-top: 6px;
      padding-top: 10px;
      font-size: 1.15rem;
      font-weight: 800;
      color: #14532D;
    }
    .footer-note {
      margin-top: 28px;
      padding-top: 16px;
      border-top: 1px solid #E2E8F0;
      font-size: 0.78rem;
      color: #64748B;
      display: flex;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 10px;
    }
    @media print {
      body { background: #FFFFFF; padding: 0; }
      .receipt-actions { display: none !important; }
      .receipt-sheet { border: none; box-shadow: none; padding: 12px; max-width: 100%; }
    }
    @media (max-width: 600px) {
      .receipt-sheet { padding: 20px; }
      .grid-2 { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
  <div class="receipt-actions">
    <a href="<?= BASE_URL ?>/pages/order_flow.php?tx_id=<?= (int)$tx['id'] ?>" class="btn">&larr; Back to Order Flow</a>
    <div style="display:flex;gap:8px;">
      <button type="button" onclick="window.print()" class="btn btn-primary">Print / Save PDF Receipt</button>
    </div>
  </div>

  <div class="receipt-sheet">
    <div class="receipt-header">
      <div>
        <div class="brand">BuildBack</div>
        <div style="font-size:0.84rem;color:#475569;margin-top:2px;">AI-Powered Construction Material Reuse &amp; Resale</div>
      </div>
      <div style="text-align:right;">
        <div class="label">Transaction Receipt</div>
        <div style="font-size:1.25rem;font-weight:800;"><?= e($tx['transaction_code']) ?></div>
        <div style="font-size:0.82rem;color:#475569;">Date: <?= e(date('M j, Y · g:i A', strtotime($tx['created_at']))) ?></div>
      </div>
    </div>

    <div class="grid-2">
      <div class="info-box">
        <div class="label">Buyer Details</div>
        <strong><?= e($tx['buyer_name']) ?></strong><br>
        <?= e($tx['buyer_email']) ?><br>
        <?= !empty($tx['buyer_phone']) ? e($tx['buyer_phone']) . '<br>' : '' ?>
        <?= !empty($tx['buyer_city']) ? e($tx['buyer_city']) : '' ?>
      </div>
      <div class="info-box">
        <div class="label">Seller Details</div>
        <strong><?= e($tx['seller_name']) ?></strong><br>
        <?= e($tx['seller_email']) ?><br>
        <?= !empty($tx['seller_phone']) ? e($tx['seller_phone']) . '<br>' : '' ?>
        <?= !empty($tx['seller_city']) ? e($tx['seller_city']) : '' ?>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>Item Description</th>
          <th>Category / Condition</th>
          <th class="num">Qty</th>
          <th class="num">Unit Rate</th>
          <th class="num">Amount</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>
            <strong><?= e($tx['material_title']) ?></strong><br>
            <span style="font-size:0.78rem;color:#64748B;">Pickup: <?= e($tx['location_address'] . ', ' . $tx['city']) ?></span>
          </td>
          <td><?= e($tx['category_name'] ?? 'Material') ?> &bull; <?= e($tx['material_condition']) ?></td>
          <td class="num"><?= e(number_format((float)$tx['agreed_quantity'], 2)) ?> <?= e($tx['unit']) ?></td>
          <td class="num"><?= format_currency($tx['agreed_unit_price']) ?></td>
          <td class="num"><strong><?= format_currency($materialTotal) ?></strong></td>
        </tr>
        <?php if ($booking && $booking['status'] !== 'Cancelled'): ?>
          <tr>
            <td>
              <strong>Transport Delivery (<?= e($booking['booking_code']) ?>)</strong><br>
              <span style="font-size:0.78rem;color:#64748B;">
                Driver: <?= e($booking['driver_name'] ?: 'Open Request') ?>
                <?= !empty($booking['vehicle_type']) ? ' · ' . e($booking['vehicle_type']) . ' (' . e($booking['vehicle_registration']) . ')' : '' ?>
              </span>
            </td>
            <td>Delivery Status: <?= e($booking['status']) ?></td>
            <td class="num">1 Trip</td>
            <td class="num"><?= format_currency($transportTotal) ?></td>
            <td class="num"><strong><?= format_currency($transportTotal) ?></strong></td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>

    <div class="grid-2" style="margin-top:20px;align-items:start;">
      <div class="info-box">
        <div class="label">Material Payment Status</div>
        <?php $mPay = $tx['payment_status'] ?? 'unpaid'; ?>
        <span class="badge <?= $mPay === 'paid' ? 'badge-paid' : ($mPay === 'marked_paid' ? 'badge-pending' : 'badge-unpaid') ?>">
          <?= e(ucwords(str_replace('_', ' ', $mPay))) ?>
        </span>
        <div style="margin-top:6px;font-size:0.82rem;color:#334155;">
          Method: <strong><?= e($tx['payment_method'] ?? 'Cash') ?></strong><br>
          <?php if (!empty($tx['payment_reference'])): ?>Ref: <?= e($tx['payment_reference']) ?><br><?php endif; ?>
          <?php if (!empty($tx['paid_at'])): ?>Confirmed: <?= e($tx['paid_at']) ?><?php endif; ?>
        </div>

        <?php if ($booking && $booking['status'] !== 'Cancelled'): ?>
          <?php $dPay = $booking['payment_status'] ?? 'unpaid'; ?>
          <div style="margin-top:12px;padding-top:10px;border-top:1px solid #E2E8F0;">
            <div class="label">Driver Fare Payment</div>
            <span class="badge <?= $dPay === 'paid' ? 'badge-paid' : ($dPay === 'marked_paid' ? 'badge-pending' : 'badge-unpaid') ?>">
              <?= e(ucwords(str_replace('_', ' ', $dPay))) ?>
            </span>
            <span style="font-size:0.82rem;margin-left:6px;color:#334155;"><?= e($booking['payment_method'] ?? 'Cash') ?></span>
          </div>
        <?php endif; ?>
      </div>

      <div class="totals">
        <div class="totals-row"><span>Material Subtotal</span><strong><?= format_currency($materialTotal) ?></strong></div>
        <div class="totals-row"><span>Transport Fare</span><strong><?= format_currency($transportTotal) ?></strong></div>
        <div class="totals-row totals-grand"><span>Total Value</span><span><?= format_currency($grandTotal) ?></span></div>
        <div style="text-align:right;margin-top:6px;font-size:0.78rem;color:#64748B;">
          Order Status: <strong><?= e(ucwords(str_replace('_', ' ', $tx['status']))) ?></strong>
        </div>
      </div>
    </div>

    <div class="footer-note">
      <span>Generated by BuildBack &bull; Digital Order &amp; Payment Summary</span>
      <span>Thank you for supporting circular construction!</span>
    </div>
  </div>
</body>
</html>

