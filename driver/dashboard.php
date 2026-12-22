<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role(['driver', 'admin']);
$uid = (int)$user['id'];
$pdo = db();

$dStmt = $pdo->prepare('SELECT * FROM drivers WHERE user_id = ? LIMIT 1');
$dStmt->execute([$uid]);
$driver = $dStmt->fetch();

if (!$driver && $user['role'] === 'driver') {
    set_flash('info', 'Complete your driver & vehicle registration to unlock booking requests.');
    redirect(BASE_URL . '/driver/register_driver.php');
}

$driverId = $driver ? (int)$driver['id'] : 0;
$activeJobs = $driverId ? (int)$pdo->query("SELECT COUNT(*) FROM transport_bookings WHERE driver_id = {$driverId} AND status IN ('Accepted','On the Way')")->fetchColumn() : 0;
$openRequests = (int)$pdo->query("SELECT COUNT(*) FROM transport_bookings WHERE status = 'Requested' AND (driver_id IS NULL OR driver_id = {$driverId})")->fetchColumn();
$deliveries = $driver ? (int)$driver['total_deliveries'] : 0;
$ratingAvg = $driver ? (float)$driver['rating_avg'] : 0.0;
$paidEarnings = $driverId ? (float)$pdo->query("SELECT COALESCE(SUM(COALESCE(agreed_fare, proposed_fare)), 0) FROM transport_bookings WHERE driver_id = {$driverId} AND payment_status = 'paid'")->fetchColumn() : 0.0;
$pendingPayments = $driverId ? (float)$pdo->query("SELECT COALESCE(SUM(COALESCE(agreed_fare, proposed_fare)), 0) FROM transport_bookings WHERE driver_id = {$driverId} AND payment_status IN ('unpaid','marked_paid') AND status IN ('Accepted','On the Way','Delivered')")->fetchColumn() : 0.0;

$revStmt = $pdo->prepare(
    "SELECT r.*, u.full_name AS reviewer_name, tb.booking_code
     FROM reviews r
     INNER JOIN users u ON u.id = r.reviewer_id
     LEFT JOIN transport_bookings tb ON tb.id = r.booking_id
     WHERE r.target_user_id = ? AND r.review_type = 'driver'
     ORDER BY r.created_at DESC
     LIMIT 15"
);
$revStmt->execute([$uid]);
$driverReviews = $revStmt->fetchAll();

$recentJobs = [];
if ($driverId) {
    $jStmt = $pdo->prepare(
        "SELECT tb.*, u.full_name AS requester_name, u.phone AS requester_phone,
                (SELECT COUNT(*) FROM conversations c
                 INNER JOIN messages m ON m.conversation_id = c.id
                 WHERE c.conversation_type = 'transport' AND c.booking_id = tb.id
                   AND c.seller_id = {$uid} AND m.sender_id != {$uid} AND m.is_read = 0) AS unread_msgs
         FROM transport_bookings tb
         INNER JOIN users u ON u.id = tb.requester_id
         WHERE tb.driver_id = ? OR (tb.driver_id IS NULL AND tb.status = 'Requested')
         ORDER BY tb.created_at DESC LIMIT 8"
    );
    $jStmt->execute([$driverId]);
    $recentJobs = $jStmt->fetchAll();
}

