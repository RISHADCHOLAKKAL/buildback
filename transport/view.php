<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$id = (int)($_GET['id'] ?? 0);

// Handle Driver Rating submission after delivery
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'rate_driver') {
    require_csrf();
    $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $comment = trim($_POST['comment'] ?? '');

    $bCheck = $pdo->prepare("SELECT tb.*, d.user_id AS drv_uid FROM transport_bookings tb INNER JOIN drivers d ON d.id = tb.driver_id WHERE tb.id = ? AND tb.requester_id = ? AND tb.status = 'Delivered' LIMIT 1");
    $bCheck->execute([$id, $uid]);
    $bk = $bCheck->fetch();
    if ($bk) {
        $dup = $pdo->prepare("SELECT id FROM reviews WHERE reviewer_id=? AND booking_id=? AND review_type='driver' LIMIT 1");
        $dup->execute([$uid, $id]);
        if (!$dup->fetch()) {
            $pdo->prepare("INSERT INTO reviews (reviewer_id, target_user_id, review_type, booking_id, rating, comment) VALUES (?, ?, 'driver', ?, ?, ?)")
                ->execute([$uid, (int)$bk['drv_uid'], $id, $rating, $comment]);
            $avg = (float)$pdo->query("SELECT COALESCE(AVG(rating),0) FROM reviews WHERE target_user_id = " . (int)$bk['drv_uid'] . " AND review_type='driver'")->fetchColumn();
            $pdo->prepare('UPDATE drivers SET rating_avg = ? WHERE id = ?')->execute([round($avg, 2), (int)$bk['driver_id']]);
            set_flash('success', 'Driver review submitted!');
        }
    }
    redirect(BASE_URL . '/transport/view.php?id=' . $id);
}

$stmt = $pdo->prepare(
    "SELECT tb.*, req.full_name AS requester_name, req.phone AS requester_phone,
            d.user_id AS driver_user_id, d.vehicle_type, d.vehicle_registration, d.vehicle_capacity,
            du.full_name AS driver_name, du.phone AS driver_phone
     FROM transport_bookings tb
     INNER JOIN users req ON req.id = tb.requester_id
     LEFT JOIN drivers d ON d.id = tb.driver_id
     LEFT JOIN users du ON du.id = d.user_id
     WHERE tb.id = ? LIMIT 1"
);
$stmt->execute([$id]);
$booking = $stmt->fetch();

if (!$booking) {
    set_flash('error', 'Transport booking not found.');
    redirect(BASE_URL . '/transport/book.php');
}

$offersStmt = $pdo->prepare(
    "SELECT o.*, u.full_name FROM transport_offers o INNER JOIN users u ON u.id = o.offered_by WHERE o.booking_id = ? ORDER BY o.created_at DESC"
);
$offersStmt->execute([$id]);
$fareOffers = $offersStmt->fetchAll();

$isDriverUser = ($user['role'] === 'driver');
$isAssignedDriver = ($booking['driver_user_id'] && (int)$booking['driver_user_id'] === $uid);
$isRequester = ((int)$booking['requester_id'] === $uid);

$alreadyRated = (bool)$pdo->query("SELECT COUNT(*) FROM reviews WHERE reviewer_id = {$uid} AND booking_id = {$id} AND review_type = 'driver'")->fetchColumn();

