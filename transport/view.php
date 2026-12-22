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
$myDriverId = 0;
if ($isDriverUser) {
    $myDrvStmt = $pdo->prepare('SELECT id FROM drivers WHERE user_id = ? LIMIT 1');
    $myDrvStmt->execute([$uid]);
    $myDriverId = (int)($myDrvStmt->fetchColumn() ?: 0);
}
$isAssignedDriver = ($booking['driver_user_id'] && (int)$booking['driver_user_id'] === $uid);
$isRequester = ((int)$booking['requester_id'] === $uid);

$isLinkedParty = false;
$isTxBuyer = false;
if (!empty($booking['transaction_id'])) {
    $txP = $pdo->prepare('SELECT buyer_id, seller_id FROM transactions WHERE id = ? LIMIT 1');
    $txP->execute([(int)$booking['transaction_id']]);
    $txRow = $txP->fetch();
    if ($txRow) {
        $isTxBuyer = ((int)$txRow['buyer_id'] === $uid);
        $isLinkedParty = ($isTxBuyer || (int)$txRow['seller_id'] === $uid);
    }
}
$isOpenRequestDriver = ($myDriverId > 0 && empty($booking['driver_id']) && $booking['status'] === 'Requested');
$canMessageBooking = ($isAssignedDriver || $isOpenRequestDriver)
    ? ((int)$booking['requester_id'] !== $uid)
    : (($isRequester || $isLinkedParty) && !empty($booking['driver_user_id']) && (int)$booking['driver_user_id'] !== $uid);

$bookingChatConvId = 0;
$bookingChatUnread = 0;
$bookingChatMessages = [];
if ($canMessageBooking || $user['role'] === 'admin') {
    if ($user['role'] === 'admin') {
        $cmStmt = $pdo->prepare(
            "SELECT m.*, u.full_name, IF(m.sender_id = c.seller_id, 'driver', 'requester') AS sender_role
             FROM messages m
             INNER JOIN conversations c ON c.id = m.conversation_id
             INNER JOIN users u ON u.id = m.sender_id
             WHERE c.conversation_type = 'transport' AND c.booking_id = ?
             ORDER BY m.id ASC"
        );
        $cmStmt->execute([$id]);
        $bookingChatMessages = $cmStmt->fetchAll();
    } else {
        $targetRequesterId = ($isAssignedDriver || $isOpenRequestDriver) ? (int)$booking['requester_id'] : ($isRequester ? (int)$booking['requester_id'] : $uid);
        $targetDriverUid = ($isAssignedDriver || $isOpenRequestDriver) ? $uid : (int)$booking['driver_user_id'];
        $convLookup = $pdo->prepare("SELECT id FROM conversations WHERE conversation_type = 'transport' AND booking_id = ? AND buyer_id = ? AND seller_id = ? LIMIT 1");
        $convLookup->execute([$id, $targetRequesterId, $targetDriverUid]);
        $bookingChatConvId = (int)($convLookup->fetchColumn() ?: 0);
        if ($bookingChatConvId > 0) {
            $cmStmt = $pdo->prepare(
                "SELECT m.*, u.full_name, IF(m.sender_id = ?, 'driver', 'requester') AS sender_role
                 FROM messages m
                 INNER JOIN users u ON u.id = m.sender_id
                 WHERE m.conversation_id = ?
                 ORDER BY m.id ASC"
            );
            $cmStmt->execute([$targetDriverUid, $bookingChatConvId]);
            $bookingChatMessages = $cmStmt->fetchAll();
            $unStmt = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE conversation_id = ? AND sender_id != ? AND is_read = 0');
            $unStmt->execute([$bookingChatConvId, $uid]);
            $bookingChatUnread = (int)$unStmt->fetchColumn();
        }
    }
}
$canPayDriver = ($isRequester || $isTxBuyer);
$canChangeDriver = ($isRequester || $isLinkedParty || $user['role'] === 'admin')
    && !in_array($booking['status'], ['Delivered', 'Cancelled'], true)
    && (($booking['payment_status'] ?? 'unpaid') !== 'paid');

