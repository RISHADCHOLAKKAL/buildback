<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$city = trim($_GET['city'] ?? '');
$vType = trim($_GET['vehicle_type'] ?? '');
$onlyAvail = !empty($_GET['available']);

$where = ['1=1'];
$params = [];
if ($city !== '') {
    $where[] = '(u.city LIKE ? OR d.service_area LIKE ?)';
    $params[] = '%' . $city . '%';
    $params[] = '%' . $city . '%';
}
if ($vType !== '') {
    $where[] = 'd.vehicle_type = ?';
    $params[] = $vType;
}
if ($onlyAvail) {
    $where[] = "d.availability_status = 'Available'";
}

$stmt = db()->prepare(
    "SELECT d.*, u.full_name, u.city, u.phone, u.driver_verified, u.latitude, u.longitude,
            (SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.target_user_id = u.id AND r.review_type = 'driver') AS avg_rating,
            (SELECT COUNT(*) FROM reviews r WHERE r.target_user_id = u.id AND r.review_type = 'driver') AS review_count
     FROM drivers d
     INNER JOIN users u ON u.id = d.user_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY FIELD(d.availability_status, 'Available', 'Busy', 'Offline'), d.total_deliveries DESC"
);
$stmt->execute($params);
$drivers = $stmt->fetchAll();

$pageTitle = 'Transport & Driver Directory — BuildBack';
$activeNav = 'drivers';
$sidebarActive = 'transport_book';
require_once __DIR__ . '/../includes/header.php';
?>
<?php if (current_user()): ?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="min-width:0;">
<?php else: ?>
<main class="bb-container bb-page-shell">
<?php endif; ?>
  <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:14px;margin-bottom:20px;">
    <div>
      <span class="eyebrow">Logistics Network</span>
      <h1 class="font-display" style="font-size:2rem;margin:6px 0 4px;">Nearby Construction Transport Drivers</h1>
      <p style="margin:0;color:var(--bb-muted);">Discover verified tippers, mini trucks, and pickup vans and negotiate transport fares directly.</p>
    </div>
    <a href="<?= BASE_URL ?>/transport/book.php" class="btn btn-primary">+ Book Transportation</a>
  </div>

  <form method="get" class="bb-card bb-card-body" style="margin-bottom:22px;display:flex;gap:12px;flex-wrap:wrap;align-items:end;">
    <div style="flex:1;min-width:180px;">
      <label class="form-label">City / Service Area</label>
      <input type="text" name="city" class="form-control" value="<?= e($city) ?>" placeholder="e.g., Bengaluru, Pune">
    </div>
    <div style="width:200px;">
      <label class="form-label">Vehicle Type</label>
      <select name="vehicle_type" class="form-select">
        <option value="">All Vehicles</option>
        <?php foreach (['Lorry', 'Mini Truck', 'Pickup Van', 'Tipper', 'Tractor', 'Other'] as $vt): ?>
          <option value="<?= $vt ?>" <?= $vType === $vt ? 'selected' : '' ?>><?= $vt ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <label style="display:flex;align-items:center;gap:6px;font-weight:600;font-size:0.88rem;padding-bottom:10px;">
      <input type="checkbox" name="available" value="1" <?= $onlyAvail ? 'checked' : '' ?>> Available Now
    </label>
    <button type="submit" class="btn btn-primary btn-sm">Filter Drivers</button>
  </form>

  <div class="bb-grid bb-grid-3">
    <?php foreach ($drivers as $d): ?>
      <div class="bb-card bb-card-body" style="display:flex;flex-direction:column;gap:10px;">
        <div style="display:flex;justify-content:space-between;align-items:start;">
          <div>
            <span class="badge badge-sand"><?= e($d['vehicle_type']) ?></span>
            <?php if ($d['driver_verified']): ?><span class="badge badge-green">Verified</span><?php endif; ?>
          </div>
          <span class="badge <?= $d['availability_status'] === 'Available' ? 'badge-green' : ($d['availability_status'] === 'Busy' ? 'badge-sand' : 'badge-neutral') ?>">
            <?= e($d['availability_status']) ?>
          </span>
        </div>
        <div>
          <h3 style="margin:4px 0 2px;font-size:1.12rem;"><?= e($d['full_name']) ?></h3>
          <div style="font-size:0.84rem;color:var(--bb-muted);"><?= e($d['city']) ?> &bull; Reg: <?= e($d['vehicle_registration']) ?></div>
        </div>
        <div style="font-size:0.86rem;">
          <div>Capacity: <strong><?= e($d['vehicle_capacity']) ?></strong></div>
          <div>Service Area: <?= e($d['service_area'] ?: $d['city']) ?></div>
          <div>Rating: <strong>&#9733; <?= e($d['avg_rating'] ?: number_format((float)$d['rating_avg'], 1)) ?></strong> (<?= (int)$d['review_count'] ?> reviews &bull; <?= (int)$d['total_deliveries'] ?> deliveries)</div>
        </div>
        <div style="margin-top:auto;padding-top:12px;border-top:1px solid #F1F3F5;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
          <div>
            <div style="font-size:0.72rem;color:var(--bb-muted);text-transform:uppercase;">Starting Rate</div>
            <strong style="color:var(--bb-green-text);font-size:1.08rem;"><?= format_currency($d['base_rate']) ?></strong>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <?php if (!current_user() || ((int)current_user()['id'] !== (int)$d['user_id'] && current_user()['role'] !== 'admin')): ?>
              <a href="<?= BASE_URL ?>/chat/start.php?driver_id=<?= (int)$d['id'] ?>" class="btn btn-secondary btn-sm">Message</a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/transport/book.php?driver_id=<?= (int)$d['id'] ?>" class="btn btn-primary btn-sm">Request Driver &rarr;</a>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php if (current_user()): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

