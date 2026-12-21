<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$bookings = db()->query(
    "SELECT tb.*, req.full_name AS requester_name, du.full_name AS driver_name, d.vehicle_type
     FROM transport_bookings tb
     INNER JOIN users req ON req.id = tb.requester_id
     LEFT JOIN drivers d ON d.id = tb.driver_id
     LEFT JOIN users du ON du.id = d.user_id
     ORDER BY tb.created_at DESC"
)->fetchAll();

$pageTitle = 'Transport Bookings — BuildBack Admin';
$sidebarActive = 'admin_bookings';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
      <div>
        <span class="eyebrow">Logistics Oversight</span>
        <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 0;">All Transportation Bookings</h1>
      </div>
      <a href="<?= BASE_URL ?>/pages/reviews.php?type=driver" class="btn btn-secondary btn-sm">View Driver Feedback &rarr;</a>
    </div>
    <div class="bb-table-wrap">
      <table class="bb-table">
        <thead><tr><th>Code</th><th>Material &amp; Route</th><th>Requester</th><th>Driver</th><th>Fare</th><th>Payment</th><th>Status</th><th>View</th></tr></thead>
        <tbody>
          <?php foreach ($bookings as $b): ?>
            <tr>
              <td><strong><?= e($b['booking_code']) ?></strong></td>
              <td><?= e($b['material_summary']) ?><div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($b['pickup_address']) ?> &rarr; <?= e($b['delivery_address']) ?></div></td>
              <td><?= e($b['requester_name']) ?></td>
              <td><?= e($b['driver_name'] ? ($b['driver_name'] . ' (' . $b['vehicle_type'] . ')') : 'Unassigned') ?></td>
              <td><strong><?= format_currency($b['agreed_fare'] ?? $b['proposed_fare']) ?></strong></td>
              <td>
                <?php $bpSt = $b['payment_status'] ?? 'unpaid'; ?>
                <span class="badge <?= status_badge_class($bpSt) ?>"><?= e(ucwords(str_replace('_', ' ', $bpSt))) ?></span>
                <div style="font-size:0.74rem;color:var(--bb-muted);"><?= e($b['payment_method'] ?? 'Cash') ?></div>
              </td>
              <td><span class="badge <?= status_badge_class($b['status']) ?>"><?= e($b['status']) ?></span></td>
              <td><a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$b['id'] ?>" class="btn btn-secondary btn-sm">Details</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

