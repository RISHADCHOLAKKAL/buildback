<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role(['driver', 'admin']);
$uid = (int)$user['id'];
$pdo = db();

$driverId = (int)($pdo->query("SELECT id FROM drivers WHERE user_id = {$uid} LIMIT 1")->fetchColumn() ?: 0);
$bookings = $pdo->query(
    "SELECT tb.*, u.full_name AS requester_name
     FROM transport_bookings tb
     INNER JOIN users u ON u.id = tb.requester_id
     WHERE tb.driver_id = {$driverId} OR (tb.driver_id IS NULL AND tb.status = 'Requested')
     ORDER BY tb.created_at DESC"
)->fetchAll();

$pageTitle = 'Driver Bookings — BuildBack';
$sidebarActive = 'driver_bookings';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <span class="eyebrow">Dispatch</span>
    <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 18px;">Transport Booking Requests</h1>

    <?php if (empty($bookings)): ?>
      <div class="bb-card bb-card-body"><p style="margin:0;color:var(--bb-muted);">No transport bookings available right now.</p></div>
    <?php else: ?>
      <div class="bb-table-wrap">
        <table class="bb-table">
          <thead>
            <tr><th>Code</th><th>Material &amp; Route</th><th>Requested By</th><th>Delivery Date</th><th>Fare</th><th>Status</th><th>Action</th></tr>
          </thead>
          <tbody>
            <?php foreach ($bookings as $b): ?>
              <tr>
                <td><strong><?= e($b['booking_code']) ?></strong></td>
                <td>
                  <div style="font-weight:600;"><?= e($b['material_summary']) ?></div>
                  <div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($b['pickup_address']) ?> &rarr; <?= e($b['delivery_address']) ?></div>
                </td>
                <td><?= e($b['requester_name']) ?></td>
                <td><?= e($b['expected_delivery_date']) ?></td>
                <td><strong><?= format_currency($b['agreed_fare'] ?? $b['proposed_fare']) ?></strong></td>
                <td><span class="badge <?= status_badge_class($b['status']) ?>"><?= e($b['status']) ?></span></td>
                <td><a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$b['id'] ?>" class="btn btn-primary btn-sm">Open</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

