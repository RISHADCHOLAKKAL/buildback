<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$dStmt = $pdo->prepare('SELECT * FROM drivers WHERE user_id = ? LIMIT 1');
$dStmt->execute([$uid]);
$driver = $dStmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $fullName = trim($_POST['full_name'] ?? $user['full_name']);
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $licenseNo = trim($_POST['license_number'] ?? '');
    $licenseExp = $_POST['license_expiry'] ?: null;
    $vehicleType = $_POST['vehicle_type'] ?? 'Mini Truck';
    $vehicleReg = strtoupper(trim($_POST['vehicle_registration'] ?? ''));
    $vehicleCap = trim($_POST['vehicle_capacity'] ?? '');
    $baseRate = (float)($_POST['base_rate'] ?? 500);
    $serviceArea = trim($_POST['service_area'] ?? '');

    if ($licenseNo === '' || $vehicleReg === '' || $vehicleCap === '') {
        set_flash('error', 'License number, vehicle registration, and capacity are required.');
        redirect(BASE_URL . '/driver/register_driver.php');
    }

    $vehicleImages = $driver ? (json_decode((string)$driver['vehicle_images'], true) ?: []) : [];
    if (!empty($_FILES['vehicle_images']['name'][0])) {
        $cnt = count($_FILES['vehicle_images']['name']);
        for ($i = 0; $i < $cnt; $i++) {
            if (empty($_FILES['vehicle_images']['name'][$i])) continue;
            $single = [
                'name' => $_FILES['vehicle_images']['name'][$i],
                'type' => $_FILES['vehicle_images']['type'][$i],
                'tmp_name' => $_FILES['vehicle_images']['tmp_name'][$i],
                'error' => $_FILES['vehicle_images']['error'][$i],
                'size' => $_FILES['vehicle_images']['size'][$i],
            ];
            $up = handle_file_upload($single, 'vehicles');
            if (isset($up['path'])) $vehicleImages[] = $up['path'];
        }
    }

    // Update user contact info & role if switching to driver
    $pdo->prepare('UPDATE users SET full_name=?, phone=?, address=?, city=? WHERE id=?')
        ->execute([$fullName, $phone, $address, $city, $uid]);

    if ($driver) {
        $pdo->prepare(
            'UPDATE drivers SET license_number=?, license_expiry=?, vehicle_type=?, vehicle_registration=?, vehicle_capacity=?, vehicle_images=?, base_rate=?, service_area=? WHERE user_id=?'
        )->execute([
            $licenseNo, $licenseExp, $vehicleType, $vehicleReg, $vehicleCap,
            json_encode($vehicleImages), $baseRate, $serviceArea, $uid
        ]);
    } else {
        $pdo->prepare(
            'INSERT INTO drivers (user_id, license_number, license_expiry, vehicle_type, vehicle_registration, vehicle_capacity, vehicle_images, base_rate, service_area)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uid, $licenseNo, $licenseExp, $vehicleType, $vehicleReg, $vehicleCap,
            json_encode($vehicleImages), $baseRate, $serviceArea
        ]);
    }

    // Optional verification document upload
    if (!empty($_FILES['verification_doc']['name'])) {
        $docUp = handle_file_upload($_FILES['verification_doc'], 'verifications', true);
        if (isset($docUp['path'])) {
            $pdo->prepare(
                "INSERT INTO user_verifications (user_id, verification_type, document_type, document_number, document_file, notes)
                 VALUES (?, 'driver', 'Driving License & RC', ?, ?, 'Submitted via Driver Registration')"
            )->execute([$uid, $licenseNo . ' / ' . $vehicleReg, $docUp['path']]);
        }
    }

    set_flash('success', 'Driver & vehicle details saved successfully!');
    redirect(BASE_URL . '/driver/dashboard.php');
}

$pageTitle = 'Driver & Vehicle Registration — BuildBack';
$sidebarActive = 'driver_profile';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div class="bb-card bb-card-body" style="padding:28px;">
      <span class="eyebrow">Driver Onboarding</span>
      <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 6px;">Driver &amp; Vehicle Profile</h1>
      <p style="color:var(--bb-muted);margin:0 0 20px;">Register your driving license, vehicle capacity, photos, and verification documents.</p>

      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="bb-grid bb-grid-2">
          <div class="form-group">
            <label class="form-label">Full Name</label>
            <input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Phone Number</label>
            <input type="text" name="phone" class="form-control" value="<?= e($user['phone']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Address</label>
            <input type="text" name="address" class="form-control" value="<?= e($user['address']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">City</label>
            <input type="text" name="city" class="form-control" value="<?= e($user['city']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Driving Licence Number</label>
            <input type="text" name="license_number" class="form-control" value="<?= e($driver['license_number'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Licence Expiry Date</label>
            <input type="date" name="license_expiry" class="form-control" value="<?= e($driver['license_expiry'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Vehicle Type</label>
            <select name="vehicle_type" class="form-select" required>
              <?php foreach (['Lorry', 'Mini Truck', 'Pickup Van', 'Tipper', 'Tractor', 'Other'] as $vt): ?>
                <option value="<?= $vt ?>" <?= ($driver['vehicle_type'] ?? '') === $vt ? 'selected' : '' ?>><?= $vt ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Vehicle Registration Number</label>
            <input type="text" name="vehicle_registration" class="form-control" value="<?= e($driver['vehicle_registration'] ?? '') ?>" required placeholder="e.g., KA-01-MG-4521">
          </div>
          <div class="form-group">
            <label class="form-label">Vehicle Capacity</label>
            <input type="text" name="vehicle_capacity" class="form-control" value="<?= e($driver['vehicle_capacity'] ?? '') ?>" required placeholder="e.g., 3.5 Tons">
          </div>
          <div class="form-group">
            <label class="form-label">Base Starting Rate (₹)</label>
            <input type="number" step="0.01" name="base_rate" class="form-control" value="<?= e($driver['base_rate'] ?? '800') ?>">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Service Area / Covered Routes</label>
          <input type="text" name="service_area" class="form-control" value="<?= e($driver['service_area'] ?? '') ?>" placeholder="e.g., Bengaluru Metro, Whitefield, Electronic City">
        </div>
        <div class="bb-grid bb-grid-2">
          <div class="form-group">
            <label class="form-label">Vehicle Photos (Multiple allowed)</label>
            <input type="file" name="vehicle_images[]" class="form-control" multiple accept="image/*">
          </div>
          <div class="form-group">
            <label class="form-label">Verification Document (Driving License / RC PDF or Image)</label>
            <input type="file" name="verification_doc" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf">
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg">Save Driver Profile</button>
      </form>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