$pageTitle = 'Booking ' . $booking['booking_code'] . ' — BuildBack';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:20px;">
    <div class="bb-surface-frame bb-card-body" style="padding:26px;">
      <div style="display:flex;justify-content:space-between;align-items:start;flex-wrap:wrap;gap:12px;">
        <div>
          <span class="eyebrow">Booking Tracking</span>
          <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 4px;"><?= e($booking['booking_code']) ?></h1>
          <span class="badge <?= status_badge_class($booking['status']) ?>"><?= e($booking['status']) ?></span>
        </div>
        <div style="text-align:right;">
          <div class="eyebrow"><?= $booking['agreed_fare'] ? 'Agreed Fare' : 'Proposed Fare' ?></div>
          <div style="font-size:1.75rem;font-weight:700;color:var(--bb-green-text);"><?= format_currency($booking['agreed_fare'] ?? $booking['proposed_fare']) ?></div>
        </div>
      </div>

      <div class="bb-grid bb-grid-2" style="margin-top:20px;padding-top:18px;border-top:1px solid var(--bb-border);">
        <div>
          <div class="eyebrow">Pickup Location</div>
          <p style="margin:4px 0 12px;font-weight:600;"><?= e($booking['pickup_address']) ?></p>
          <div class="eyebrow">Delivery Location</div>
          <p style="margin:4px 0 0;font-weight:600;"><?= e($booking['delivery_address']) ?></p>
        </div>
        <div>
          <div class="eyebrow">Cargo Summary</div>
          <p style="margin:4px 0 12px;font-weight:600;"><?= e($booking['material_summary']) ?> <?= $booking['estimated_weight'] ? '(' . e($booking['estimated_weight']) . ')' : '' ?></p>
          <div class="eyebrow">Expected Delivery Date</div>
          <p style="margin:4px 0 0;font-weight:600;"><?= e($booking['expected_delivery_date']) ?></p>
        </div>
      </div>

      <div style="margin-top:18px;padding-top:16px;border-top:1px solid var(--bb-border);display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
        <?php if ($isDriverUser && in_array($booking['status'], ['Requested', 'Accepted', 'On the Way'], true)): ?>
          <?php if ($booking['status'] === 'Requested'): ?>
            <button type="button" class="btn btn-primary btn-sm" onclick="updateBookingStatus('Accepted')">Accept Booking</button>
          <?php endif; ?>
          <?php if ($isAssignedDriver && $booking['status'] === 'Accepted'): ?>
            <button type="button" class="btn btn-primary btn-sm" onclick="updateBookingStatus('On the Way')">Mark On the Way</button>
          <?php endif; ?>
          <?php if ($isAssignedDriver && $booking['status'] === 'On the Way'): ?>
            <button type="button" class="btn btn-primary btn-sm" onclick="updateBookingStatus('Delivered')">Mark Delivered</button>
          <?php endif; ?>
        <?php endif; ?>
        <?php if (($isRequester || $isAssignedDriver) && in_array($booking['status'], ['Requested', 'Accepted'], true)): ?>
          <button type="button" class="btn btn-ghost btn-sm" style="color:#DC2626;" onclick="updateBookingStatus('Cancelled')">Cancel Booking</button>
        <?php endif; ?>
      </div>
    </div>

    <!-- Fare Negotiation -->
    <div class="bb-card bb-card-body">
      <h2 style="margin-top:0;font-size:1.2rem;">Transportation Fare Negotiation</h2>
      <?php if (in_array($booking['status'], ['Requested', 'Accepted'], true) && ($isRequester || $isDriverUser)): ?>
        <form onsubmit="submitFareOffer(event)" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:18px;">
          <div>
            <label class="form-label">Proposed Fare (₹)</label>
            <input type="number" step="0.01" id="fareAmountInput" class="form-control" required style="width:150px;" value="<?= e($booking['agreed_fare'] ?? $booking['proposed_fare']) ?>">
          </div>
          <div style="flex:1;min-width:200px;">
            <label class="form-label">Message / Notes</label>
            <input type="text" id="fareMsgInput" class="form-control" placeholder="Loading charges, toll notes, timing...">
          </div>
          <button type="submit" class="btn btn-terracotta">Send Fare Offer</button>
        </form>
      <?php endif; ?>

      <div style="display:flex;flex-direction:column;gap:10px;">
        <?php foreach ($fareOffers as $fo): ?>
          <div style="padding:12px 14px;border:1px solid var(--bb-border);border-radius:12px;display:flex;justify-content:space-between;align-items:center;gap:12px;">
            <div>
              <strong><?= e($fo['full_name']) ?></strong> <span class="badge badge-neutral"><?= e(ucfirst($fo['offered_role'])) ?></span>
              <span style="margin-left:8px;font-weight:700;color:var(--bb-green-text);"><?= format_currency($fo['fare_amount']) ?></span>
              <?php if ($fo['message']): ?><div style="font-size:0.84rem;color:var(--bb-muted);margin-top:4px;"><?= e($fo['message']) ?></div><?php endif; ?>
            </div>
            <div style="display:flex;gap:8px;align-items:center;">
              <span class="badge <?= status_badge_class($fo['status']) ?>"><?= e(ucfirst($fo['status'])) ?></span>
              <?php if ((int)$fo['offered_by'] !== $uid && $fo['status'] === 'pending' && in_array($booking['status'], ['Requested', 'Accepted'], true)): ?>
                <button type="button" class="btn btn-primary btn-sm" onclick="acceptFareOffer(<?= (int)$fo['id'] ?>)">Accept Fare</button>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if ($isRequester && $booking['status'] === 'Delivered' && $booking['driver_id'] && !$alreadyRated): ?>
      <div class="bb-sand-box" style="padding:20px;">
        <h3 style="margin-top:0;">Rate Your Driver (<?= e($booking['driver_name']) ?>)</h3>
        <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="rate_driver">
          <select name="rating" class="form-select" style="width:auto;">
            <option value="5">5 ★ Excellent</option>
            <option value="4">4 ★ Good</option>
            <option value="3">3 ★ Average</option>
            <option value="2">2 ★ Poor</option>
            <option value="1">1 ★ Bad</option>
          </select>
          <input type="text" name="comment" class="form-control" style="flex:1;min-width:220px;" placeholder="Write feedback on timeliness and care...">
          <button type="submit" class="btn btn-primary">Submit Driver Review</button>
        </form>
      </div>
    <?php endif; ?>
  </main>
</div>

<script>
const BOOKING_ID = <?= $id ?>;

async function submitFareOffer(e) {
  e.preventDefault();
  const fd = new FormData();
  fd.append('action', 'send_fare_offer');
  fd.append('booking_id', BOOKING_ID);
  fd.append('fare_amount', document.getElementById('fareAmountInput').value);
  fd.append('message', document.getElementById('fareMsgInput').value);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    location.reload();
  } catch (err) { showToast(err.message, 'error'); }
}

async function acceptFareOffer(offerId) {
  const fd = new FormData();
  fd.append('action', 'accept_fare_offer');
  fd.append('booking_id', BOOKING_ID);
  fd.append('offer_id', offerId);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    location.reload();
  } catch (err) { showToast(err.message, 'error'); }
}

async function updateBookingStatus(status) {
  const fd = new FormData();
  fd.append('action', 'update_booking_status');
  fd.append('booking_id', BOOKING_ID);
  fd.append('status', status);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    location.reload();
  } catch (err) { showToast(err.message, 'error'); }
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

