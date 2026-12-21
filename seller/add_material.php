<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/material_specs.php';

$user = require_role(['seller', 'admin']);
$uid = (int)$user['id'];
$categories = get_active_categories();
$categorySpecsMap = get_category_spec_definitions();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $title = trim($_POST['title'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $quantity = (float)($_POST['quantity'] ?? 0);
    $unit = trim($_POST['unit'] ?? 'Units');
    $sellingPrice = (float)($_POST['expected_price'] ?? 0);
    $originalPrice = ($_POST['original_price'] ?? '') !== '' ? (float)$_POST['original_price'] : null;
    $ageMonths = ($_POST['material_age_months'] ?? '') !== '' ? max(0, (int)$_POST['material_age_months']) : null;
    $condition = $_POST['material_condition'] ?? 'Good';

    // Location fields
    $address = trim($_POST['location_address'] ?? '');
    $locality = trim($_POST['locality'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');
    $lat = ($_POST['latitude'] ?? '') !== '' ? (float)$_POST['latitude'] : null;
    $lng = ($_POST['longitude'] ?? '') !== '' ? (float)$_POST['longitude'] : null;

    // Structured Specs & Logistics stored cleanly in specs_json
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
            if ($val !== '') {
                $catSpecsPosted[preg_replace('/[^a-z0-9_]/i', '', (string)$k)] = $val;
            }
        }
    }

    // Validation
    if (strlen($title) < 3) $errors[] = 'Please provide a descriptive material name (at least 3 characters).';
    if ($categoryId <= 0) $errors[] = 'Please select a material category.';
    if ($quantity <= 0) $errors[] = 'Total quantity must be greater than zero.';
    if ($minOrderQty > $quantity && $quantity > 0) $errors[] = 'Minimum order quantity cannot exceed total quantity.';
    if ($sellingPrice <= 0) $errors[] = 'Selling price must be greater than zero.';
    if ($originalPrice !== null && $originalPrice < 0) $errors[] = 'Original/Retail price cannot be negative.';
    if (!in_array($condition, ['New', 'Good', 'Average', 'Damaged'], true)) $condition = 'Good';
    if (strlen($description) < 10) $errors[] = 'Please add a helpful description (at least 10 characters).';
    if ($address === '' || $city === '') $errors[] = 'Pickup street address and city are required.';
    if ($pincode !== '' && !preg_match('/^[0-9]{4,10}$/', $pincode)) $errors[] = 'Please enter a valid PIN code (digits only).';

    // Automatically set initial available_stock equal to total quantity
    $availableStock = $quantity;

    if (empty($errors)) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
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

            // Respect Admin Pre-Publish Moderation Queue setting (Feature #5)
            $requireApproval = (get_setting('require_listing_approval', '0') === '1') && ($user['role'] !== 'admin');
            $initialStatus = $requireApproval ? 'Inactive' : 'Available';

            $slug = slugify($title) . '-' . time();
            $stmt = $pdo->prepare(
                'INSERT INTO materials (seller_id, category_id, title, slug, description, quantity, available_stock, unit, expected_price, original_price, material_age_months, material_condition, status, location_address, locality, city, state, pincode, latitude, longitude, specs_json)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $uid, $categoryId, $title, $slug, $description, $quantity, $availableStock, $unit,
                $sellingPrice, $originalPrice, $ageMonths, $condition, $initialStatus,
                $address, $locality ?: null, $city, $state ?: null, $pincode ?: null, $lat, $lng,
                json_encode($specs, JSON_UNESCAPED_UNICODE)
            ]);
            $matId = (int)$pdo->lastInsertId();

            // Handle multiple image uploads with selected primary image index
            $primaryIdx = max(0, (int)($_POST['primary_image_index'] ?? 0));
            if (!empty($_FILES['images']['name'][0])) {
                $imgStmt = $pdo->prepare('INSERT INTO material_images (material_id, image_path, is_primary, sort_order) VALUES (?, ?, ?, ?)');
                $count = min(8, count($_FILES['images']['name']));
                $uploaded = [];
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
                        $uploaded[] = ['idx' => $i, 'path' => $up['path']];
                    }
                }
                if ($uploaded) {
                    $chosenFound = false;
                    foreach ($uploaded as $k => $uImg) {
                        $isPrim = ($uImg['idx'] === $primaryIdx) ? 1 : 0;
                        if ($isPrim) $chosenFound = true;
                        $uploaded[$k]['is_primary'] = $isPrim;
                    }
                    if (!$chosenFound) $uploaded[0]['is_primary'] = 1;
                    foreach ($uploaded as $order => $uImg) {
                        $imgStmt->execute([$matId, $uImg['path'], $uImg['is_primary'], $order]);
                    }
                }
            }

            $pdo->commit();

            if (!$requireApproval) {
                trigger_availability_alerts([
                    'id' => $matId,
                    'seller_id' => $uid,
                    'category_id' => $categoryId,
                    'title' => $title,
                    'city' => $city,
                    'expected_price' => $sellingPrice,
                ]);
                set_flash('success', 'Material listing published successfully!');
            } else {
                set_flash('info', 'Listing submitted and is awaiting Admin moderation approval before going live.');
            }
            redirect(BASE_URL . '/marketplace/detail.php?id=' . $matId);
        } catch (Throwable $e) {
            $pdo->rollBack();
            $errors[] = 'Failed to publish listing: ' . $e->getMessage();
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
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
      <div>
        <span class="eyebrow">Sell Surplus Material</span>
        <h1 class="font-display" style="font-size:2rem;margin:6px 0 4px;">Add Construction Material Listing</h1>
        <p style="color:var(--bb-muted);margin:0;font-size:0.92rem;">List leftover stock in 5 quick sections. Remaining stock is tracked automatically from orders.</p>
      </div>
      <a href="<?= BASE_URL ?>/seller/listings.php" class="btn btn-secondary btn-sm">&larr; My Listings</a>
    </div>

    <?php if ($errors): ?>
      <div class="bb-alert bb-alert-error" style="margin-bottom:18px;">
        <div><?php foreach ($errors as $eMsg) echo '<div>' . e($eMsg) . '</div>'; ?></div>
      </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" id="addMaterialForm" class="lf-shell">
      <?= csrf_field() ?>
      <input type="hidden" name="primary_image_index" id="primaryImageIndex" value="0">

      <!-- SECTION 1: Material Basics & Dynamic Specifications -->
      <section class="lf-section">
        <div class="lf-section-head">
          <span class="lf-step-num">1</span>
          <div>
            <h2>Material Details &amp; Specifications</h2>
            <p>Tell buyers exactly what you're listing — extra fields adapt automatically to the selected category.</p>
          </div>
        </div>

        <div class="bb-grid bb-grid-2" style="gap:14px;">
          <div class="form-group">
            <label class="form-label">Material Name *</label>
            <input type="text" name="title" class="form-control" required value="<?= e($_POST['title'] ?? '') ?>" placeholder="e.g., Surplus Fe-550D TMT Steel Bars 12mm">
          </div>
          <div class="form-group">
            <label class="form-label">Category *</label>
            <select name="category_id" id="categorySelect" class="form-select" required>
              <option value="">Select Category...</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>"
                        data-name="<?= e($c['name']) ?>"
                        data-unit="<?= e($c['default_unit']) ?>"
                        <?= (string)($_POST['category_id'] ?? '') === (string)$c['id'] ? 'selected' : '' ?>>
                  <?= e($c['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Brand (Optional)</label>
            <input type="text" name="brand" class="form-control" value="<?= e($_POST['brand'] ?? '') ?>" placeholder="e.g., Tata Tiscon, UltraTech, Kajaria">
          </div>
          <div class="form-group">
            <label class="form-label">Grade / Quality Standard (Optional)</label>
            <input type="text" name="grade" class="form-control" value="<?= e($_POST['grade'] ?? '') ?>" placeholder="e.g., Fe-550D, OPC 53, BWR Grade">
          </div>
          <div class="form-group">
            <label class="form-label">Size / Dimensions (Optional)</label>
            <input type="text" name="dimensions" class="form-control" value="<?= e($_POST['dimensions'] ?? '') ?>" placeholder="e.g., 600x600mm, 7ft x 3ft, 12m length">
          </div>
          <div class="form-group">
            <label class="form-label">Material Age in Months (Optional)</label>
            <input type="number" name="material_age_months" class="form-control" min="0" value="<?= e($_POST['material_age_months'] ?? '') ?>" placeholder="e.g., 2">
          </div>
        </div>

        <div class="form-group" style="margin-top:8px;">
          <label class="form-label">Condition *</label>
          <?php $selCond = $_POST['material_condition'] ?? 'Good'; ?>
          <div class="lf-cond-group">
            <?php foreach ([
              ['New', 'Unused / Sealed'],
              ['Good', 'Minimal Wear'],
              ['Average', 'Visible Use'],
              ['Damaged', 'Chips / Rust'],
            ] as [$cVal, $cHint]): ?>
              <label class="lf-cond-option">
                <input type="radio" name="material_condition" value="<?= $cVal ?>" <?= $selCond === $cVal ? 'checked' : '' ?> onchange="toggleDamageHint(this.value)">
                <div class="lf-cond-pill">
                  <strong><?= $cVal ?></strong>
                  <span><?= $cHint ?></span>
                </div>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Dynamic Category-Specific Specifications Container -->
        <div id="dynamicSpecsWrap" class="lf-dynamic-specs" style="display:none;">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
            <strong style="font-size:0.88rem;color:var(--bb-ink);" id="dynamicSpecsTitle">Category Specifications</strong>
            <span class="badge badge-neutral">Optional</span>
          </div>
          <div class="bb-grid bb-grid-3" id="dynamicSpecsGrid" style="gap:12px;"></div>
        </div>
      </section>

      <!-- SECTION 2: Quantity & Pricing -->
      <section class="lf-section">
        <div class="lf-section-head">
          <span class="lf-step-num">2</span>
          <div>
            <h2>Quantity &amp; Pricing</h2>
            <p>Available stock is calculated automatically as orders are confirmed — no manual stock tracking needed.</p>
          </div>
        </div>

        <div class="bb-grid bb-grid-3" style="gap:14px;">
          <div class="form-group">
            <label class="form-label">Total Quantity *</label>
            <input type="number" step="0.01" min="0.01" name="quantity" class="form-control" required value="<?= e($_POST['quantity'] ?? '1') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Unit *</label>
            <input type="text" name="unit" id="matUnitInput" class="form-control" required value="<?= e($_POST['unit'] ?? 'Units') ?>" placeholder="Pieces, Bags, Kg, Tons, Sq.Ft">
          </div>
          <div class="form-group">
            <label class="form-label">Minimum Order Quantity</label>
            <input type="number" step="0.01" min="0.01" name="min_order_qty" class="form-control" value="<?= e($_POST['min_order_qty'] ?? '1') ?>" placeholder="e.g., 10">
          </div>
        </div>

        <div class="bb-grid bb-grid-2" style="gap:14px;margin-top:6px;">
          <div class="form-group">
            <label class="form-label">Selling Price (₹ Total for Listed Lot) *</label>
            <input type="number" step="0.01" min="0.01" name="expected_price" class="form-control" required value="<?= e($_POST['expected_price'] ?? '') ?>" placeholder="e.g., 14500">
          </div>
          <div class="form-group">
            <label class="form-label">Original / Retail Price (₹, Optional — boosts AI Valuation)</label>
            <input type="number" step="0.01" min="0" name="original_price" class="form-control" value="<?= e($_POST['original_price'] ?? '') ?>" placeholder="e.g., 21000">
          </div>
        </div>

        <label class="lf-toggle-row" style="margin-top:8px;">
          <div>
            <strong style="font-size:0.92rem;display:block;">Price is Negotiable</strong>
            <span style="font-size:0.8rem;color:var(--bb-muted);">Allow buyers to send price offers &amp; bargain in chat.</span>
          </div>
          <span class="lf-switch">
            <input type="checkbox" name="is_negotiable" value="1" <?= !isset($_POST['title']) || !empty($_POST['is_negotiable']) ? 'checked' : '' ?>>
            <span class="lf-slider"></span>
          </span>
        </label>
      </section>

      <!-- SECTION 3: Description & Damage Details -->
      <section class="lf-section">
        <div class="lf-section-head">
          <span class="lf-step-num">3</span>
          <div>
            <h2>Description &amp; Condition Notes</h2>
            <p>Clear, honest descriptions build trust and prevent buyer disputes during inspection.</p>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Material Description *</label>
          <textarea name="description" class="form-control" required rows="4" placeholder="Describe project source, storage method (covered/palletized), manufacturer specs, and pickup notes..."><?= e($_POST['description'] ?? '') ?></textarea>
        </div>

        <div class="form-group" id="damageDetailsWrap" style="margin-top:12px;">
          <label class="form-label">
            Damage / Wear Details
            <span id="damageBadge" class="badge badge-neutral" style="margin-left:6px;">Optional</span>
          </label>
          <textarea name="damage_details" class="form-control" rows="2" placeholder="Note any chipped edges, surface rust, opened bags, cut lengths, or minor scratches..."><?= e($_POST['damage_details'] ?? '') ?></textarea>
        </div>
      </section>

      <!-- SECTION 4: Photos (Preview, Remove, Replace, Primary Selection) -->
      <section class="lf-section">
        <div class="lf-section-head">
          <span class="lf-step-num">4</span>
          <div>
            <h2>Material Photos (Up to 8)</h2>
            <p>Upload clear daylight photos. Pick your cover image, remove or replace photos before publishing.</p>
          </div>
        </div>

        <input type="file" id="imageFileInput" name="images[]" accept="image/jpeg,image/png,image/webp" multiple style="display:none;">
        <input type="file" id="replaceFileInput" accept="image/jpeg,image/png,image/webp" style="display:none;">

        <div class="lf-dropzone" id="imageDropzone" onclick="document.getElementById('imageFileInput').click()">
          <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--bb-green)" stroke-width="1.8" style="margin:0 auto 8px;"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
          <div style="font-weight:700;font-size:0.95rem;">Click to upload or drag &amp; drop photos</div>
          <div style="font-size:0.8rem;color:var(--bb-muted);margin-top:2px;">JPG, PNG, or WebP &bull; Max 5 MB per photo &bull; Click &ldquo;Primary&rdquo; to set cover image</div>
        </div>

        <div id="imagePreviewGrid" class="lf-preview-grid"></div>
        <div id="imageGuardStatus" style="margin-top:10px;display:flex;flex-direction:column;gap:6px;"></div>
      </section>

      <!-- SECTION 5: Pickup Location & Logistics Preferences -->
      <section class="lf-section">
        <div class="lf-section-head">
          <span class="lf-step-num">5</span>
          <div>
            <h2>Pickup Location &amp; Logistics</h2>
            <p>Use GPS detection or click the map — latitude &amp; longitude are managed automatically.</p>
          </div>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
          <span style="font-size:0.86rem;color:var(--bb-muted);" id="coordReadout">Map pin ready</span>
          <button type="button" id="detectLocBtn" class="btn btn-secondary btn-sm" onclick="detectSellerLocation()">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
            Detect My Location
          </button>
        </div>

        <div id="addPickerMap" style="height:230px;border-radius:14px;border:1px solid var(--bb-border);margin-bottom:16px;"></div>

        <!-- Auto-managed coordinates (hidden from clutter) -->
        <input type="hidden" name="latitude" id="latField" value="<?= e($_POST['latitude'] ?? $user['latitude'] ?? '12.9716') ?>">
        <input type="hidden" name="longitude" id="lngField" value="<?= e($_POST['longitude'] ?? $user['longitude'] ?? '77.5946') ?>">

        <div class="bb-grid bb-grid-2" style="gap:14px;">
          <div class="form-group">
            <label class="form-label">Site / Street Address *</label>
            <input type="text" name="location_address" class="form-control" required value="<?= e($_POST['location_address'] ?? $user['address']) ?>" placeholder="Plot / Building / Landmark">
          </div>
          <div class="form-group">
            <label class="form-label">Locality / Area</label>
            <input type="text" name="locality" class="form-control" value="<?= e($_POST['locality'] ?? '') ?>" placeholder="e.g., Whitefield Phase 2, Indiranagar">
          </div>
          <div class="form-group">
            <label class="form-label">City *</label>
            <input type="text" name="city" class="form-control" required value="<?= e($_POST['city'] ?? $user['city']) ?>">
          </div>
          <div class="bb-grid bb-grid-2" style="gap:12px;">
            <div class="form-group">
              <label class="form-label">State</label>
              <input type="text" name="state" class="form-control" value="<?= e($_POST['state'] ?? $user['state']) ?>">
            </div>
            <div class="form-group">
              <label class="form-label">PIN Code</label>
              <input type="text" name="pincode" class="form-control" maxlength="10" pattern="[0-9]{4,10}" value="<?= e($_POST['pincode'] ?? '') ?>" placeholder="e.g., 560066">
            </div>
          </div>
        </div>

        <div class="bb-grid bb-grid-3" style="gap:14px;margin-top:8px;">
          <div class="form-group">
            <label class="form-label">Pickup Availability</label>
            <select name="pickup_availability" class="form-select">
              <?php foreach (['Weekdays (9 AM – 6 PM)', 'Any Day / Flexible', 'Weekends Only', 'By Prior Appointment'] as $pa): ?>
                <option value="<?= e($pa) ?>" <?= ($_POST['pickup_availability'] ?? '') === $pa ? 'selected' : '' ?>><?= e($pa) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Loading Assistance</label>
            <select name="loading_assistance" class="form-select">
              <?php foreach (['Self-Loading by Buyer', 'Available (Free)', 'Available (Paid Labor)', 'Forklift / Crane On-Site'] as $la): ?>
                <option value="<?= e($la) ?>" <?= ($_POST['loading_assistance'] ?? '') === $la ? 'selected' : '' ?>><?= e($la) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Delivery Preference</label>
            <select name="delivery_preference" class="form-select">
              <?php foreach (['Buyer Arranges Transport', 'Pickup Only', 'Local Delivery Available'] as $dp): ?>
                <option value="<?= e($dp) ?>" <?= ($_POST['delivery_preference'] ?? '') === $dp ? 'selected' : '' ?>><?= e($dp) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </section>

      <!-- Sticky Publish Bar -->
      <div class="lf-action-bar">
        <span style="font-size:0.84rem;color:var(--bb-muted);">Fields marked <strong>*</strong> are required. Listing goes live immediately on the marketplace.</span>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
          <a href="<?= BASE_URL ?>/seller/listings.php" class="btn btn-secondary">Cancel</a>
          <button type="submit" class="btn btn-primary btn-lg">Publish Material Listing &rarr;</button>
        </div>
      </div>
    </form>
  </main>
</div>

<script>
const CATEGORY_SPECS = <?= json_encode($categorySpecsMap) ?>;
const POSTED_CAT_SPECS = <?= json_encode($_POST['cat_specs'] ?? []) ?>;
let bbPickerMap = null;
let bbPickerMarker = null;
let selectedFiles = [];
let primaryIdx = 0;
let replaceTargetIdx = -1;

function toggleDamageHint(cond) {
  const badge = document.getElementById('damageBadge');
  if (!badge) return;
  if (cond === 'Damaged' || cond === 'Average') {
    badge.textContent = 'Recommended';
    badge.className = 'badge badge-terracotta';
  } else {
    badge.textContent = 'Optional';
    badge.className = 'badge badge-neutral';
  }
}

function renderDynamicSpecs() {
  const catSel = document.getElementById('categorySelect');
  const wrap = document.getElementById('dynamicSpecsWrap');
  const grid = document.getElementById('dynamicSpecsGrid');
  const titleEl = document.getElementById('dynamicSpecsTitle');
  const unitInput = document.getElementById('matUnitInput');
  const opt = catSel.options[catSel.selectedIndex];

  if (!opt || !opt.value) {
    wrap.style.display = 'none';
    grid.innerHTML = '';
    return;
  }

  const catName = opt.dataset.name || '';
  if (opt.dataset.unit && !unitInput.dataset.userEdited) {
    unitInput.value = opt.dataset.unit;
  }

  const fields = CATEGORY_SPECS[catName] || [];
  if (!fields.length) {
    wrap.style.display = 'none';
    grid.innerHTML = '';
    return;
  }

  titleEl.textContent = `${catName} Specifications`;
  grid.innerHTML = fields.map(f => {
    const val = POSTED_CAT_SPECS[f.key] || '';
    if (f.type === 'select') {
      const opts = ['<option value="">Select...</option>']
        .concat(f.options.map(o => `<option value="${escapeHtml(o)}" ${val === o ? 'selected' : ''}>${escapeHtml(o)}</option>`))
        .join('');
      return `<div class="form-group" style="margin:0;"><label class="form-label">${escapeHtml(f.label)}</label><select name="cat_specs[${escapeHtml(f.key)}]" class="form-select">${opts}</select></div>`;
    }
    return `<div class="form-group" style="margin:0;"><label class="form-label">${escapeHtml(f.label)}</label><input type="text" name="cat_specs[${escapeHtml(f.key)}]" class="form-control" value="${escapeHtml(val)}" placeholder="${escapeHtml(f.placeholder || '')}"></div>`;
  }).join('');
  wrap.style.display = 'block';
}

function syncFileInput() {
  const dt = new DataTransfer();
  selectedFiles.forEach(file => dt.items.add(file));
  document.getElementById('imageFileInput').files = dt.files;
  document.getElementById('primaryImageIndex').value = primaryIdx;
}

function renderImagePreviews() {
  const grid = document.getElementById('imagePreviewGrid');
  grid.innerHTML = '';
  selectedFiles.forEach((file, idx) => {
    const url = URL.createObjectURL(file);
    const card = document.createElement('div');
    card.className = 'lf-img-card' + (idx === primaryIdx ? ' is-primary' : '');
    card.innerHTML = `
      ${idx === primaryIdx ? '<span class="lf-img-badge">Primary</span>' : ''}
      <img src="${url}" alt="${escapeHtml(file.name)}">
      <div class="lf-img-actions">
        <button type="button" onclick="setPrimaryImage(${idx})">${idx === primaryIdx ? 'Cover ★' : 'Primary'}</button>
        <button type="button" onclick="triggerReplaceImage(${idx})">Replace</button>
        <button type="button" class="danger" onclick="removeImage(${idx})">Remove</button>
      </div>
    `;
    grid.appendChild(card);
  });
  syncFileInput();
}

function addFilesToQueue(fileList) {
  for (const f of fileList) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) {
      showToast(`${f.name} skipped (only JPG/PNG/WebP allowed).`, 'warning');
      continue;
    }
    if (f.size > 5 * 1024 * 1024) {
      showToast(`${f.name} exceeds 5 MB limit.`, 'warning');
      continue;
    }
    if (selectedFiles.length >= 8) {
      showToast('Maximum 8 photos allowed per listing.', 'info');
      break;
    }
    selectedFiles.push(f);
    runImageGuardCheck(f);
  }
  if (primaryIdx >= selectedFiles.length) primaryIdx = 0;
  renderImagePreviews();
}

