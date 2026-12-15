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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $driverId = $_POST['driver_id'] !== '' ? (int)$_POST['driver_id'] : null;
    $matId = $_POST['material_id'] !== '' ? (int)$_POST['material_id'] : null;
    $txId = $_POST['transaction_id'] !== '' ? (int)$_POST['transaction_id'] : null;
    $pickup = trim($_POST['pickup_address'] ?? '');
    $delivery = trim($_POST['delivery_address'] ?? '');
    $summary = trim($_POST['material_summary'] ?? '');
    $weight = trim($_POST['estimated_weight'] ?? '');
    $date = $_POST['expected_delivery_date'] ?? date('Y-m-d', strtotime('+2 days'));
    $fare = (float)($_POST['proposed_fare'] ?? 0);

    if ($pickup === '' || $delivery === '' || $summary === '' || $fare <= 0) {
        set_flash('error', 'Please fill pickup, delivery, material details, and proposed fare.');
        redirect(BASE_URL . '/transport/book.php');
    }

    $code = 'TR-BB-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $stmt = $pdo->prepare(
        "INSERT INTO transport_bookings (booking_code, transaction_id, material_id, requester_id, driver_id, pickup_address, delivery_address, material_summary, estimated_weight, expected_delivery_date, proposed_fare, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Requested')"
    );
    $stmt->execute([$code, $txId, $matId, $uid, $driverId, $pickup, $delivery, $summary, $weight ?: null, $date, $fare]);
    $bookingId = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO transport_offers (booking_id, offered_by, offered_role, fare_amount, message) VALUES (?, ?, 'requester', ?, 'Initial proposed transport fare')")
        ->execute([$bookingId, $uid, $fare]);

    if ($driverId) {
        $drvUserId = (int)$pdo->query("SELECT user_id FROM drivers WHERE id = {$driverId}")->fetchColumn();
        if ($drvUserId) {
            create_notification($drvUserId, 'transport_request', 'New Transport Booking Request', $user['full_name'] . ' requested transport (' . $code . ') for ' . format_currency($fare), BASE_URL . '/transport/view.php?id=' . $bookingId);
        }
    }

    set_flash('success', 'Transportation booking created! Track status and negotiate fare below.');
    redirect(BASE_URL . '/transport/view.php?id=' . $bookingId);
}

$drivers = $pdo->query("SELECT d.id, d.vehicle_type, d.vehicle_capacity, d.base_rate, d.availability_status, u.full_name, u.city FROM drivers d INNER JOIN users u ON u.id = d.user_id ORDER BY d.availability_status='Available' DESC")->fetchAll();

// User's past bookings
$myBookings = $pdo->prepare(
    "SELECT tb.*, u.full_name AS driver_name, d.vehicle_type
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
      <p style="color:var(--bb-muted);margin:0 0 20px;">Choose a specific driver or broadcast to available drivers, and negotiate the delivery fare.</p>

      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="material_id" value="<?= $preMaterialId ?: '' ?>">
        <input type="hidden" name="transaction_id" value="<?= $preTxId ?: '' ?>">
        <div class="bb-grid bb-grid-2">
          <div class="form-group">
            <label class="form-label">Select Driver (or leave open to any driver)</label>
            <select name="driver_id" class="form-select">
              <option value="">Open Request (Any Available Driver)</option>
              <?php foreach ($drivers as $d): ?>
                <option value="<?= (int)$d['id'] ?>" <?= $preDriverId === (int)$d['id'] ? 'selected' : '' ?>>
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
            <label class="form-label">Pickup Location</label>
            <input type="text" name="pickup_address" class="form-control" required value="<?= e($preMaterial ? ($preMaterial['location_address'] . ', ' . $preMaterial['city']) : '') ?>" placeholder="Site / warehouse pickup address">
          </div>
          <div class="form-group">
            <label class="form-label">Delivery Location</label>
            <input type="text" name="delivery_address" class="form-control" required value="<?= e($user['address'] ? ($user['address'] . ', ' . $user['city']) : '') ?>" placeholder="Destination construction site">
          </div>
          <div class="form-group">
            <label class="form-label">Material Details</label>
            <input type="text" name="material_summary" class="form-control" required value="<?= e($preMaterial ? ($preMaterial['title'] . ' (' . $preMaterial['available_stock'] . ' ' . $preMaterial['unit'] . ')') : '') ?>" placeholder="e.g., 2000 Bricks + 40 Cement Bags">
          </div>
          <div class="form-group">
            <label class="form-label">Estimated Weight / Load</label>
            <input type="text" name="estimated_weight" class="form-control" placeholder="e.g., 2.5 Tons">
          </div>
          <div class="form-group">
            <label class="form-label">Proposed Transport Fare (₹)</label>
            <input type="number" step="0.01" name="proposed_fare" class="form-control" required value="1200">
          </div>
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
                  <td><a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$b['id'] ?>" class="btn btn-secondary btn-sm">Track &amp; Negotiate</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