$pageTitle = 'Driver Dashboard — BuildBack';
$sidebarActive = 'driver_dash';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:22px;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Driver Fleet Portal</span>
        <h1 class="font-display" style="font-size:1.95rem;margin:6px 0 0;">Driver Dashboard</h1>
      </div>
      <?php if ($driver): ?>
        <div style="display:flex;align-items:center;gap:10px;">
          <span style="font-size:0.86rem;font-weight:600;">Availability:</span>
          <select id="driverAvailSelect" class="form-select" style="width:auto;" onchange="changeDriverAvail(this.value)">
            <?php foreach (['Available', 'Busy', 'Offline'] as $av): ?>
              <option value="<?= $av ?>" <?= $driver['availability_status'] === $av ? 'selected' : '' ?>><?= $av ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!$user['driver_verified']): ?>
      <div class="bb-alert bb-alert-warning">
        <span>Your driver profile is awaiting verification. Ensure your license &amp; verification documents are uploaded in <a href="<?= BASE_URL ?>/driver/register_driver.php" style="text-decoration:underline;font-weight:700;">Vehicle &amp; License</a>.</span>
      </div>
    <?php endif; ?>

    <div class="bb-grid bb-grid-4">
      <div class="kpi-card"><div class="kpi-label">Open Requests</div><div class="kpi-value" style="color:var(--bb-terracotta);"><?= $openRequests ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Active Trips</div><div class="kpi-value" style="color:var(--bb-green-text);"><?= $activeJobs ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Total Deliveries</div><div class="kpi-value"><?= $deliveries ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Paid Earnings</div><div class="kpi-value" style="color:var(--bb-green-text);"><?= format_currency($paidEarnings) ?></div></div>
    </div>

    <div class="bb-grid bb-grid-2">
      <div class="kpi-card" style="display:flex;justify-content:space-between;align-items:center;">
        <div>
          <div class="kpi-label">Pending Fare Payments</div>
          <div class="kpi-value" style="color:var(--bb-terracotta);"><?= format_currency($pendingPayments) ?></div>
        </div>
        <a href="<?= BASE_URL ?>/driver/bookings.php?filter=unpaid" class="btn btn-secondary btn-sm">Review &rarr;</a>
      </div>
      <div class="kpi-card" style="display:flex;justify-content:space-between;align-items:center;">
        <div>
          <div class="kpi-label">Driver Rating</div>
          <div class="kpi-value">&#9733; <?= number_format($ratingAvg, 1) ?></div>
        </div>
        <a href="<?= BASE_URL ?>/driver/bookings.php" class="btn btn-primary btn-sm">Bookings &amp; Payments</a>
      </div>
    </div>

    <?php if ($driver): ?>
      <div class="bb-card bb-card-body" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;">
        <div>
          <span class="eyebrow">Registered Vehicle</span>
          <h3 style="margin:4px 0;"><?= e($driver['vehicle_type']) ?> &mdash; <?= e($driver['vehicle_registration']) ?></h3>
          <div style="font-size:0.88rem;color:var(--bb-muted);">
            Capacity: <strong><?= e($driver['vehicle_capacity']) ?></strong> &bull;
            Base Fare: <strong><?= format_currency($driver['base_rate']) ?></strong> &bull;
            Service Area: <?= e($driver['service_area']) ?>
          </div>
        </div>
        <a href="<?= BASE_URL ?>/driver/register_driver.php" class="btn btn-secondary btn-sm">Update Vehicle Details</a>
      </div>
    <?php endif; ?>

    <div class="bb-card bb-card-body">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
        <h2 style="margin:0;font-size:1.2rem;">Recent &amp; Open Booking Requests</h2>
        <a href="<?= BASE_URL ?>/driver/bookings.php" class="btn btn-secondary btn-sm">All Bookings</a>
      </div>
      <?php if (empty($recentJobs)): ?>
        <p style="color:var(--bb-muted);">No transport requests right now.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:12px;">
          <?php foreach ($recentJobs as $job): ?>
            <div style="padding:14px;border:1px solid var(--bb-border);border-radius:14px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
              <div>
                <div style="display:flex;gap:8px;align-items:center;">
                  <strong><?= e($job['booking_code']) ?></strong>
                  <span class="badge <?= status_badge_class($job['status']) ?>"><?= e($job['status']) ?></span>
                </div>
                <div style="font-weight:600;margin-top:4px;"><?= e($job['material_summary']) ?></div>
                <div style="font-size:0.82rem;color:var(--bb-muted);">
                  From: <?= e($job['pickup_address']) ?> &rarr; To: <?= e($job['delivery_address']) ?> &bull;
                  Delivery: <?= e($job['expected_delivery_date']) ?>
                </div>
              </div>
              <div style="display:flex;align-items:center;gap:10px;">
                <div style="text-align:right;">
                  <div style="font-weight:700;color:var(--bb-green-text);"><?= format_currency($job['agreed_fare'] ?? $job['proposed_fare']) ?></div>
                  <div style="font-size:0.74rem;color:var(--bb-muted);"><?= $job['agreed_fare'] ? 'Agreed Fare' : 'Proposed Fare' ?></div>
                </div>
                <?php if ((int)$job['requester_id'] !== $uid): ?>
                  <a href="<?= BASE_URL ?>/chat/start.php?booking_id=<?= (int)$job['id'] ?>" class="btn btn-secondary btn-sm">
                    Message<?= (int)($job['unread_msgs'] ?? 0) > 0 ? ' (' . (int)$job['unread_msgs'] . ')' : '' ?>
                  </a>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$job['id'] ?>" class="btn btn-primary btn-sm">Manage / Negotiate</a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Driver Feedback & Ratings -->
    <div class="bb-card bb-card-body">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:8px;">
        <h2 style="margin:0;font-size:1.2rem;">Customer Feedback &amp; Ratings (<?= count($driverReviews) ?>)</h2>
        <div style="display:flex;gap:8px;align-items:center;">
          <span class="badge badge-sand">Average: &#9733; <?= number_format($ratingAvg, 1) ?> / 5</span>
          <a href="<?= BASE_URL ?>/pages/reviews.php" class="btn btn-secondary btn-sm">View All Reviews &rarr;</a>
        </div>
      </div>
      <?php if (empty($driverReviews)): ?>
        <p style="color:var(--bb-muted);margin:0;">No customer feedback received yet. Completed deliveries can be rated by customers.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:10px;">
          <?php foreach ($driverReviews as $rv): ?>
            <div style="padding:12px 14px;border:1px solid var(--bb-border);border-radius:12px;background:var(--bb-bg);">
              <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                <div>
                  <strong><?= e($rv['reviewer_name']) ?></strong>
                  <?php if (!empty($rv['booking_code'])): ?>
                    <span class="badge badge-neutral" style="margin-left:6px;"><?= e($rv['booking_code']) ?></span>
                  <?php endif; ?>
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                  <strong style="color:#B57A4E;">&#9733; <?= (int)$rv['rating'] ?>/5</strong>
                  <span style="font-size:0.76rem;color:var(--bb-muted);"><?= time_ago($rv['created_at']) ?></span>
                  <a href="<?= BASE_URL ?>/pages/reviews.php?id=<?= (int)$rv['id'] ?>" class="btn btn-secondary btn-sm" style="padding:3px 10px;font-size:0.75rem;">View Detail</a>
                </div>
              </div>
              <p style="margin:6px 0 0;font-size:0.88rem;color:var(--bb-ink);"><?= e($rv['comment'] ?: 'Rated delivery.') ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>

<script>
async function changeDriverAvail(val) {
  const fd = new FormData();
  fd.append('action', 'toggle_availability');
  fd.append('availability_status', val);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
  } catch (err) {
    showToast(err.message, 'error');
  }
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