$allDrivers = [];
if ($canChangeDriver) {
    $allDrivers = $pdo->query(
        "SELECT d.id, d.vehicle_type, d.vehicle_capacity, d.availability_status, u.full_name, u.city
         FROM drivers d
         INNER JOIN users u ON u.id = d.user_id
         ORDER BY FIELD(d.availability_status, 'Available', 'Busy', 'Offline'), u.full_name ASC"
    )->fetchAll();
}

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
          <?php $dPaySt = $booking['payment_status'] ?? 'unpaid'; ?>
          <span class="badge <?= status_badge_class($dPaySt) ?>">
            Fare Payment: <?= e(ucwords(str_replace('_', ' ', $dPaySt))) ?>
            <?= !empty($booking['payment_method']) ? ' (' . e($booking['payment_method']) . ')' : '' ?>
          </span>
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

      <?php if ($booking['status'] === 'Requested' && $booking['driver_id'] && $canPayDriver): ?>
        <div style="margin-top:16px;padding:12px 14px;background:var(--bb-sand-light);border:1px solid var(--bb-border-warm);border-radius:12px;font-size:0.86rem;color:#7C512B;">
          Waiting for driver acceptance &mdash; the payment option unlocks once <strong><?= e($booking['driver_name']) ?></strong> accepts this booking.
        </div>
      <?php endif; ?>

      <?php if (in_array($booking['status'], ['Accepted', 'On the Way', 'Delivered'], true) && $booking['driver_id']): ?>
        <?php $dPaySt = $booking['payment_status'] ?? 'unpaid'; ?>
        <div style="margin-top:16px;padding:14px;background:var(--bb-bg);border:1px solid var(--bb-border);border-radius:12px;">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <div>
              <strong style="font-size:0.9rem;">Delivery Fare Payment (Buyer &rarr; Driver): <?= format_currency($booking['agreed_fare'] ?? $booking['proposed_fare']) ?></strong>
              <div style="font-size:0.8rem;color:var(--bb-muted);">
                Status: <strong><?= e(ucwords(str_replace('_', ' ', $dPaySt))) ?></strong>
                <?php if (!empty($booking['payment_method'])): ?> &bull; Method: <?= e($booking['payment_method']) ?><?php endif; ?>
                <?php if (!empty($booking['payment_reference'])): ?> &bull; Ref: <?= e($booking['payment_reference']) ?><?php endif; ?>
                <?php if (!empty($booking['paid_at'])): ?> &bull; Paid: <?= e($booking['paid_at']) ?><?php endif; ?>
              </div>
            </div>
            <?php if ($canPayDriver && $dPaySt === 'unpaid' && $booking['status'] !== 'Delivered'): ?>
              <form method="get" action="<?= BASE_URL ?>/pages/payment.php" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <input type="hidden" name="booking_id" value="<?= (int)$booking['id'] ?>">
                <select name="method" class="form-select" style="width:auto;padding:6px 10px;">
                  <option value="UPI">UPI (Instant)</option>
                  <option value="Bank Transfer">Bank Transfer</option>
                  <option value="Cash">Cash</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm">Proceed to Payment &rarr;</button>
              </form>
            <?php elseif ($canPayDriver && $dPaySt === 'marked_paid'): ?>
              <span class="badge badge-sand">Waiting for driver confirmation switch</span>
            <?php elseif ($isAssignedDriver && $dPaySt !== 'paid' && $booking['status'] !== 'Delivered'): ?>
              <label class="bb-confirm-switch">
                <input type="checkbox" onchange="if(this.checked) confirmDeliveryPayment();">
                <span class="bb-switch-track"></span>
                <span>Confirm Cash Received</span>
              </label>
            <?php elseif ($dPaySt === 'paid'): ?>
              <span class="badge badge-green">Fare Verified &#10003;</span>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php
        $bNotes = json_decode((string)($booking['driver_notes'] ?? ''), true);
        $deliveryOtp = (is_array($bNotes) && !empty($bNotes['delivery_otp'])) ? (string)$bNotes['delivery_otp'] : null;
      ?>
      <?php if ($deliveryOtp && ($canPayDriver || $user['role'] === 'admin') && !in_array($booking['status'], ['Delivered', 'Cancelled'], true)): ?>
        <div style="margin-top:16px;padding:12px 16px;background:var(--bb-sky-soft);border:1px solid var(--bb-sky);border-radius:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
          <div>
            <strong style="font-size:0.88rem;color:var(--bb-sky-text);">Delivery Handover OTP</strong>
            <div style="font-size:0.78rem;color:var(--bb-muted);">Share this 4-digit code with the driver <strong>only after</strong> materials arrive at your site.</div>
          </div>
          <span style="font-size:1.45rem;font-weight:800;letter-spacing:0.22em;color:var(--bb-sky-text);background:var(--bb-surface);padding:6px 14px;border-radius:10px;border:1px solid var(--bb-sky);"><?= e($deliveryOtp) ?></span>
        </div>
      <?php endif; ?>

      <div style="margin-top:18px;padding-top:16px;border-top:1px solid var(--bb-border);display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
        <?php if ($isDriverUser && in_array($booking['status'], ['Requested', 'Accepted', 'On the Way'], true)): ?>
          <?php if ($booking['status'] === 'Requested'): ?>
            <button type="button" class="btn btn-primary btn-sm" onclick="updateBookingStatus('Accepted')">Accept Booking</button>
          <?php endif; ?>
          <?php if ($isAssignedDriver && $booking['status'] === 'Accepted'): ?>
            <button type="button" class="btn btn-primary btn-sm" onclick="updateBookingStatus('On the Way')">Mark On the Way</button>
          <?php endif; ?>
          <?php if ($isAssignedDriver && $booking['status'] === 'On the Way'): ?>
            <?php if ($deliveryOtp && ($booking['payment_status'] ?? 'unpaid') === 'paid'): ?>
              <input type="text" id="deliveryOtpInput" class="form-control" maxlength="4" placeholder="Buyer OTP" style="width:115px;padding:6px 10px;letter-spacing:0.12em;font-weight:700;">
            <?php endif; ?>
            <button type="button" class="btn btn-primary btn-sm" onclick="updateBookingStatus('Delivered')" <?= ($booking['payment_status'] ?? 'unpaid') !== 'paid' ? 'disabled title="Confirm delivery fare payment first"' : '' ?>>Mark Delivered</button>
            <?php if (($booking['payment_status'] ?? 'unpaid') !== 'paid'): ?>
              <span style="font-size:0.8rem;color:var(--bb-muted);">Confirm driver payment above before marking Delivered.</span>
            <?php endif; ?>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($canMessageBooking): ?>
          <a href="<?= BASE_URL ?>/chat/start.php?booking_id=<?= (int)$booking['id'] ?>" class="btn btn-terracotta btn-sm">
            <?= ($isAssignedDriver || $isOpenRequestDriver) ? 'Message Requester' : 'Message Driver' ?><?= $bookingChatUnread > 0 ? ' (' . $bookingChatUnread . ')' : '' ?>
          </a>
        <?php endif; ?>
        <?php if (($isRequester || $isAssignedDriver) && in_array($booking['status'], ['Requested', 'Accepted'], true)): ?>
          <button type="button" class="btn btn-ghost btn-sm" style="color:#DC2626;" onclick="updateBookingStatus('Cancelled')">Cancel Booking</button>
        <?php endif; ?>
      </div>

      <?php if ($canChangeDriver): ?>
        <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--bb-border);">
          <form onsubmit="changeBookingDriver(event)" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
            <strong style="font-size:0.86rem;">Change Driver:</strong>
            <select id="changeDriverSelect" class="form-select" style="flex:1;min-width:240px;max-width:420px;padding:7px 12px;">
              <option value="">Open Request (Any Available Driver)</option>
              <?php foreach ($allDrivers as $drv): ?>
                <option value="<?= (int)$drv['id'] ?>" <?= (int)($booking['driver_id'] ?? 0) === (int)$drv['id'] ? 'selected' : '' ?>>
                  <?= e($drv['full_name']) ?> &mdash; <?= e($drv['vehicle_type']) ?> (<?= e($drv['vehicle_capacity']) ?>, <?= e($drv['city']) ?>) [<?= e($drv['availability_status']) ?>]
                </option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary btn-sm">Update Driver</button>
          </form>
        </div>
      <?php endif; ?>
    </div>

    <!-- Booking Messages (Requester <-> Driver) -->
    <?php
      $legacyChatMsgs = array_filter($fareOffers, fn($fo) => (float)$fo['fare_amount'] == 0.0);
      $realFareOffers = array_filter($fareOffers, fn($fo) => (float)$fo['fare_amount'] > 0.0);
      $mergedChatMsgs = [];
      foreach (array_reverse($legacyChatMsgs) as $lm) {
          $mergedChatMsgs[] = [
              'sender_id' => (int)$lm['offered_by'],
              'full_name' => $lm['full_name'],
              'role' => $lm['offered_role'],
              'body' => $lm['message'],
              'attachment_path' => null,
              'created_at' => $lm['created_at'],
          ];
      }
      foreach ($bookingChatMessages as $bm) {
          $mergedChatMsgs[] = [
              'sender_id' => (int)$bm['sender_id'],
              'full_name' => $bm['full_name'],
              'role' => $bm['sender_role'],
              'message_type' => $bm['message_type'] ?? 'text',
              'body' => $bm['body'],
              'attachment_path' => $bm['attachment_path'] ?? null,
              'created_at' => $bm['created_at'],
          ];
      }
    ?>
    <div class="bb-card bb-card-body" id="booking-chat">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
        <h2 style="margin:0;font-size:1.2rem;">Driver &amp; Customer Messages</h2>
        <?php if ($canMessageBooking): ?>
          <a href="<?= BASE_URL ?>/chat/start.php?booking_id=<?= (int)$booking['id'] ?>" class="btn btn-secondary btn-sm">
            Open Full Chat<?= $bookingChatUnread > 0 ? ' (' . $bookingChatUnread . ' new)' : '' ?> &rarr;
          </a>
        <?php endif; ?>
      </div>
      <div style="display:flex;flex-direction:column;gap:8px;max-height:240px;overflow-y:auto;margin-bottom:14px;padding:10px;background:var(--bb-bg);border-radius:12px;border:1px solid var(--bb-border);">
        <?php if (empty($mergedChatMsgs)): ?>
          <span style="font-size:0.84rem;color:var(--bb-muted);">
            <?= $canMessageBooking ? 'No messages yet. Coordinate pickup time, gate access, or arrival updates here.' : 'Messaging becomes available once a driver is assigned to this booking.' ?>
          </span>
        <?php else: ?>
          <?php foreach ($mergedChatMsgs as $cm): $mine = ((int)$cm['sender_id'] === $uid); $isSys = (($cm['message_type'] ?? 'text') === 'system'); ?>
            <?php if ($isSys): ?>
              <div style="align-self:center;max-width:92%;padding:9px 13px;border-radius:12px;background:var(--bb-green-soft);color:var(--bb-green-text);border:1px solid rgba(22,163,74,0.24);font-size:0.8rem;white-space:pre-line;line-height:1.45;"><?= e($cm['body']) ?></div>
            <?php else: ?>
              <div style="align-self:<?= $mine ? 'flex-end' : 'flex-start' ?>;max-width:78%;padding:8px 12px;border-radius:12px;background:<?= $mine ? 'var(--bb-green)' : 'var(--bb-surface)' ?>;color:<?= $mine ? '#fff' : 'var(--bb-ink)' ?>;border:1px solid var(--bb-border);font-size:0.86rem;">
                <div style="font-size:0.72rem;opacity:0.8;margin-bottom:2px;"><?= e($cm['full_name']) ?> (<?= e(ucfirst($cm['role'])) ?>) &bull; <?= time_ago($cm['created_at']) ?></div>
                <?php if (!empty($cm['attachment_path'])): ?>
                  <a href="<?= asset_url($cm['attachment_path']) ?>" target="_blank" rel="noopener noreferrer" style="display:block;margin-bottom:4px;">
                    <img src="<?= asset_url($cm['attachment_path']) ?>" alt="Attachment" style="max-width:180px;border-radius:8px;display:block;">
                  </a>
                <?php endif; ?>
                <?php if (!empty($cm['body'])): ?><div style="white-space:pre-line;"><?= e($cm['body']) ?></div><?php endif; ?>
              </div>
            <?php endif; ?>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <?php if ($canMessageBooking): ?>
        <form onsubmit="sendBookingMessage(event)" style="display:flex;gap:8px;flex-wrap:wrap;">
          <input type="text" id="bookingMsgInput" class="form-control" style="flex:1;min-width:200px;" placeholder="Message <?= ($isAssignedDriver || $isOpenRequestDriver) ? 'requester' : 'driver' ?> (e.g., Arriving in 15 mins)..." required>
          <button type="submit" class="btn btn-primary btn-sm">Send Message &rarr;</button>
        </form>
      <?php endif; ?>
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
        <?php foreach ($realFareOffers as $fo): ?>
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
        <h3 style="margin-top:0;margin-bottom:10px;">Rate Your Driver (<?= e($booking['driver_name']) ?>)</h3>
        <form method="post" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="rate_driver">
          <?= render_star_picker('driver_' . (int)$booking['id'], 5) ?>
          <input type="text" name="comment" class="form-control" style="flex:1;min-width:220px;" placeholder="Write feedback on timeliness and care...">
          <button type="submit" class="btn btn-primary">Submit Driver Review</button>
        </form>
      </div>
    <?php endif; ?>
  </main>
