<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$preDriverId = (int)($_GET['driver_id'] ?? 0);
$preMaterialId = (int)($_GET['material_id'] ?? 0);
$preTxId = (int)($_GET['transaction_id'] ?? 0);

$preMaterial = null;
if ($preMaterialId > 0) {
    $ms = $pdo->prepare('SELECT * FROM materials WHERE id = ? LIMIT 1');
    $ms->execute([$preMaterialId]);
    $preMaterial = $ms->fetch();
}

// Fetch user's unlinked confirmed orders so bookings never orphan (Feature #4)
$unlinkedOrdersStmt = $pdo->prepare(
    "SELECT t.id, t.transaction_code, t.material_id, t.agreed_quantity, m.title, m.unit,
            m.location_address, m.city, m.latitude, m.longitude
     FROM transactions t
     INNER JOIN materials m ON m.id = t.material_id
     WHERE (t.buyer_id = ? OR t.seller_id = ?)
       AND t.status = 'confirmed'
       AND NOT EXISTS (
         SELECT 1 FROM transport_bookings tb
         WHERE tb.transaction_id = t.id AND tb.status IN ('Requested','Accepted','On the Way','Delivered')
       )
     ORDER BY t.created_at DESC"
);
$unlinkedOrdersStmt->execute([$uid, $uid]);
$unlinkedOrders = $unlinkedOrdersStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $driverId = ($_POST['driver_id'] ?? '') !== '' ? (int)$_POST['driver_id'] : null;
    $matId = ($_POST['material_id'] ?? '') !== '' ? (int)$_POST['material_id'] : null;
    $txId = ($_POST['transaction_id'] ?? '') !== '' ? (int)$_POST['transaction_id'] : null;
    $pickup = trim($_POST['pickup_address'] ?? '');
    $delivery = trim($_POST['delivery_address'] ?? '');
    $pLat = ($_POST['pickup_lat'] ?? '') !== '' ? (float)$_POST['pickup_lat'] : null;
    $pLng = ($_POST['pickup_lng'] ?? '') !== '' ? (float)$_POST['pickup_lng'] : null;
    $dLat = ($_POST['delivery_lat'] ?? '') !== '' ? (float)$_POST['delivery_lat'] : null;
    $dLng = ($_POST['delivery_lng'] ?? '') !== '' ? (float)$_POST['delivery_lng'] : null;
    $summary = trim($_POST['material_summary'] ?? '');
    $weight = trim($_POST['estimated_weight'] ?? '');
    $date = $_POST['expected_delivery_date'] ?? date('Y-m-d', strtotime('+2 days'));
    $fare = (float)($_POST['proposed_fare'] ?? 0);

    if ($pickup === '' || $delivery === '' || $summary === '' || $fare <= 0) {
        set_flash('error', 'Please fill pickup, delivery, material details, and proposed fare.');
        redirect(BASE_URL . '/transport/book.php');
    }

    // Generate 4-digit delivery handover OTP stored in driver_notes JSON (Feature #2)
    $deliveryOtp = (string)random_int(1000, 9999);
    $notesJson = json_encode(['delivery_otp' => $deliveryOtp]);

    $code = 'TR-BB-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $stmt = $pdo->prepare(
        "INSERT INTO transport_bookings (booking_code, transaction_id, material_id, requester_id, driver_id, pickup_address, pickup_lat, pickup_lng, delivery_address, delivery_lat, delivery_lng, material_summary, estimated_weight, expected_delivery_date, proposed_fare, status, driver_notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Requested', ?)"
    );
    $stmt->execute([$code, $txId, $matId, $uid, $driverId, $pickup, $pLat, $pLng, $delivery, $dLat, $dLng, $summary, $weight ?: null, $date, $fare, $notesJson]);
    $bookingId = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO transport_offers (booking_id, offered_by, offered_role, fare_amount, message) VALUES (?, ?, 'requester', ?, 'Initial proposed transport fare')")
        ->execute([$bookingId, $uid, $fare]);
    $initialOfferId = (int)$pdo->lastInsertId();

    if ($driverId) {
        $drvUserId = (int)$pdo->query("SELECT user_id FROM drivers WHERE id = {$driverId}")->fetchColumn();
        if ($drvUserId) {
            $summaryData = build_booking_chat_summary($bookingId);
            if ($summaryData) {
                post_transport_chat_event($bookingId, $uid, $drvUserId, $uid, 'system', $summaryData['summary_text'], null, false);
            }
            post_transport_chat_event(
                $bookingId,
                $uid,
                $drvUserId,
                $uid,
                'offer',
                'Proposed Transport Fare: ' . format_currency($fare) . ' — Initial proposed transport fare',
                $initialOfferId,
                false
            );
            create_notification($drvUserId, 'transport_request', 'New Transport Booking Request', $user['full_name'] . ' requested transport (' . $code . ') for ' . format_currency($fare), BASE_URL . '/transport/view.php?id=' . $bookingId);
        }
    }

    set_flash('success', 'Transport booking ' . $code . ' created! Your delivery handover OTP is visible on the tracking page.');
    redirect(BASE_URL . '/transport/view.php?id=' . $bookingId);
}

