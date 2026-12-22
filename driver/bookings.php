<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role(['driver', 'admin']);
$uid = (int)$user['id'];
$pdo = db();

$driverId = (int)($pdo->query("SELECT id FROM drivers WHERE user_id = {$uid} LIMIT 1")->fetchColumn() ?: 0);

// Quick Confirm Fare Payment Received directly from Bookings & Payments page
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_payment') {
    require_csrf();
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $bStmt = $pdo->prepare('SELECT id, requester_id, booking_code, agreed_fare, proposed_fare FROM transport_bookings WHERE id = ? AND driver_id = ? LIMIT 1');
    $bStmt->execute([$bookingId, $driverId]);
    $bk = $bStmt->fetch();
    if ($bk) {
        $pdo->prepare("UPDATE transport_bookings SET payment_status = 'paid', paid_at = NOW() WHERE id = ?")->execute([$bookingId]);
        create_notification(
            (int)$bk['requester_id'],
            'delivery_payment_confirmed',
            'Driver Confirmed Fare Payment!',
            'Driver confirmed receiving ' . format_currency($bk['agreed_fare'] ?? $bk['proposed_fare']) . ' for ' . $bk['booking_code'] . '.',
            BASE_URL . '/transport/view.php?id=' . $bookingId
        );
        set_flash('success', 'Payment confirmed for booking ' . $bk['booking_code'] . '.');
    }
    redirect(BASE_URL . '/driver/bookings.php');
}

$filter = $_GET['filter'] ?? 'all';
$cityFilter = trim($_GET['city'] ?? '');
$minFare = ($_GET['min_fare'] ?? '') !== '' ? (float)$_GET['min_fare'] : null;

$whereExtra = '';
$queryParams = [];
if ($filter === 'unpaid') {
    $whereExtra .= " AND tb.payment_status IN ('unpaid','marked_paid') AND tb.status != 'Cancelled'";
} elseif ($filter === 'paid') {
    $whereExtra .= " AND tb.payment_status = 'paid'";
}
if ($cityFilter !== '') {
    $whereExtra .= ' AND (tb.pickup_address LIKE ? OR tb.delivery_address LIKE ?)';
    $queryParams[] = '%' . $cityFilter . '%';
    $queryParams[] = '%' . $cityFilter . '%';
}
if ($minFare !== null && $minFare > 0) {
    $whereExtra .= ' AND COALESCE(tb.agreed_fare, tb.proposed_fare) >= ?';
    $queryParams[] = $minFare;
}

$bListStmt = $pdo->prepare(
    "SELECT tb.*, u.full_name AS requester_name,
            (SELECT COUNT(*) FROM conversations c
             INNER JOIN messages m ON m.conversation_id = c.id
             WHERE c.conversation_type = 'transport' AND c.booking_id = tb.id
               AND c.seller_id = {$uid} AND m.sender_id != {$uid} AND m.is_read = 0) AS unread_msgs
     FROM transport_bookings tb
     INNER JOIN users u ON u.id = tb.requester_id
     WHERE (tb.driver_id = {$driverId} OR (tb.driver_id IS NULL AND tb.status = 'Requested')) {$whereExtra}
     ORDER BY tb.created_at DESC"
);
$bListStmt->execute($queryParams);
$bookings = $bListStmt->fetchAll();

// Earnings & payment KPIs for this driver
$paidEarnings = $driverId ? (float)$pdo->query("SELECT COALESCE(SUM(COALESCE(agreed_fare, proposed_fare)), 0) FROM transport_bookings WHERE driver_id = {$driverId} AND payment_status = 'paid'")->fetchColumn() : 0.0;
$pendingPayments = $driverId ? (float)$pdo->query("SELECT COALESCE(SUM(COALESCE(agreed_fare, proposed_fare)), 0) FROM transport_bookings WHERE driver_id = {$driverId} AND payment_status IN ('unpaid','marked_paid') AND status IN ('Accepted','On the Way','Delivered')")->fetchColumn() : 0.0;
$activeCount = $driverId ? (int)$pdo->query("SELECT COUNT(*) FROM transport_bookings WHERE driver_id = {$driverId} AND status IN ('Accepted','On the Way')")->fetchColumn() : 0;
$deliveredCount = $driverId ? (int)$pdo->query("SELECT COUNT(*) FROM transport_bookings WHERE driver_id = {$driverId} AND status = 'Delivered'")->fetchColumn() : 0;

