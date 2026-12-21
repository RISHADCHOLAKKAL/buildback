<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/material_specs.php';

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

$categorySpecsMap = get_category_spec_definitions();
$existingSpecs = parse_material_specs($mat['specs_json'] ?? null);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete_image') {
        $imgId = (int)($_POST['image_id'] ?? 0);
        $pdo->prepare('DELETE FROM material_images WHERE id = ? AND material_id = ?')->execute([$imgId, $id]);
        // Ensure at least one image stays primary if images remain
        $hasP = (int)$pdo->query("SELECT COUNT(*) FROM material_images WHERE material_id = {$id} AND is_primary = 1")->fetchColumn();
        if ($hasP === 0) {
            $firstId = (int)$pdo->query("SELECT id FROM material_images WHERE material_id = {$id} ORDER BY sort_order ASC, id ASC LIMIT 1")->fetchColumn();
            if ($firstId > 0) $pdo->prepare('UPDATE material_images SET is_primary = 1 WHERE id = ?')->execute([$firstId]);
        }
        set_flash('info', 'Image removed.');
        redirect(BASE_URL . '/seller/edit_material.php?id=' . $id);
    }

    if ($action === 'set_primary_image') {
        $imgId = (int)($_POST['image_id'] ?? 0);
        $pdo->prepare('UPDATE material_images SET is_primary = 0 WHERE material_id = ?')->execute([$id]);
        $pdo->prepare('UPDATE material_images SET is_primary = 1 WHERE id = ? AND material_id = ?')->execute([$imgId, $id]);
        set_flash('success', 'Primary cover image updated.');
        redirect(BASE_URL . '/seller/edit_material.php?id=' . $id);
    }

    $title = trim($_POST['title'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $quantity = (float)($_POST['quantity'] ?? 0);
    $unit = trim($_POST['unit'] ?? 'Units');
    $sellingPrice = (float)($_POST['expected_price'] ?? 0);
    $originalPrice = ($_POST['original_price'] ?? '') !== '' ? (float)$_POST['original_price'] : null;
    $ageMonths = ($_POST['material_age_months'] ?? '') !== '' ? max(0, (int)$_POST['material_age_months']) : null;
    $condition = $_POST['material_condition'] ?? 'Good';
    $status = $_POST['status'] ?? 'Available';
    $address = trim($_POST['location_address'] ?? '');
    $locality = trim($_POST['locality'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');
    $lat = ($_POST['latitude'] ?? '') !== '' ? (float)$_POST['latitude'] : null;
    $lng = ($_POST['longitude'] ?? '') !== '' ? (float)$_POST['longitude'] : null;

    $brand = trim($_POST['brand'] ?? '');
    $grade = trim($_POST['grade'] ?? '');
    $dimensions = trim($_POST['dimensions'] ?? '');
    $minOrderQty = ($_POST['min_order_qty'] ?? '') !== '' ? max(0.01, (float)$_POST['min_order_qty']) : 1.0;
    $isNegotiable = !empty($_POST['is_negotiable']);
    $damageDetails = trim($_POST['damage_details'] ?? '');
    $pickupAvailability = trim($_POST['pickup_availability'] ?? 'Weekdays (9 AM – 6 PM)');
    $loadingAssistance = trim($_POST['loading_assistance'] ?? 'Self-Loading by Buyer');
    $deliveryPref = trim($_POST['delivery_preference'] ?? 'Buyer Arranges Transport');

    $catSpecsPosted = [];
    if (isset($_POST['cat_specs']) && is_array($_POST['cat_specs'])) {
        foreach ($_POST['cat_specs'] as $k => $v) {
            $val = trim((string)$v);
            if ($val !== '') $catSpecsPosted[preg_replace('/[^a-z0-9_]/i', '', (string)$k)] = $val;
        }
    }

    if (strlen($title) < 3) $errors[] = 'Material name must be at least 3 characters.';
    if ($categoryId <= 0) $errors[] = 'Please select a category.';
    if ($quantity <= 0) $errors[] = 'Total quantity must be greater than zero.';
    if ($sellingPrice <= 0) $errors[] = 'Selling price must be greater than zero.';
    if (!in_array($condition, ['New', 'Good', 'Average', 'Damaged'], true)) $condition = 'Good';
    if (!in_array($status, ['Available', 'Reserved', 'Sold', 'Inactive'], true)) $status = 'Available';
    if ($address === '' || $city === '') $errors[] = 'Address and city are required.';
    if ($pincode !== '' && !preg_match('/^[0-9]{4,10}$/', $pincode)) $errors[] = 'Please enter a valid PIN code.';

    if (empty($errors)) {
        // Automatically recalculate remaining stock from total quantity - confirmed/completed orders
        $remainingStock = calculate_remaining_stock($id, $quantity);
        $specs = [
            'brand' => $brand,
            'grade' => $grade,
            'dimensions' => $dimensions,
            'min_order_qty' => $minOrderQty,
            'is_negotiable' => $isNegotiable,
            'damage_details' => $damageDetails,
            'pickup_availability' => $pickupAvailability,
            'loading_assistance' => $loadingAssistance,
            'delivery_preference' => $deliveryPref,
            'category_specs' => $catSpecsPosted,
        ];

        $upd = $pdo->prepare(
            'UPDATE materials SET title=?, category_id=?, description=?, quantity=?, available_stock=?, unit=?, expected_price=?, original_price=?, material_age_months=?, material_condition=?, status=?, location_address=?, locality=?, city=?, state=?, pincode=?, latitude=?, longitude=?, specs_json=? WHERE id=?'
        );
        $oldPrice = (float)$mat['expected_price'];
        $upd->execute([
            $title, $categoryId, $description, $quantity, $remainingStock, $unit,
            $sellingPrice, $originalPrice, $ageMonths, $condition, $status,
            $address, $locality ?: null, $city, $state ?: null, $pincode ?: null, $lat, $lng,
            json_encode($specs, JSON_UNESCAPED_UNICODE), $id
        ]);

        // Notify wishlisted buyers on price drop (Feature #3)
        if ($sellingPrice < $oldPrice && $status === 'Available') {
            $favUsers = $pdo->prepare('SELECT user_id FROM favorites WHERE material_id = ? AND user_id != ?');
            $favUsers->execute([$id, $uid]);
            $dropPct = round((($oldPrice - $sellingPrice) / max(1.0, $oldPrice)) * 100);
            foreach ($favUsers->fetchAll() as $fu) {
                create_notification(
                    (int)$fu['user_id'],
                    'price_drop',
                    'Price Drop on Saved Material!',
                    sprintf('"%s" dropped %d%% from %s to %s.', $title, $dropPct, format_currency($oldPrice), format_currency($sellingPrice)),
                    BASE_URL . '/marketplace/detail.php?id=' . $id
                );
            }
        }

        if (!empty($_FILES['images']['name'][0])) {
            $imgStmt = $pdo->prepare('INSERT INTO material_images (material_id, image_path, is_primary, sort_order) VALUES (?, ?, ?, ?)');
            $hasPrimary = (int)$pdo->query("SELECT COUNT(*) FROM material_images WHERE material_id = {$id} AND is_primary = 1")->fetchColumn();
            $count = min(8, count($_FILES['images']['name']));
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
                    if ($isPrim) $hasPrimary = 1;
                }
            }
        }

        set_flash('success', 'Material listing updated! Remaining stock recalculated automatically: ' . $remainingStock . ' ' . $unit . '.');
        redirect(BASE_URL . '/seller/listings.php');
    }
}

$categories = get_active_categories();
$imgs = $pdo->prepare('SELECT * FROM material_images WHERE material_id = ? ORDER BY is_primary DESC, sort_order ASC');
$imgs->execute([$id]);
$images = $imgs->fetchAll();

$autoRemaining = calculate_remaining_stock($id, (float)$mat['quantity']);

$pageTitle = 'Edit Material — BuildBack';
$sidebarActive = 'my_listings';
$includeLeaflet = true;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
      <div>
        <span class="eyebrow">Manage Listing</span>
        <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 4px;">Edit: <?= e($mat['title']) ?></h1>
        <p style="color:var(--bb-muted);margin:0;font-size:0.88rem;">
          Auto-calculated remaining stock: <strong><?= e(number_format($autoRemaining, 2)) ?> <?= e($mat['unit']) ?></strong>
          (Total <?= e(number_format((float)$mat['quantity'], 2)) ?> minus confirmed/sold orders).
        </p>
      </div>
      <div style="display:flex;gap:8px;">
        <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= $id ?>" class="btn btn-secondary btn-sm">Preview Listing</a>
        <a href="<?= BASE_URL ?>/seller/listings.php" class="btn btn-secondary btn-sm">&larr; My Listings</a>
      </div>
    </div>

    <?php if ($errors): ?>
      <div class="bb-alert bb-alert-error" style="margin-bottom:18px;">
        <div><?php foreach ($errors as $em) echo '<div>' . e($em) . '</div>'; ?></div>
      </div>
    <?php endif; ?>

    <!-- Existing Images Manager -->
    <?php if ($images): ?>
      <section class="lf-section" style="margin-bottom:20px;">
        <div class="lf-section-head">
          <span class="lf-step-num">&#9733;</span>
          <div>
            <h2>Current Photos (<?= count($images) ?>)</h2>
            <p>Choose which photo appears as the primary cover image, or remove old photos.</p>
          </div>
        </div>
        <div class="lf-preview-grid" style="margin-top:0;">
          <?php foreach ($images as $im): ?>
            <div class="lf-img-card <?= $im['is_primary'] ? 'is-primary' : '' ?>">
              <?php if ($im['is_primary']): ?><span class="lf-img-badge">Primary</span><?php endif; ?>
              <img src="<?= asset_url($im['image_path']) ?>" alt="Listing image">
              <div class="lf-img-actions">
                <?php if (!$im['is_primary']): ?>
                  <form method="post" style="flex:1;margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="set_primary_image">
                    <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                    <button type="submit" style="width:100%;">Primary</button>
                  </form>
                <?php endif; ?>
                <form method="post" style="flex:1;margin:0;" onsubmit="return confirm('Remove this photo?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_image">
                  <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                  <button type="submit" class="danger" style="width:100%;">Remove</button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="lf-shell">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">

      <!-- Section 1: Details & Dynamic Specs -->
      <section class="lf-section">
        <div class="lf-section-head">
          <span class="lf-step-num">1</span>
          <div><h2>Material Details &amp; Specifications</h2><p>Core fields and category-specific attributes.</p></div>
        </div>

        <div class="bb-grid bb-grid-2" style="gap:14px;">
          <div class="form-group"><label class="form-label">Material Name *</label><input type="text" name="title" class="form-control" value="<?= e($mat['title']) ?>" required></div>
          <div class="form-group">
            <label class="form-label">Category *</label>
            <select name="category_id" id="editCategorySelect" class="form-select" required>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" data-name="<?= e($c['name']) ?>" <?= (int)$mat['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Brand</label><input type="text" name="brand" class="form-control" value="<?= e($existingSpecs['brand'] ?? '') ?>"></div>
          <div class="form-group"><label class="form-label">Grade</label><input type="text" name="grade" class="form-control" value="<?= e($existingSpecs['grade'] ?? '') ?>"></div>
          <div class="form-group"><label class="form-label">Size / Dimensions</label><input type="text" name="dimensions" class="form-control" value="<?= e($existingSpecs['dimensions'] ?? '') ?>"></div>
          <div class="form-group">
            <label class="form-label">Listing Status</label>
            <select name="status" class="form-select">
              <?php foreach (['Available', 'Reserved', 'Sold', 'Inactive'] as $st): ?>
                <option value="<?= $st ?>" <?= $mat['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Age (Months)</label><input type="number" name="material_age_months" class="form-control" value="<?= e($mat['material_age_months']) ?>"></div>
          <div class="form-group">
            <label class="form-label">Condition *</label>
            <select name="material_condition" class="form-select">
              <?php foreach (['New', 'Good', 'Average', 'Damaged'] as $cond): ?>
                <option value="<?= $cond ?>" <?= $mat['material_condition'] === $cond ? 'selected' : '' ?>><?= $cond ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div id="editDynamicSpecsWrap" class="lf-dynamic-specs" style="display:none;">
          <strong style="font-size:0.88rem;display:block;margin-bottom:10px;" id="editDynamicSpecsTitle">Category Specifications</strong>
          <div class="bb-grid bb-grid-3" id="editDynamicSpecsGrid" style="gap:12px;"></div>
        </div>
      </section>

      <!-- Section 2: Quantity & Pricing -->
      <section class="lf-section">
        <div class="lf-section-head">
          <span class="lf-step-num">2</span>
          <div><h2>Quantity &amp; Pricing</h2><p>Remaining stock is automatically recalculated from orders.</p></div>
        </div>
        <div class="bb-grid bb-grid-3" style="gap:14px;">
          <div class="form-group"><label class="form-label">Total Quantity *</label><input type="number" step="0.01" min="0.01" name="quantity" class="form-control" value="<?= e($mat['quantity']) ?>" required></div>
          <div class="form-group"><label class="form-label">Unit *</label><input type="text" name="unit" class="form-control" value="<?= e($mat['unit']) ?>" required></div>
          <div class="form-group"><label class="form-label">Minimum Order Quantity</label><input type="number" step="0.01" min="0.01" name="min_order_qty" class="form-control" value="<?= e($existingSpecs['min_order_qty'] ?? '1') ?>"></div>
        </div>
        <div class="bb-grid bb-grid-2" style="gap:14px;margin-top:6px;">
          <div class="form-group"><label class="form-label">Selling Price (₹) *</label><input type="number" step="0.01" name="expected_price" class="form-control" value="<?= e($mat['expected_price']) ?>" required></div>
          <div class="form-group"><label class="form-label">Original / Retail Price (₹, Optional — AI Valuation)</label><input type="number" step="0.01" name="original_price" class="form-control" value="<?= e($mat['original_price']) ?>"></div>
        </div>
        <label class="lf-toggle-row" style="margin-top:8px;">
          <div>
            <strong style="font-size:0.92rem;display:block;">Price is Negotiable</strong>
            <span style="font-size:0.8rem;color:var(--bb-muted);">Allow buyers to negotiate via chat &amp; price offers.</span>
          </div>
          <span class="lf-switch">
            <input type="checkbox" name="is_negotiable" value="1" <?= !isset($existingSpecs['is_negotiable']) || !empty($existingSpecs['is_negotiable']) ? 'checked' : '' ?>>
            <span class="lf-slider"></span>
          </span>
        </label>
      </section>

      <!-- Section 3: Description & Photos -->
      <section class="lf-section">
        <div class="lf-section-head">
          <span class="lf-step-num">3</span>
          <div><h2>Description, Damage Notes &amp; Additional Photos</h2><p>Keep details accurate for faster sales.</p></div>
        </div>
        <div class="form-group"><label class="form-label">Description *</label><textarea name="description" class="form-control" required rows="4"><?= e($mat['description']) ?></textarea></div>
        <div class="form-group"><label class="form-label">Damage / Wear Details</label><textarea name="damage_details" class="form-control" rows="2"><?= e($existingSpecs['damage_details'] ?? '') ?></textarea></div>
        <div class="form-group"><label class="form-label">Add More Photos (JPG/PNG/WebP)</label><input type="file" name="images[]" class="form-control" multiple accept="image/jpeg,image/png,image/webp"></div>
      </section>

      <!-- Section 4: Pickup Location & Logistics -->
      <section class="lf-section">
        <div class="lf-section-head">
          <span class="lf-step-num">4</span>
          <div><h2>Pickup Location &amp; Logistics</h2><p>Use GPS detection or click the map to pin exact location.</p></div>
        </div>
        <div style="display:flex;justify-content:flex-end;margin-bottom:10px;">
          <button type="button" id="detectEditLocBtn" class="btn btn-secondary btn-sm" onclick="detectEditLocation()">Detect My Location</button>
        </div>
        <div id="editPickerMap" style="height:220px;border-radius:14px;border:1px solid var(--bb-border);margin-bottom:14px;"></div>
        <input type="hidden" name="latitude" id="editLatField" value="<?= e($mat['latitude']) ?>">
        <input type="hidden" name="longitude" id="editLngField" value="<?= e($mat['longitude']) ?>">
        <div class="bb-grid bb-grid-2" style="gap:14px;">
          <div class="form-group"><label class="form-label">Street Address *</label><input type="text" name="location_address" class="form-control" value="<?= e($mat['location_address']) ?>" required></div>
          <div class="form-group"><label class="form-label">Locality / Area</label><input type="text" name="locality" class="form-control" value="<?= e($mat['locality'] ?? '') ?>"></div>
          <div class="form-group"><label class="form-label">City *</label><input type="text" name="city" class="form-control" value="<?= e($mat['city']) ?>" required></div>
          <div class="bb-grid bb-grid-2" style="gap:12px;">
            <div class="form-group"><label class="form-label">State</label><input type="text" name="state" class="form-control" value="<?= e($mat['state']) ?>"></div>
            <div class="form-group"><label class="form-label">PIN Code</label><input type="text" name="pincode" class="form-control" value="<?= e($mat['pincode'] ?? '') ?>"></div>
          </div>
        </div>
        <div class="bb-grid bb-grid-3" style="gap:14px;margin-top:8px;">
          <div class="form-group">
            <label class="form-label">Pickup Availability</label>
            <select name="pickup_availability" class="form-select">
              <?php foreach (['Weekdays (9 AM – 6 PM)', 'Any Day / Flexible', 'Weekends Only', 'By Prior Appointment'] as $pa): ?>
                <option value="<?= e($pa) ?>" <?= ($existingSpecs['pickup_availability'] ?? '') === $pa ? 'selected' : '' ?>><?= e($pa) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Loading Assistance</label>
            <select name="loading_assistance" class="form-select">
              <?php foreach (['Self-Loading by Buyer', 'Available (Free)', 'Available (Paid Labor)', 'Forklift / Crane On-Site'] as $la): ?>
                <option value="<?= e($la) ?>" <?= ($existingSpecs['loading_assistance'] ?? '') === $la ? 'selected' : '' ?>><?= e($la) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Delivery Preference</label>
            <select name="delivery_preference" class="form-select">
              <?php foreach (['Buyer Arranges Transport', 'Pickup Only', 'Local Delivery Available'] as $dp): ?>
                <option value="<?= e($dp) ?>" <?= ($existingSpecs['delivery_preference'] ?? '') === $dp ? 'selected' : '' ?>><?= e($dp) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </section>

      <div class="lf-action-bar">
        <a href="<?= BASE_URL ?>/seller/listings.php" class="btn btn-secondary">Back to Listings</a>
        <button type="submit" class="btn btn-primary btn-lg">Save Changes</button>
      </div>
    </form>
  </main>
</div>

<script>
const EDIT_CATEGORY_SPECS = <?= json_encode($categorySpecsMap) ?>;
const EDIT_EXISTING_CAT_SPECS = <?= json_encode($existingSpecs['category_specs'] ?? []) ?>;
let editMap = null, editMarker = null;

function renderEditDynamicSpecs() {
  const sel = document.getElementById('editCategorySelect');
  const wrap = document.getElementById('editDynamicSpecsWrap');
  const grid = document.getElementById('editDynamicSpecsGrid');
  const title = document.getElementById('editDynamicSpecsTitle');
  const opt = sel.options[sel.selectedIndex];
  const catName = opt?.dataset.name || '';
  const fields = EDIT_CATEGORY_SPECS[catName] || [];
  if (!fields.length) { wrap.style.display = 'none'; grid.innerHTML = ''; return; }
  title.textContent = `${catName} Specifications`;
  grid.innerHTML = fields.map(f => {
    const val = EDIT_EXISTING_CAT_SPECS[f.key] || '';
    if (f.type === 'select') {
      const opts = ['<option value="">Select...</option>'].concat(f.options.map(o => `<option value="${escapeHtml(o)}" ${val === o ? 'selected' : ''}>${escapeHtml(o)}</option>`)).join('');
      return `<div class="form-group" style="margin:0;"><label class="form-label">${escapeHtml(f.label)}</label><select name="cat_specs[${escapeHtml(f.key)}]" class="form-select">${opts}</select></div>`;
    }
    return `<div class="form-group" style="margin:0;"><label class="form-label">${escapeHtml(f.label)}</label><input type="text" name="cat_specs[${escapeHtml(f.key)}]" class="form-control" value="${escapeHtml(val)}" placeholder="${escapeHtml(f.placeholder || '')}"></div>`;
  }).join('');
  wrap.style.display = 'block';
}

async function detectEditLocation() {
  const btn = document.getElementById('detectEditLocBtn');
  if (!navigator.geolocation) { showToast('Geolocation not supported.', 'warning'); return; }
  btn.disabled = true; btn.textContent = 'Detecting...';
  navigator.geolocation.getCurrentPosition(async pos => {
    const lat = pos.coords.latitude, lng = pos.coords.longitude;
    document.getElementById('editLatField').value = lat.toFixed(6);
    document.getElementById('editLngField').value = lng.toFixed(6);
    if (editMap && editMarker) { editMarker.setLatLng([lat, lng]); editMap.setView([lat, lng], 15); }
    try {
      const resp = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}`);
      if (resp.ok) {
        const data = await resp.json();
        const addr = data.address || {};
        const road = [addr.house_number, addr.road].filter(Boolean).join(', ');
        const locality = addr.neighbourhood || addr.suburb || addr.quarter || addr.village || '';
        const city = addr.city || addr.town || addr.county || locality || '';
        if (road) document.querySelector('input[name="location_address"]').value = road;
        if (locality) document.querySelector('input[name="locality"]').value = locality;
        if (city) document.querySelector('input[name="city"]').value = city;
        if (addr.state) document.querySelector('input[name="state"]').value = addr.state;
        if (addr.postcode) document.querySelector('input[name="pincode"]').value = addr.postcode.replace(/\D/g, '').slice(0, 10);
      }
      showToast('Location updated!', 'success');
    } catch (_) { showToast('GPS captured.', 'info'); }
    finally { btn.disabled = false; btn.textContent = 'Detect My Location'; }
  }, () => { btn.disabled = false; btn.textContent = 'Detect My Location'; showToast('Location permission denied.', 'error'); });
}

document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('editCategorySelect')?.addEventListener('change', renderEditDynamicSpecs);
  renderEditDynamicSpecs();
  const latEl = document.getElementById('editLatField');
  const lngEl = document.getElementById('editLngField');
  const sLat = parseFloat(latEl.value) || 12.9716;
  const sLng = parseFloat(lngEl.value) || 77.5946;
  editMap = L.map('editPickerMap').setView([sLat, sLng], 12);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(editMap);
  editMarker = L.marker([sLat, sLng], { draggable: true }).addTo(editMap);
  editMarker.on('dragend', () => { const p = editMarker.getLatLng(); latEl.value = p.lat.toFixed(6); lngEl.value = p.lng.toFixed(6); });
  editMap.on('click', e => { editMarker.setLatLng(e.latlng); latEl.value = e.latlng.lat.toFixed(6); lngEl.value = e.latlng.lng.toFixed(6); });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
