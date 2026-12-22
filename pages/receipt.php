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

if (($_GET['download'] ?? '') === 'pdf') {
    $pdfSanitize = static function (?string $txt): string {
        $s = (string)$txt;
        $s = str_replace(['₹', '•', '–', '—', '↔', '→', '✓', '×'], ['Rs. ', '-', '-', '-', '<->', '->', 'Yes', 'x'], $s);
        $s = preg_replace('/[^\x20-\x7E]/', ' ', $s);
        $s = preg_replace('/\s+/', ' ', trim($s));
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    };
    $pdfMoney = static function (float $amt): string {
        return 'Rs. ' . number_format($amt, 2);
    };

    $ops = [];
    $addLine = static function (string $font, int $size, int $x, int $y, string $text, array $rgb = [0.06, 0.09, 0.16]) use (&$ops, $pdfSanitize): void {
        $ops[] = sprintf("BT /%s %d Tf %.3F %.3F %.3F rg %d %d Td (%s) Tj ET", $font, $size, $rgb[0], $rgb[1], $rgb[2], $x, $y, $pdfSanitize($text));
    };
    $addRule = static function (int $x1, int $y, int $x2, float $w = 0.8, array $rgb = [0.85, 0.88, 0.91]) use (&$ops): void {
        $ops[] = sprintf("q %.2F w %.3F %.3F %.3F RG %d %d m %d %d l S Q", $w, $rgb[0], $rgb[1], $rgb[2], $x1, $y, $x2, $y);
    };
    $addBox = static function (int $x, int $y, int $w, int $h, array $fillRgb) use (&$ops): void {
        $ops[] = sprintf("q %.3F %.3F %.3F rg %d %d %d %d re f Q", $fillRgb[0], $fillRgb[1], $fillRgb[2], $x, $y, $w, $h);
    };

    // Header banner
    $addBox(42, 742, 511, 58, [0.925, 0.992, 0.961]);
    $addLine('F2', 20, 56, 774, 'BuildBack', [0.082, 0.502, 0.239]);
    $addLine('F1', 9, 56, 757, 'Construction Material Reuse & Resale - Deal Receipt', [0.278, 0.333, 0.412]);
    $addLine('F2', 13, 385, 775, $tx['transaction_code'], [0.06, 0.09, 0.16]);
    $addLine('F1', 9, 385, 759, 'Date: ' . date('M j, Y g:i A', strtotime($tx['created_at'])), [0.278, 0.333, 0.412]);
    $addRule(42, 736, 553, 1.5, [0.082, 0.502, 0.239]);

    // Buyer & Seller blocks
    $addBox(42, 636, 248, 86, [0.973, 0.980, 0.988]);
    $addBox(305, 636, 248, 86, [0.973, 0.980, 0.988]);
    $addLine('F2', 8, 54, 706, 'BUYER DETAILS', [0.392, 0.455, 0.545]);
    $addLine('F2', 10, 54, 690, mb_substr($tx['buyer_name'], 0, 38));
    $addLine('F1', 9, 54, 675, mb_substr($tx['buyer_email'], 0, 42), [0.278, 0.333, 0.412]);
    $addLine('F1', 9, 54, 661, trim(($tx['buyer_phone'] ?? '') . ' ' . ($tx['buyer_city'] ?? '')), [0.278, 0.333, 0.412]);

    $addLine('F2', 8, 317, 706, 'SELLER DETAILS', [0.392, 0.455, 0.545]);
    $addLine('F2', 10, 317, 690, mb_substr($tx['seller_name'], 0, 38));
    $addLine('F1', 9, 317, 675, mb_substr($tx['seller_email'], 0, 42), [0.278, 0.333, 0.412]);
    $addLine('F1', 9, 317, 661, trim(($tx['seller_phone'] ?? '') . ' ' . ($tx['seller_city'] ?? '')), [0.278, 0.333, 0.412]);

    // Itemized Deal Table
    $addBox(42, 594, 511, 24, [0.945, 0.961, 0.976]);
    $addLine('F2', 8, 52, 603, 'ITEM DESCRIPTION', [0.278, 0.333, 0.412]);
    $addLine('F2', 8, 285, 603, 'QTY', [0.278, 0.333, 0.412]);
    $addLine('F2', 8, 370, 603, 'UNIT RATE', [0.278, 0.333, 0.412]);
    $addLine('F2', 8, 468, 603, 'AMOUNT', [0.278, 0.333, 0.412]);

    $y = 574;
    $addLine('F2', 10, 52, $y, mb_substr($tx['material_title'], 0, 40));
    $addLine('F1', 9, 285, $y, number_format((float)$tx['agreed_quantity'], 2) . ' ' . $tx['unit']);
    $addLine('F1', 9, 370, $y, $pdfMoney((float)$tx['agreed_unit_price']));
    $addLine('F2', 10, 468, $y, $pdfMoney($materialTotal));
    $y -= 15;
    $addLine('F1', 8, 52, $y, ($tx['category_name'] ?? 'Material') . ' • ' . $tx['material_condition'] . ' • Pickup: ' . mb_substr($tx['location_address'] . ', ' . $tx['city'], 0, 45), [0.392, 0.455, 0.545]);
    $y -= 12;
    $addRule(42, $y, 553);

    if ($booking && $booking['status'] !== 'Cancelled') {
        $y -= 20;
        $addLine('F2', 10, 52, $y, 'Transport (' . $booking['booking_code'] . ') - ' . $booking['status']);
        $addLine('F1', 9, 285, $y, '1 Trip');
        $addLine('F1', 9, 370, $y, $pdfMoney($transportTotal));
        $addLine('F2', 10, 468, $y, $pdfMoney($transportTotal));
        $y -= 15;
        $drvDesc = 'Driver: ' . ($booking['driver_name'] ?: 'Open Request') . (!empty($booking['vehicle_type']) ? ' (' . $booking['vehicle_type'] . ' ' . $booking['vehicle_registration'] . ')' : '');
        $addLine('F1', 8, 52, $y, mb_substr($drvDesc, 0, 72), [0.392, 0.455, 0.545]);
        $y -= 12;
        $addRule(42, $y, 553);
    }

    // Payment & Totals Section
    $y -= 30;
    $mPay = ucwords(str_replace('_', ' ', $tx['payment_status'] ?? 'unpaid'));
    $addBox(42, $y - 78, 265, 92, [0.973, 0.980, 0.988]);
    $addLine('F2', 8, 54, $y, 'PAYMENT SUMMARY', [0.392, 0.455, 0.545]);
    $addLine('F2', 10, 54, $y - 16, 'Material Payment: ' . $mPay . ' (' . ($tx['payment_method'] ?? 'Cash') . ')');
    $addLine('F1', 8, 54, $y - 31, !empty($tx['payment_reference']) ? ('Reference / UTR: ' . mb_substr($tx['payment_reference'], 0, 36)) : 'Reference: N/A', [0.278, 0.333, 0.412]);
    $addLine('F1', 8, 54, $y - 45, !empty($tx['paid_at']) ? ('Confirmed At: ' . $tx['paid_at']) : 'Confirmed At: Pending', [0.278, 0.333, 0.412]);
    if ($booking && $booking['status'] !== 'Cancelled') {
        $dPay = ucwords(str_replace('_', ' ', $booking['payment_status'] ?? 'unpaid'));
        $addLine('F1', 8, 54, $y - 60, 'Driver Fare: ' . $dPay . ' (' . ($booking['payment_method'] ?? 'Cash') . ')', [0.278, 0.333, 0.412]);
    }

    $addLine('F1', 10, 330, $y - 10, 'Material Subtotal:', [0.278, 0.333, 0.412]);
    $addLine('F2', 10, 462, $y - 10, $pdfMoney($materialTotal));
    $addLine('F1', 10, 330, $y - 28, 'Transport Fare:', [0.278, 0.333, 0.412]);
    $addLine('F2', 10, 462, $y - 28, $pdfMoney($transportTotal));
    $addRule(330, $y - 39, 553, 1.4, [0.06, 0.09, 0.16]);
    $addLine('F2', 12, 330, $y - 57, 'Grand Total:', [0.082, 0.502, 0.239]);
    $addLine('F2', 12, 462, $y - 57, $pdfMoney($grandTotal), [0.082, 0.502, 0.239]);
    $addLine('F1', 9, 330, $y - 74, 'Order Status: ' . ucwords(str_replace('_', ' ', $tx['status'])), [0.392, 0.455, 0.545]);

    // Footer
    $addRule(42, 74, 553);
    $addLine('F1', 8, 42, 58, 'Generated by BuildBack • Digital Deal & Payment Receipt • Circular Construction Marketplace', [0.392, 0.455, 0.545]);

    $stream = implode("\n", $ops);
    $objs = [
        1 => "<< /Type /Catalog /Pages 2 0 R >>",
        2 => "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>",
        4 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
        5 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>",
        6 => "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream",
    ];

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objs as $num => $body) {
        $offsets[$num] = strlen($pdf);
        $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= count($objs); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

    $filename = 'BuildBack_Deal_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $tx['transaction_code']) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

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
      <a href="<?= BASE_URL ?>/pages/receipt.php?tx_id=<?= (int)$tx['id'] ?>&amp;download=pdf" class="btn btn-primary">Download PDF &darr;</a>
      <button type="button" onclick="window.print()" class="btn">Print Receipt</button>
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

