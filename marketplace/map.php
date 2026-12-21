<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ml_helpers.php';

$u = current_user();
$categories = get_active_categories();
$materials = fetch_materials_list([], $u ? (int)$u['id'] : null, 100, 0);

$mapItems = [];
foreach ($materials as $m) {
    if ($m['latitude'] !== null && $m['longitude'] !== null) {
        $mapItems[] = [
            'id' => (int)$m['id'],
            'title' => $m['title'],
            'category' => $m['category_name'],
            'category_id' => (int)$m['category_id'],
            'price' => format_currency($m['expected_price']),
            'condition' => $m['material_condition'],
            'stock' => number_format((float)$m['available_stock'], 0) . ' ' . $m['unit'],
            'city' => $m['city'],
            'address' => $m['location_address'],
            'lat' => (float)$m['latitude'],
            'lng' => (float)$m['longitude'],
            'image' => asset_url($m['primary_image']),
            'url' => BASE_URL . '/marketplace/detail.php?id=' . (int)$m['id'],
        ];
    }
}

$pageTitle = 'Map Material Discovery — BuildBack';
$activeNav = 'map';
$sidebarActive = 'map';
$includeLeaflet = true;
require_once __DIR__ . '/../includes/header.php';
?>
<?php if (current_user()): ?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="min-width:0;">
<?php else: ?>
<main class="bb-container bb-page-shell">
<?php endif; ?>
  <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:14px;margin-bottom:18px;">
    <div>
      <span class="eyebrow">OpenStreetMap + Leaflet</span>
      <h1 class="font-display" style="font-size:2rem;margin:6px 0 4px;">Map-Based &amp; Nearby Material Discovery</h1>
      <p style="margin:0;color:var(--bb-muted);">Explore surplus construction stock around job sites and filter by distance.</p>
    </div>
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
      <select id="mapCategoryFilter" class="form-select" style="width:auto;" onchange="renderMapMarkers()">
        <option value="">All Categories</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="button" class="btn btn-primary btn-sm" onclick="locateUserOnMap()">Find Materials Near Me</button>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:1.6fr 1fr;gap:20px;" class="map-layout-grid">
    <div class="bb-surface-frame" style="height:560px;">
      <div id="materialsMap" style="width:100%;height:100%;"></div>
    </div>
    <div class="bb-card bb-card-body" style="height:560px;overflow-y:auto;">
      <h3 style="margin-top:0;font-size:1.05rem;">Pinned Materials (<span id="mapVisibleCount"><?= count($mapItems) ?></span>)</h3>
      <div id="mapSidebarList" style="display:flex;flex-direction:column;gap:10px;"></div>
    </div>
  </div>
<?php if (current_user()): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php endif; ?>

<style>
@media (max-width: 900px) {
  .map-layout-grid { grid-template-columns: 1fr !important; }
}
</style>

<script>
const MAP_MATERIALS = <?= json_encode($mapItems) ?>;
let bbMap = null;
let markersLayer = null;
let userCoords = null;

document.addEventListener('DOMContentLoaded', () => {
  bbMap = L.map('materialsMap').setView([15.5, 76.5], 6);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(bbMap);
  markersLayer = L.layerGroup().addTo(bbMap);
  renderMapMarkers();
});

function haversineKm(lat1, lon1, lat2, lon2) {
  const R = 6371;
  const dLat = (lat2 - lat1) * Math.PI / 180;
  const dLon = (lon2 - lon1) * Math.PI / 180;
  const a = Math.sin(dLat/2)**2 + Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dLon/2)**2;
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function renderMapMarkers() {
  if (!markersLayer) return;
  markersLayer.clearLayers();
  const catFilter = document.getElementById('mapCategoryFilter').value;
  let filtered = MAP_MATERIALS.filter(m => !catFilter || String(m.category_id) === catFilter);

  if (userCoords) {
    filtered = filtered.map(m => Object.assign({}, m, {
      dist: haversineKm(userCoords.lat, userCoords.lng, m.lat, m.lng)
    })).sort((a, b) => a.dist - b.dist);
  }

  document.getElementById('mapVisibleCount').textContent = filtered.length;
  const listEl = document.getElementById('mapSidebarList');
  listEl.innerHTML = '';

  const bounds = [];
  filtered.forEach(m => {
    bounds.push([m.lat, m.lng]);
    const marker = L.marker([m.lat, m.lng]).addTo(markersLayer);
    marker.bindPopup(`
      <div style="min-width:190px;">
        <div style="font-size:11px;font-weight:700;color:var(--bb-terracotta);text-transform:uppercase;">${escapeHtml(m.category)}</div>
        <div style="font-weight:700;margin:3px 0;color:var(--bb-ink);">${escapeHtml(m.title)}</div>
        <div style="color:var(--bb-green-text);font-weight:700;">${escapeHtml(m.price)}</div>
        <div style="font-size:12px;color:var(--bb-muted);margin:4px 0 8px;">${escapeHtml(m.stock)} &bull; ${escapeHtml(m.city)}</div>
        <a href="${m.url}" style="display:inline-block;background:var(--bb-green);color:#fff;padding:5px 12px;border-radius:6px;font-size:12px;font-weight:600;">View Material</a>
      </div>
    `);

    const itemCard = document.createElement('div');
    itemCard.style.cssText = 'border:1px solid var(--bb-border);border-radius:10px;padding:10px;display:flex;gap:10px;cursor:pointer;background:var(--bb-bg);';
    itemCard.innerHTML = `
      <img src="${m.image}" style="width:64px;height:64px;border-radius:6px;object-fit:cover;flex-shrink:0;">
      <div style="min-width:0;flex:1;">
        <div style="font-weight:700;font-size:0.88rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--bb-ink);">${escapeHtml(m.title)}</div>
        <div style="font-size:0.78rem;color:var(--bb-muted);">${escapeHtml(m.city)} &bull; ${escapeHtml(m.condition)}${m.dist !== undefined ? ' &bull; ' + m.dist.toFixed(1) + ' km' : ''}</div>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:4px;">
          <strong style="color:var(--bb-green-text);">${escapeHtml(m.price)}</strong>
          <a href="${m.url}" style="font-size:0.78rem;font-weight:600;color:var(--bb-ink);text-decoration:underline;">Details</a>
        </div>
      </div>
    `;
    itemCard.onclick = () => {
      bbMap.setView([m.lat, m.lng], 13);
      marker.openPopup();
    };
    listEl.appendChild(itemCard);
  });

  if (bounds.length > 0 && !userCoords) {
    bbMap.fitBounds(bounds, { padding: [30, 30] });
  }
}

function locateUserOnMap() {
  if (!navigator.geolocation) {
    showToast('Geolocation not available.', 'warning');
    return;
  }
  navigator.geolocation.getCurrentPosition(pos => {
    userCoords = { lat: pos.coords.latitude, lng: pos.coords.longitude };
    L.circleMarker([userCoords.lat, userCoords.lng], {
      radius: 9, color: '#1E5A8A', fillColor: '#A7D8FF', fillOpacity: 0.9
    }).addTo(bbMap).bindPopup('Your Current Location').openPopup();
    bbMap.setView([userCoords.lat, userCoords.lng], 11);
    renderMapMarkers();
  }, () => showToast('Location permission denied.', 'error'));
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