async function runImageGuardCheck(file) {
  const statusBox = document.getElementById('imageGuardStatus');
  if (!statusBox) return;
  const fd = new FormData();
  fd.append('image', file);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/image_guard.php`, { method: 'POST', body: fd });
    const row = document.createElement('div');
    if (res.warning) {
      row.className = 'bb-alert bb-alert-warning';
      row.style.margin = '0';
      row.innerHTML = `<span><strong>AI Check (${escapeHtml(file.name)}):</strong> ${escapeHtml(res.warning)}</span>`;
      statusBox.appendChild(row);
    } else {
      row.className = 'bb-alert bb-alert-success';
      row.style.margin = '0';
      row.style.padding = '8px 12px';
      row.style.fontSize = '0.8rem';
      row.innerHTML = `<span><strong>AI Check (${escapeHtml(file.name)}):</strong> Looks like a valid, clear construction material photo &#10003;</span>`;
      statusBox.appendChild(row);
    }
  } catch (_) {}
}

function setPrimaryImage(idx) {
  primaryIdx = idx;
  renderImagePreviews();
}

function removeImage(idx) {
  selectedFiles.splice(idx, 1);
  if (primaryIdx === idx) primaryIdx = 0;
  else if (primaryIdx > idx) primaryIdx--;
  renderImagePreviews();
}

