<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role(['seller', 'admin']);
$uid = (int)$user['id'];
$pdo = db();
$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM materials WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$mat = $stmt->fetch();
if (!$mat || ($user['role'] !== 'admin' && (int)$mat['seller_id'] !== $uid)) {
    set_flash('error', 'Listing not found or unauthorized.');
    redirect(BASE_URL . '/seller/listings.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete_image') {
        $imgId = (int)($_POST['image_id'] ?? 0);
        $pdo->prepare('DELETE FROM material_images WHERE id = ? AND material_id = ?')->execute([$imgId, $id]);
        set_flash('info', 'Image removed.');
        redirect(BASE_URL . '/seller/edit_material.php?id=' . $id);
    }

    $title = trim($_POST['title'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $quantity = (float)($_POST['quantity'] ?? 1);
    $stock = (float)($_POST['available_stock'] ?? $quantity);
    $unit = trim($_POST['unit'] ?? 'Units');
    $expectedPrice = (float)($_POST['expected_price'] ?? 0);
    $originalPrice = $_POST['original_price'] !== '' ? (float)$_POST['original_price'] : null;
    $ageMonths = $_POST['material_age_months'] !== '' ? (int)$_POST['material_age_months'] : null;
    $condition = $_POST['material_condition'] ?? 'Good';
    $status = $_POST['status'] ?? 'Available';
    $address = trim($_POST['location_address'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $lat = $_POST['latitude'] !== '' ? (float)$_POST['latitude'] : null;
    $lng = $_POST['longitude'] !== '' ? (float)$_POST['longitude'] : null;

    $upd = $pdo->prepare(
        'UPDATE materials SET title=?, category_id=?, description=?, quantity=?, available_stock=?, unit=?, expected_price=?, original_price=?, material_age_months=?, material_condition=?, status=?, location_address=?, city=?, state=?, latitude=?, longitude=? WHERE id=?'
    );
    $upd->execute([
        $title, $categoryId, $description, $quantity, $stock, $unit,
        $expectedPrice, $originalPrice, $ageMonths, $condition, $status,
        $address, $city, $state ?: null, $lat, $lng, $id
    ]);

    if (!empty($_FILES['images']['name'][0])) {
        $imgStmt = $pdo->prepare('INSERT INTO material_images (material_id, image_path, is_primary, sort_order) VALUES (?, ?, ?, ?)');
        $hasPrimary = (int)$pdo->query("SELECT COUNT(*) FROM material_images WHERE material_id = {$id} AND is_primary = 1")->fetchColumn();
        $count = count($_FILES['images']['name']);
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
                $isPrim = ($hasPrimary === 0 && $i === 0) ? 1 : 0;
                $imgStmt->execute([$id, $up['path'], $isPrim, $i + 10]);
            }
        }
    }

    set_flash('success', 'Material listing updated.');
    redirect(BASE_URL . '/seller/listings.php');
}

$categories = get_active_categories();
$imgs = $pdo->prepare('SELECT * FROM material_images WHERE material_id = ? ORDER BY is_primary DESC, sort_order ASC');
$imgs->execute([$id]);
$images = $imgs->fetchAll();

$pageTitle = 'Edit Material — BuildBack';
$sidebarActive = 'my_listings';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div class="bb-card bb-card-body" style="padding:28px;">
      <span class="eyebrow">Manage Listing</span>
      <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 18px;">Edit Material: <?= e($mat['title']) ?></h1>

      <?php if ($images): ?>
        <div style="margin-bottom:20px;">
          <label class="form-label">Current Images</label>
          <div style="display:flex;gap:12px;flex-wrap:wrap;">
            <?php foreach ($images as $im): ?>
              <div style="position:relative;border:1px solid var(--bb-border);border-radius:12px;padding:6px;background:var(--bb-surface);">
                <img src="<?= asset_url($im['image_path']) ?>" style="width:96px;height:72px;object-fit:cover;border-radius:8px;">
                <form method="post" style="margin-top:4px;text-align:center;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_image">
                  <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                  <button type="submit" class="btn btn-ghost btn-sm" style="padding:2px 8px;font-size:0.74rem;color:#DC2626;">Remove</button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="bb-grid bb-grid-2">
          <div class="form-group">
            <label class="form-label">Title</label>
            <input type="text" name="title" class="form-control" value="<?= e($mat['title']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Category</label>
            <select name="category_id" class="form-select" required>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= (int)$mat['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Total Quantity</label>
            <input type="number" step="0.01" name="quantity" class="form-control" value="<?= e($mat['quantity']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Available Stock</label>
            <input type="number" step="0.01" name="available_stock" class="form-control" value="<?= e($mat['available_stock']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Unit</label>
            <input type="text" name="unit" class="form-control" value="<?= e($mat['unit']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Condition</label>
            <select name="material_condition" class="form-select">
              <?php foreach (['New', 'Good', 'Average', 'Damaged'] as $cond): ?>
                <option value="<?= $cond ?>" <?= $mat['material_condition'] === $cond ? 'selected' : '' ?>><?= $cond ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <?php foreach (['Available', 'Reserved', 'Sold', 'Inactive'] as $st): ?>
                <option value="<?= $st ?>" <?= $mat['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Expected Price (₹)</label>
            <input type="number" step="0.01" name="expected_price" class="form-control" value="<?= e($mat['expected_price']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Original Price (₹)</label>
            <input type="number" step="0.01" name="original_price" class="form-control" value="<?= e($mat['original_price']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Age (Months)</label>
            <input type="number" name="material_age_months" class="form-control" value="<?= e($mat['material_age_months']) ?>">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Description</label>
          <textarea name="description" class="form-control" required><?= e($mat['description']) ?></textarea>
        </div>
        <div class="bb-grid bb-grid-3">
          <div class="form-group"><label class="form-label">Address</label><input type="text" name="location_address" class="form-control" value="<?= e($mat['location_address']) ?>" required></div>
          <div class="form-group"><label class="form-label">City</label><input type="text" name="city" class="form-control" value="<?= e($mat['city']) ?>" required></div>
          <div class="form-group"><label class="form-label">State</label><input type="text" name="state" class="form-control" value="<?= e($mat['state']) ?>"></div>
        </div>
        <div class="bb-grid bb-grid-2">
          <div class="form-group"><label class="form-label">Latitude</label><input type="number" step="0.000001" name="latitude" class="form-control" value="<?= e($mat['latitude']) ?>"></div>
          <div class="form-group"><label class="form-label">Longitude</label><input type="number" step="0.000001" name="longitude" class="form-control" value="<?= e($mat['longitude']) ?>"></div>
        </div>
        <div class="form-group">
          <label class="form-label">Add More Images</label>
          <input type="file" name="images[]" class="form-control" multiple accept="image/*">
        </div>
        <div style="display:flex;gap:12px;">
          <button type="submit" class="btn btn-primary">Save Changes</button>
          <a href="<?= BASE_URL ?>/seller/listings.php" class="btn btn-secondary">Back</a>
        </div>
      </form>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

