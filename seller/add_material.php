<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role(['seller', 'admin']);
$uid = (int)$user['id'];
$categories = get_active_categories();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $title = trim($_POST['title'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $quantity = (float)($_POST['quantity'] ?? 0);
    $stock = (float)($_POST['available_stock'] ?? $quantity);
    $unit = trim($_POST['unit'] ?? 'Units');
    $expectedPrice = (float)($_POST['expected_price'] ?? 0);
    $originalPrice = $_POST['original_price'] !== '' ? (float)$_POST['original_price'] : null;
    $ageMonths = $_POST['material_age_months'] !== '' ? (int)$_POST['material_age_months'] : null;
    $condition = $_POST['material_condition'] ?? 'Good';
    $address = trim($_POST['location_address'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $lat = $_POST['latitude'] !== '' ? (float)$_POST['latitude'] : null;
    $lng = $_POST['longitude'] !== '' ? (float)$_POST['longitude'] : null;

    if (strlen($title) < 3) $errors[] = 'Please provide a descriptive material title.';
    if ($categoryId <= 0) $errors[] = 'Please select a category.';
    if ($quantity <= 0 || $stock < 0) $errors[] = 'Quantity and stock must be valid positive numbers.';
    if ($expectedPrice <= 0) $errors[] = 'Expected price must be greater than zero.';
    if (!in_array($condition, ['New', 'Good', 'Average', 'Damaged'], true)) $condition = 'Good';
    if ($address === '' || $city === '') $errors[] = 'Location address and city are required.';

    if (empty($errors)) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $slug = slugify($title) . '-' . time();
            $stmt = $pdo->prepare(
                'INSERT INTO materials (seller_id, category_id, title, slug, description, quantity, available_stock, unit, expected_price, original_price, material_age_months, material_condition, status, location_address, city, state, latitude, longitude)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $uid, $categoryId, $title, $slug, $description, $quantity, $stock, $unit,
                $expectedPrice, $originalPrice, $ageMonths, $condition, 'Available',
                $address, $city, $state ?: null, $lat, $lng
            ]);
            $matId = (int)$pdo->lastInsertId();

            // Handle multiple image uploads
            if (!empty($_FILES['images']['name'][0])) {
                $imgStmt = $pdo->prepare('INSERT INTO material_images (material_id, image_path, is_primary, sort_order) VALUES (?, ?, ?, ?)');
                $count = count($_FILES['images']['name']);
                $uploadedOrder = 0;
                for ($i = 0; $i < $count; $i++) {
                    if (empty($_FILES['images']['name'][$i])) continue;
                    $singleFile = [
                        'name' => $_FILES['images']['name'][$i],
                        'type' => $_FILES['images']['type'][$i],
                        'tmp_name' => $_FILES['images']['tmp_name'][$i],
                        'error' => $_FILES['images']['error'][$i],
                        'size' => $_FILES['images']['size'][$i],
                    ];
                    $up = handle_file_upload($singleFile, 'materials');
                    if (isset($up['path'])) {
                        $imgStmt->execute([$matId, $up['path'], $uploadedOrder === 0 ? 1 : 0, $uploadedOrder]);
                        $uploadedOrder++;
                    }
                }
            }

            $pdo->commit();

            // Trigger matching availability alerts
            trigger_availability_alerts([
                'id' => $matId,
                'seller_id' => $uid,
                'category_id' => $categoryId,
                'title' => $title,
                'city' => $city,
                'expected_price' => $expectedPrice,
            ]);

            set_flash('success', 'Material listing published successfully!');
            redirect(BASE_URL . '/marketplace/detail.php?id=' . $matId);
        } catch (Throwable $e) {
            $pdo->rollBack();
            $errors[] = 'Failed to save material listing: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Add Material Listing — BuildBack';
$sidebarActive = 'add_material';
$includeLeaflet = true;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div class="bb-card bb-card-body" style="padding:28px;">
      <span class="eyebrow">Sell Surplus Material</span>
      <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 6px;">Add Construction Material Listing</h1>
      <p style="color:var(--bb-muted);margin:0 0 20px;">Upload clear photos, specify accurate quantities, and pin your site location.</p>

      <?php if ($errors): ?>
        <div class="bb-alert bb-alert-error"><div><?php foreach ($errors as $eMsg) echo '<div>' . e($eMsg) . '</div>'; ?></div></div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="bb-grid bb-grid-2">
          <div class="form-group">
            <label class="form-label">Material Name / Title</label>
            <input type="text" name="title" class="form-control" required placeholder="e.g., Surplus Red Clay Bricks (2000 pcs)">
          </div>
          <div class="form-group">
            <label class="form-label">Category</label>
            <select name="category_id" class="form-select" required>
              <option value="">Select Category...</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" data-unit="<?= e($c['default_unit']) ?>"><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Quantity</label>
            <input type="number" step="0.01" name="quantity" class="form-control" required value="1">
          </div>
          <div class="form-group">
            <label class="form-label">Available Stock</label>
            <input type="number" step="0.01" name="available_stock" class="form-control" required value="1">
          </div>
          <div class="form-group">
            <label class="form-label">Unit</label>
            <input type="text" name="unit" id="matUnitInput" class="form-control" required value="Units" placeholder="Pieces, Bags, Kg, Tons, Sq.Ft">
          </div>
          <div class="form-group">
            <label class="form-label">Material Condition</label>
            <select name="material_condition" class="form-select" required>
              <option value="New">New</option>
              <option value="Good" selected>Good</option>
              <option value="Average">Average</option>
              <option value="Damaged">Damaged</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Expected Resale Price (₹)</label>
            <input type="number" step="0.01" name="expected_price" class="form-control" required placeholder="e.g., 14500">
          </div>
          <div class="form-group">
            <label class="form-label">Original / Retail Price (₹, Optional - helps ML estimator)</label>
            <input type="number" step="0.01" name="original_price" class="form-control" placeholder="e.g., 21000">
          </div>
          <div class="form-group">
            <label class="form-label">Age of Material in Months (Optional)</label>
            <input type="number" name="material_age_months" class="form-control" min="0" placeholder="e.g., 3">
          </div>
          <div class="form-group">
            <label class="form-label">Upload Multiple Product Images (JPG/PNG/WebP)</label>
            <input type="file" name="images[]" class="form-control" multiple accept="image/*">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Description, Dimensions &amp; Storage Conditions</label>
          <textarea name="description" class="form-control" required placeholder="Describe brand, grade, dimensions, and any visible wear..."></textarea>
        </div>

        <div class="bb-grid bb-grid-3">
          <div class="form-group">
            <label class="form-label">Site / Pickup Address</label>
            <input type="text" name="location_address" class="form-control" required value="<?= e($user['address']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">City</label>
            <input type="text" name="city" class="form-control" required value="<?= e($user['city']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">State</label>
            <input type="text" name="state" class="form-control" value="<?= e($user['state']) ?>">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Pin Material Pickup Location on Map (Click map to set Latitude/Longitude)</label>
          <div id="addPickerMap" style="height:240px;border-radius:14px;border:1px solid var(--bb-border);margin-bottom:10px;"></div>
          <div class="bb-grid bb-grid-2">
            <input type="number" step="0.000001" name="latitude" id="latField" class="form-control" value="<?= e($user['latitude'] ?? '12.9716') ?>" placeholder="Latitude">
            <input type="number" step="0.000001" name="longitude" id="lngField" class="form-control" value="<?= e($user['longitude'] ?? '77.5946') ?>" placeholder="Longitude">
          </div>
        </div>

        <div style="display:flex;gap:12px;margin-top:16px;">
          <button type="submit" class="btn btn-primary btn-lg">Publish Material Listing &rarr;</button>
          <a href="<?= BASE_URL ?>/seller/listings.php" class="btn btn-secondary btn-lg">Cancel</a>
        </div>
      </form>
    </div>
  </main>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const catSelect = document.querySelector('select[name="category_id"]');
  const unitInput = document.getElementById('matUnitInput');
  catSelect?.addEventListener('change', () => {
    const opt = catSelect.options[catSelect.selectedIndex];
    if (opt && opt.dataset.unit) unitInput.value = opt.dataset.unit;
  });

  const latEl = document.getElementById('latField');
  const lngEl = document.getElementById('lngField');
  const startLat = parseFloat(latEl.value) || 12.9716;
  const startLng = parseFloat(lngEl.value) || 77.5946;
  const map = L.map('addPickerMap').setView([startLat, startLng], 11);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(map);
  const marker = L.marker([startLat, startLng], { draggable: true }).addTo(map);
  marker.on('dragend', () => {
    const p = marker.getLatLng();
    latEl.value = p.lat.toFixed(6);
    lngEl.value = p.lng.toFixed(6);
  });
  map.on('click', (e) => {
    marker.setLatLng(e.latlng);
    latEl.value = e.latlng.lat.toFixed(6);
    lngEl.value = e.latlng.lng.toFixed(6);
  });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