function triggerReplaceImage(idx) {
  replaceTargetIdx = idx;
  document.getElementById('replaceFileInput').click();
}

function updateCoordReadout(lat, lng) {
  const el = document.getElementById('coordReadout');
  if (el) el.textContent = `Pinned automatically (${lat.toFixed(4)}, ${lng.toFixed(4)})`;
}

async function detectSellerLocation() {
  const btn = document.getElementById('detectLocBtn');
  if (!navigator.geolocation) {
    showToast('Geolocation is not supported by your browser.', 'warning');
    return;
  }
  btn.disabled = true;
  const orig = btn.innerHTML;
  btn.textContent = 'Detecting...';

  navigator.geolocation.getCurrentPosition(async (pos) => {
    const lat = pos.coords.latitude;
    const lng = pos.coords.longitude;
    document.getElementById('latField').value = lat.toFixed(6);
    document.getElementById('lngField').value = lng.toFixed(6);
    updateCoordReadout(lat, lng);

    if (bbPickerMap && bbPickerMarker) {
      bbPickerMarker.setLatLng([lat, lng]);
      bbPickerMap.setView([lat, lng], 15);
    }

    try {
      const resp = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}`);
      if (resp.ok) {
        const data = await resp.json();
        const addr = data.address || {};
        const addrEl = document.querySelector('input[name="location_address"]');
        const locEl = document.querySelector('input[name="locality"]');
        const cityEl = document.querySelector('input[name="city"]');
        const stateEl = document.querySelector('input[name="state"]');
        const pinEl = document.querySelector('input[name="pincode"]');
        const road = [addr.house_number, addr.road].filter(Boolean).join(', ');
        const locality = addr.neighbourhood || addr.suburb || addr.quarter || addr.village || '';
        const city = addr.city || addr.town || addr.county || locality || '';
        if (addrEl) addrEl.value = road || data.display_name.split(',').slice(0, 2).join(', ');
        if (locEl && locality) locEl.value = locality;
        if (cityEl && city) cityEl.value = city;
        if (stateEl && addr.state) stateEl.value = addr.state;
        if (pinEl && addr.postcode) pinEl.value = addr.postcode.replace(/\D/g, '').slice(0, 10);
      }
      showToast('Location, locality & PIN code detected!', 'success');
    } catch (_) {
      showToast('GPS coordinates captured! Please confirm address fields.', 'info');
    } finally {
      btn.disabled = false;
      btn.innerHTML = orig;
    }
  }, (err) => {
    btn.disabled = false;
    btn.innerHTML = orig;
    showToast(err.code === 1 ? 'Location permission denied.' : 'Unable to detect your location.', 'error');
  }, { enableHighAccuracy: true, timeout: 10000 });
}

document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('matUnitInput')?.addEventListener('input', function () {
    this.dataset.userEdited = '1';
  });
  document.getElementById('categorySelect')?.addEventListener('change', renderDynamicSpecs);
  renderDynamicSpecs();
  toggleDamageHint(document.querySelector('input[name="material_condition"]:checked')?.value || 'Good');

  // File picker & drag-and-drop
  const fileInput = document.getElementById('imageFileInput');
  const repInput = document.getElementById('replaceFileInput');
  const dropzone = document.getElementById('imageDropzone');

  fileInput.addEventListener('change', () => addFilesToQueue(fileInput.files));
  repInput.addEventListener('change', () => {
    if (replaceTargetIdx >= 0 && repInput.files[0]) {
      selectedFiles[replaceTargetIdx] = repInput.files[0];
      renderImagePreviews();
    }
    repInput.value = '';
    replaceTargetIdx = -1;
  });
  dropzone.addEventListener('dragover', e => { e.preventDefault(); dropzone.classList.add('dragover'); });
  dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
  dropzone.addEventListener('drop', e => {
    e.preventDefault();
    dropzone.classList.remove('dragover');
    addFilesToQueue(e.dataTransfer.files);
  });

  // Leaflet Map Picker
  const latEl = document.getElementById('latField');
  const lngEl = document.getElementById('lngField');
  const startLat = parseFloat(latEl.value) || 12.9716;
  const startLng = parseFloat(lngEl.value) || 77.5946;
  updateCoordReadout(startLat, startLng);
  bbPickerMap = L.map('addPickerMap').setView([startLat, startLng], 12);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(bbPickerMap);
  bbPickerMarker = L.marker([startLat, startLng], { draggable: true }).addTo(bbPickerMap);
  bbPickerMarker.on('dragend', () => {
    const p = bbPickerMarker.getLatLng();
    latEl.value = p.lat.toFixed(6);
    lngEl.value = p.lng.toFixed(6);
    updateCoordReadout(p.lat, p.lng);
  });
  bbPickerMap.on('click', e => {
    bbPickerMarker.setLatLng(e.latlng);
    latEl.value = e.latlng.lat.toFixed(6);
    lngEl.value = e.latlng.lng.toFixed(6);
    updateCoordReadout(e.latlng.lat, e.latlng.lng);
  });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