$drivers = $pdo->query("SELECT d.id, d.vehicle_type, d.vehicle_capacity, d.base_rate, d.availability_status, u.full_name, u.city FROM drivers d INNER JOIN users u ON u.id = d.user_id ORDER BY d.availability_status='Available' DESC")->fetchAll();

$myBookings = $pdo->prepare(
    "SELECT tb.*, u.full_name AS driver_name, d.vehicle_type,
            (SELECT COUNT(*) FROM conversations c
             INNER JOIN messages m ON m.conversation_id = c.id
             WHERE c.conversation_type = 'transport' AND c.booking_id = tb.id
               AND c.buyer_id = {$uid} AND m.sender_id != {$uid} AND m.is_read = 0) AS unread_msgs
     FROM transport_bookings tb
     LEFT JOIN drivers d ON d.id = tb.driver_id
     LEFT JOIN users u ON u.id = d.user_id
     WHERE tb.requester_id = ?
     ORDER BY tb.created_at DESC"
);
$myBookings->execute([$uid]);
$bookingsList = $myBookings->fetchAll();

$pageTitle = 'Book Construction Transport — BuildBack';
$sidebarActive = 'transport_book';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:22px;">
    <div class="bb-card bb-card-body" style="padding:28px;">
      <span class="eyebrow">Logistics &amp; Delivery</span>
      <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 6px;">Book Material Transportation</h1>
      <p style="color:var(--bb-muted);margin:0 0 20px;">Link a confirmed order, estimate a fair distance-based fare, and get a secure 4-digit handover OTP.</p>

      <form method="post" id="bookTransportForm">
        <?= csrf_field() ?>
        <input type="hidden" name="material_id" id="btMatId" value="<?= $preMaterialId ?: '' ?>">
        <input type="hidden" name="transaction_id" id="btTxId" value="<?= $preTxId ?: '' ?>">
        <input type="hidden" name="pickup_lat" id="btPickupLat" value="<?= e($preMaterial['latitude'] ?? '') ?>">
        <input type="hidden" name="pickup_lng" id="btPickupLng" value="<?= e($preMaterial['longitude'] ?? '') ?>">
        <input type="hidden" name="delivery_lat" id="btDelivLat" value="<?= e($user['latitude'] ?? '') ?>">
        <input type="hidden" name="delivery_lng" id="btDelivLng" value="<?= e($user['longitude'] ?? '') ?>">

        <?php if (!empty($unlinkedOrders)): ?>
          <div style="margin-bottom:18px;padding:14px;background:var(--bb-green-soft);border:1px solid var(--bb-green);border-radius:12px;">
            <label class="form-label" style="color:var(--bb-green-text);">Link Active Order (Recommended — auto-completes order on delivery)</label>
            <select id="linkOrderSelect" class="form-select" onchange="applyLinkedOrder(this)">
              <option value="">-- Select a confirmed order to auto-fill --</option>
              <?php foreach ($unlinkedOrders as $uo): ?>
                <option value="<?= (int)$uo['id'] ?>"
                        data-mat-id="<?= (int)$uo['material_id'] ?>"
                        data-pickup="<?= e($uo['location_address'] . ', ' . $uo['city']) ?>"
                        data-summary="<?= e($uo['title'] . ' (' . $uo['agreed_quantity'] . ' ' . $uo['unit'] . ')') ?>"
                        data-lat="<?= e($uo['latitude'] ?? '') ?>"
                        data-lng="<?= e($uo['longitude'] ?? '') ?>"
                        <?= $preTxId === (int)$uo['id'] ? 'selected' : '' ?>>
                  <?= e($uo['transaction_code']) ?> &mdash; <?= e($uo['title']) ?> (<?= e($uo['city']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>

        <div class="bb-grid bb-grid-2" style="gap:14px;">
          <div class="form-group">
            <label class="form-label">Select Driver (or leave open to any driver)</label>
            <select name="driver_id" id="btDriverSelect" class="form-select" onchange="updateFareEstimate()">
              <option value="" data-rate="900" data-type="Mini Truck">Open Request (Any Available Driver)</option>
              <?php foreach ($drivers as $d): ?>
                <option value="<?= (int)$d['id'] ?>"
                        data-rate="<?= e($d['base_rate'] ?? 900) ?>"
                        data-type="<?= e($d['vehicle_type']) ?>"
                        <?= $preDriverId === (int)$d['id'] ? 'selected' : '' ?>>
                  <?= e($d['full_name']) ?> &mdash; <?= e($d['vehicle_type']) ?> (<?= e($d['vehicle_capacity']) ?>, <?= e($d['city']) ?>) [<?= e($d['availability_status']) ?>]
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Expected Delivery Date</label>
            <input type="date" name="expected_delivery_date" class="form-control" required value="<?= date('Y-m-d', strtotime('+2 days')) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Pickup Location *</label>
            <input type="text" name="pickup_address" id="btPickupAddr" class="form-control" required value="<?= e($preMaterial ? ($preMaterial['location_address'] . ', ' . $preMaterial['city']) : '') ?>" placeholder="Site / warehouse pickup address" oninput="updateFareEstimate()">
          </div>
          <div class="form-group">
            <label class="form-label">Delivery Location *</label>
            <input type="text" name="delivery_address" id="btDelivAddr" class="form-control" required value="<?= e($user['address'] ? ($user['address'] . ', ' . $user['city']) : '') ?>" placeholder="Destination construction site" oninput="updateFareEstimate()">
          </div>
          <div class="form-group">
            <label class="form-label">Material Details *</label>
            <input type="text" name="material_summary" id="btSummary" class="form-control" required value="<?= e($preMaterial ? ($preMaterial['title'] . ' (' . $preMaterial['available_stock'] . ' ' . $preMaterial['unit'] . ')') : '') ?>" placeholder="e.g., 2000 Bricks + 40 Cement Bags">
          </div>
          <div class="form-group">
            <label class="form-label">Estimated Weight (Tons)</label>
            <input type="number" step="0.1" min="0.1" name="estimated_weight" id="btWeight" class="form-control" value="1.5" placeholder="e.g., 2.5" oninput="updateFareEstimate()">
          </div>
        </div>

        <!-- Smart Distance-Based Fare Estimator Box (Feature #7) -->
        <div class="bb-sand-box" style="padding:14px 16px;margin:10px 0 16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
          <div>
            <span class="eyebrow">Smart Fare Estimator</span>
            <div id="fareEstText" style="font-weight:700;font-size:1.05rem;margin-top:2px;">Calculating estimate...</div>
            <div id="fareEstMeta" style="font-size:0.78rem;color:var(--bb-muted);">Based on driver base rate, vehicle type, weight, and pickup-to-delivery distance.</div>
          </div>
          <button type="button" class="btn btn-secondary btn-sm" onclick="applyEstimatedFare()">Use Suggested Fare</button>
        </div>

        <div class="form-group" style="max-width:260px;">
          <label class="form-label">Proposed Transport Fare (₹) *</label>
          <input type="number" step="0.01" min="1" name="proposed_fare" id="btProposedFare" class="form-control" required value="1200">
        </div>

        <button type="submit" class="btn btn-primary btn-lg">Submit Transport Request &rarr;</button>
      </form>
    </div>

    <div class="bb-card bb-card-body">
      <h2 style="margin-top:0;font-size:1.2rem;">My Transport Bookings</h2>
      <?php if (empty($bookingsList)): ?>
        <p style="color:var(--bb-muted);margin:0;">No transport bookings submitted yet.</p>
      <?php else: ?>
        <div class="bb-table-wrap">
          <table class="bb-table">
            <thead><tr><th>Code</th><th>Material</th><th>Driver</th><th>Fare</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
              <?php foreach ($bookingsList as $b): ?>
                <tr>
                  <td><strong><?= e($b['booking_code']) ?></strong></td>
                  <td><?= e($b['material_summary']) ?><div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($b['pickup_address']) ?> &rarr; <?= e($b['delivery_address']) ?></div></td>
                  <td><?= e($b['driver_name'] ? ($b['driver_name'] . ' (' . $b['vehicle_type'] . ')') : 'Open Request') ?></td>
                  <td><strong><?= format_currency($b['agreed_fare'] ?? $b['proposed_fare']) ?></strong></td>
                  <td><span class="badge <?= status_badge_class($b['status']) ?>"><?= e($b['status']) ?></span></td>
                  <td>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                      <?php if (!empty($b['driver_id'])): ?>
                        <a href="<?= BASE_URL ?>/chat/start.php?booking_id=<?= (int)$b['id'] ?>" class="btn btn-primary btn-sm">
                          Message Driver<?= (int)($b['unread_msgs'] ?? 0) > 0 ? ' (' . (int)$b['unread_msgs'] . ')' : '' ?>
                        </a>
                      <?php endif; ?>
                      <a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$b['id'] ?>" class="btn btn-secondary btn-sm">Track &amp; Negotiate</a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>

<script>
const VEH_MULT = { 'Lorry': 1.5, 'Tipper': 1.4, 'Mini Truck': 1.1, 'Tractor': 1.2, 'Pickup Van': 1.0, 'Other': 1.15 };
let lastSuggestedFare = 1200;

function haversineKm(lat1, lon1, lat2, lon2) {
  const R = 6371;
  const dLat = (lat2 - lat1) * Math.PI / 180;
  const dLon = (lon2 - lon1) * Math.PI / 180;
  const a = Math.sin(dLat/2)**2 + Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dLon/2)**2;
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function updateFareEstimate() {
  const sel = document.getElementById('btDriverSelect');
  const opt = sel.options[sel.selectedIndex];
  const baseRate = parseFloat(opt?.dataset.rate) || 900;
  const vType = opt?.dataset.type || 'Mini Truck';
  const mult = VEH_MULT[vType] || 1.1;
  const weight = Math.max(0.5, parseFloat(document.getElementById('btWeight').value) || 1.5);

  const pLat = parseFloat(document.getElementById('btPickupLat').value);
  const pLng = parseFloat(document.getElementById('btPickupLng').value);
  const dLat = parseFloat(document.getElementById('btDelivLat').value);
  const dLng = parseFloat(document.getElementById('btDelivLng').value);

  let distKm = 12;
  let distNote = 'Est. local trip (~12 km)';
  if (!isNaN(pLat) && !isNaN(pLng) && !isNaN(dLat) && !isNaN(dLng)) {
    const raw = haversineKm(pLat, pLng, dLat, dLng);
    distKm = Math.max(3, Math.min(800, raw * 1.25));
    distNote = `Approx. ${distKm.toFixed(1)} km road distance`;
  }

  const mid = Math.round((baseRate * mult) + (distKm * 28 * mult) + (weight * 120));
  const minF = Math.max(300, Math.round(mid * 0.88 / 50) * 50);
  const maxF = Math.round(mid * 1.15 / 50) * 50;
  lastSuggestedFare = Math.round(mid / 50) * 50;

  document.getElementById('fareEstText').textContent = `₹${minF.toLocaleString()} – ₹${maxF.toLocaleString()} (Suggested: ₹${lastSuggestedFare.toLocaleString()})`;
  document.getElementById('fareEstMeta').textContent = `${distNote} · ${vType} · ${weight} Tons`;
}

function applyEstimatedFare() {
  document.getElementById('btProposedFare').value = lastSuggestedFare;
  showToast(`Suggested fare ₹${lastSuggestedFare.toLocaleString()} applied.`, 'success');
}

function applyLinkedOrder(sel) {
  const opt = sel.options[sel.selectedIndex];
  if (!opt || !opt.value) return;
  document.getElementById('btTxId').value = opt.value;
  document.getElementById('btMatId').value = opt.dataset.matId || '';
  document.getElementById('btPickupAddr').value = opt.dataset.pickup || '';
  document.getElementById('btSummary').value = opt.dataset.summary || '';
  document.getElementById('btPickupLat').value = opt.dataset.lat || '';
  document.getElementById('btPickupLng').value = opt.dataset.lng || '';
  updateFareEstimate();
  showToast('Order linked and pickup details filled!', 'success');
}

document.addEventListener('DOMContentLoaded', updateFareEstimate);
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