</div>

<script>
const BOOKING_ID = <?= $id ?>;

async function sendBookingMessage(e) {
  e.preventDefault();
  const input = document.getElementById('bookingMsgInput');
  const fd = new FormData();
  fd.append('action', 'send_booking_message');
  fd.append('booking_id', BOOKING_ID);
  fd.append('message', input.value);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    location.reload();
  } catch (err) { showToast(err.message, 'error'); }
}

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

async function markDeliveryPaid(e) {
  e.preventDefault();
  const method = document.getElementById('drvPayMethod').value;
  const refEl = document.getElementById('drvPayRef');
  const sendNow = async (refVal) => {
    const fd = new FormData();
    fd.append('action', 'mark_delivery_paid');
    fd.append('booking_id', BOOKING_ID);
    fd.append('payment_method', method);
    fd.append('payment_reference', refVal);
    fd.append('csrf_token', window.BUILDBACK_CSRF);
    try {
      const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
      showToast(res.message, 'success');
      location.reload();
    } catch (err) { showToast(err.message, 'error'); }
  };
  if (method !== 'Cash' && typeof openPaymentModal === 'function') {
    openPaymentModal({
      method,
      payee: <?= json_encode($booking['driver_name'] ?? 'BuildBack Driver') ?>,
      amount: <?= (float)($booking['agreed_fare'] ?? $booking['proposed_fare']) ?>,
      refCode: <?= json_encode($booking['booking_code']) ?>,
      defaultUtr: refEl.value,
      onConfirm: (utr) => sendNow(utr)
    });
    return;
  }
  sendNow(refEl.value);
}

<?php if (($booking['payment_status'] ?? 'unpaid') !== 'paid' && !in_array($booking['status'], ['Delivered', 'Cancelled'], true)): ?>
setInterval(async () => {
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/payment_status.php?booking_id=<?= $id ?>`);
    const curPay = <?= json_encode($booking['payment_status'] ?? 'unpaid') ?>;
    if (res.payment_status !== curPay) {
      location.reload();
    }
  } catch (_) {}
}, 4000);
<?php endif; ?>

async function confirmDeliveryPayment() {
  const fd = new FormData();
  fd.append('action', 'confirm_delivery_payment');
  fd.append('booking_id', BOOKING_ID);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    location.reload();
  } catch (err) { showToast(err.message, 'error'); }
}

async function changeBookingDriver(e) {
  e.preventDefault();
  const fd = new FormData();
  fd.append('action', 'change_driver');
  fd.append('booking_id', BOOKING_ID);
  fd.append('driver_id', document.getElementById('changeDriverSelect').value);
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
  const otpEl = document.getElementById('deliveryOtpInput');
  if (status === 'Delivered' && otpEl) {
    fd.append('delivery_otp', otpEl.value.trim());
  }
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    location.reload();
  } catch (err) { showToast(err.message, 'error'); }
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