$pageTitle = 'Bookings & Payments — BuildBack Driver';
$sidebarActive = 'driver_bookings';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:20px;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Dispatch &amp; Earnings</span>
        <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 0;">Bookings &amp; Payment Management</h1>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="bookings.php" class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-secondary' ?>">All Bookings</a>
        <a href="bookings.php?filter=unpaid" class="btn btn-sm <?= $filter === 'unpaid' ? 'btn-primary' : 'btn-secondary' ?>">Pending Payment</a>
        <a href="bookings.php?filter=paid" class="btn btn-sm <?= $filter === 'paid' ? 'btn-primary' : 'btn-secondary' ?>">Paid</a>
      </div>
    </div>

    <div class="bb-grid bb-grid-4">
      <div class="kpi-card"><div class="kpi-label">Paid Earnings</div><div class="kpi-value" style="color:var(--bb-green-text);"><?= format_currency($paidEarnings) ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Pending Payments</div><div class="kpi-value" style="color:var(--bb-terracotta);"><?= format_currency($pendingPayments) ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Active Trips</div><div class="kpi-value"><?= $activeCount ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Delivered</div><div class="kpi-value"><?= $deliveredCount ?></div></div>
    </div>

    <!-- Quick Job Filters (Feature #16) -->
    <form method="get" class="bb-card bb-card-body" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end;padding:14px 18px;">
      <input type="hidden" name="filter" value="<?= e($filter) ?>">
      <div style="flex:1;min-width:180px;">
        <label class="form-label">City / Route Area</label>
        <input type="text" name="city" class="form-control" value="<?= e($cityFilter) ?>" placeholder="e.g., Bengaluru, Pune">
      </div>
      <div style="width:170px;">
        <label class="form-label">Minimum Fare (₹)</label>
        <input type="number" step="50" min="0" name="min_fare" class="form-control" value="<?= $minFare !== null ? e((string)$minFare) : '' ?>" placeholder="e.g., 800">
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Filter Jobs</button>
      <a href="bookings.php?filter=<?= e($filter) ?>" class="btn btn-ghost btn-sm">Reset</a>
    </form>

    <?php if (empty($bookings)): ?>
      <div class="bb-card bb-card-body"><p style="margin:0;color:var(--bb-muted);">No transport bookings match this filter right now.</p></div>
    <?php else: ?>
      <div class="bb-table-wrap">
        <table class="bb-table">
          <thead>
            <tr>
              <th>Code</th>
              <th>Material &amp; Route</th>
              <th>Requested By</th>
              <th>Fare</th>
              <th>Payment</th>
              <th>Booking Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bookings as $b): ?>
              <?php $paySt = $b['payment_status'] ?? 'unpaid'; ?>
              <tr>
                <td><strong><?= e($b['booking_code']) ?></strong><div style="font-size:0.74rem;color:var(--bb-muted);"><?= e($b['expected_delivery_date']) ?></div></td>
                <td>
                  <div style="font-weight:600;"><?= e($b['material_summary']) ?></div>
                  <div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($b['pickup_address']) ?> &rarr; <?= e($b['delivery_address']) ?></div>
                </td>
                <td><?= e($b['requester_name']) ?></td>
                <td><strong><?= format_currency($b['agreed_fare'] ?? $b['proposed_fare']) ?></strong></td>
                <td>
                  <span class="badge <?= status_badge_class($paySt) ?>"><?= e(ucwords(str_replace('_', ' ', $paySt))) ?></span>
                  <div style="font-size:0.74rem;color:var(--bb-muted);"><?= e($b['payment_method'] ?? 'Cash') ?></div>
                </td>
                <td><span class="badge <?= status_badge_class($b['status']) ?>"><?= e($b['status']) ?></span></td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                    <?php if ((int)$b['driver_id'] === $driverId && in_array($b['status'], ['Accepted', 'On the Way'], true) && $paySt !== 'paid'): ?>
                      <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="confirm_payment">
                        <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                        <label class="bb-confirm-switch" style="padding:5px 11px 5px 7px;font-size:0.78rem;">
                          <input type="checkbox" onchange="if(this.checked) this.form.submit();">
                          <span class="bb-switch-track"></span>
                          <span>Confirm Cash</span>
                        </label>
                      </form>
                    <?php endif; ?>
                    <?php if ((int)$b['requester_id'] !== $uid && ((int)$b['driver_id'] === $driverId || (empty($b['driver_id']) && $b['status'] === 'Requested'))): ?>
                      <a href="<?= BASE_URL ?>/chat/start.php?booking_id=<?= (int)$b['id'] ?>" class="btn btn-terracotta btn-sm">
                        Message<?= (int)($b['unread_msgs'] ?? 0) > 0 ? ' (' . (int)$b['unread_msgs'] . ')' : '' ?>
                      </a>
                    <?php endif; ?>
                    <a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$b['id'] ?>" class="btn btn-secondary btn-sm">Open</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </main>
</div>
<script>
const DRV_PAY_SIG = <?= json_encode(user_payment_state_signature($uid)) ?>;
setInterval(async () => {
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/payment_status.php?scope=user`);
    if (res.signature && res.signature !== DRV_PAY_SIG) {
      location.reload();
    }
  } catch (_) {}
}, 3500);
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
