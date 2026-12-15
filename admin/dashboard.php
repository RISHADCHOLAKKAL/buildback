<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

$kpis = [
    'total_users'     => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'total_materials' => (int)$pdo->query('SELECT COUNT(*) FROM materials')->fetchColumn(),
    'avail_materials' => (int)$pdo->query("SELECT COUNT(*) FROM materials WHERE status = 'Available'")->fetchColumn(),
    'sold_materials'  => (int)$pdo->query("SELECT COUNT(*) FROM materials WHERE status = 'Sold'")->fetchColumn(),
    'total_bookings'  => (int)$pdo->query('SELECT COUNT(*) FROM transport_bookings')->fetchColumn(),
    'pending_verifs'  => (int)$pdo->query("SELECT COUNT(*) FROM user_verifications WHERE status = 'pending'")->fetchColumn(),
    'open_complaints' => (int)$pdo->query("SELECT COUNT(*) FROM complaints WHERE status IN ('Open','Under Review')")->fetchColumn(),
    'total_deals'     => (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE status IN ('confirmed','completed')")->fetchColumn(),
];

$popCats = $pdo->query(
    "SELECT c.name, COUNT(m.id) AS mat_count, COALESCE(SUM(m.views_count), 0) AS views
     FROM categories c
     LEFT JOIN materials m ON m.category_id = c.id
     GROUP BY c.id, c.name
     ORDER BY (COUNT(m.id) * 10 + COALESCE(SUM(m.views_count), 0)) DESC
     LIMIT 7"
)->fetchAll();

$monthlyRegs = $pdo->query(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS cnt
     FROM users
     GROUP BY ym
     ORDER BY ym ASC
     LIMIT 12"
)->fetchAll();

$recentActivities = $pdo->query(
    "SELECT ua.*, u.full_name, m.title AS material_title
     FROM user_activity ua
     LEFT JOIN users u ON u.id = ua.user_id
     LEFT JOIN materials m ON m.id = ua.material_id
     ORDER BY ua.created_at DESC
     LIMIT 10"
)->fetchAll();

$pageTitle = 'Admin Analytics Dashboard — BuildBack';
$sidebarActive = 'admin_dash';
$includeChartJs = true;
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:22px;">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Platform Administration</span>
        <h1 class="font-display" style="font-size:1.95rem;margin:6px 0 0;">BuildBack Analytics &amp; Control</h1>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/admin/verifications.php" class="btn btn-terracotta btn-sm">Pending Verifications (<?= $kpis['pending_verifs'] ?>)</a>
        <a href="<?= BASE_URL ?>/admin/complaints.php" class="btn btn-secondary btn-sm">Open Complaints (<?= $kpis['open_complaints'] ?>)</a>
      </div>
    </div>

    <div class="bb-grid bb-grid-4">
      <div class="kpi-card"><div class="kpi-label">Total Users</div><div class="kpi-value"><?= $kpis['total_users'] ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Total Materials</div><div class="kpi-value"><?= $kpis['total_materials'] ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Available Stock</div><div class="kpi-value" style="color:var(--bb-green-text);"><?= $kpis['avail_materials'] ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Sold Materials</div><div class="kpi-value" style="color:var(--bb-sky-text);"><?= $kpis['sold_materials'] ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Transport Bookings</div><div class="kpi-value"><?= $kpis['total_bookings'] ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Confirmed Deals</div><div class="kpi-value" style="color:var(--bb-green-text);"><?= $kpis['total_deals'] ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Pending Verifications</div><div class="kpi-value" style="color:var(--bb-terracotta);"><?= $kpis['pending_verifs'] ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Open Complaints</div><div class="kpi-value" style="color:var(--bb-terracotta);"><?= $kpis['open_complaints'] ?></div></div>
    </div>

    <div class="bb-grid bb-grid-2">
      <div class="bb-card bb-card-body">
        <h2 style="margin-top:0;font-size:1.15rem;">Most Popular Categories (Listings &amp; Views)</h2>
        <canvas id="popularCatChart" height="220"></canvas>
      </div>
      <div class="bb-card bb-card-body">
        <h2 style="margin-top:0;font-size:1.15rem;">Monthly User Registrations</h2>
        <canvas id="monthlyRegChart" height="220"></canvas>
      </div>
    </div>

    <div class="bb-card bb-card-body">
      <h2 style="margin-top:0;font-size:1.15rem;">Recent Platform Activity</h2>
      <?php if (empty($recentActivities)): ?>
        <p style="color:var(--bb-muted);margin:0;">No activity recorded yet.</p>
      <?php else: ?>
        <div class="bb-table-wrap">
          <table class="bb-table">
            <thead><tr><th>User</th><th>Activity</th><th>Target / Query</th><th>Time</th></tr></thead>
            <tbody>
              <?php foreach ($recentActivities as $act): ?>
                <tr>
                  <td><?= e($act['full_name'] ?: 'Guest Visitor') ?></td>
                  <td><span class="badge badge-neutral"><?= e($act['activity_type']) ?></span></td>
                  <td><?= e($act['material_title'] ?: ($act['search_query'] ?: ($act['location_query'] ?: '—'))) ?></td>
                  <td style="color:var(--bb-muted);"><?= time_ago($act['created_at']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const catData = <?= json_encode($popCats) ?>;
  const regData = <?= json_encode($monthlyRegs) ?>;

  new Chart(document.getElementById('popularCatChart'), {
    type: 'bar',
    data: {
      labels: catData.map(c => c.name),
      datasets: [
        { label: 'Listings', data: catData.map(c => Number(c.mat_count)), backgroundColor: '#6BAF5D', borderRadius: 6 },
        { label: 'Views', data: catData.map(c => Number(c.views)), backgroundColor: '#A7D8FF', borderRadius: 6 }
      ]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
  });

  new Chart(document.getElementById('monthlyRegChart'), {
    type: 'line',
    data: {
      labels: regData.map(r => r.ym),
      datasets: [{
        label: 'New Registrations',
        data: regData.map(r => Number(r.cnt)),
        borderColor: '#B57A4E',
        backgroundColor: 'rgba(245, 230, 211, 0.7)',
        fill: true,
        tension: 0.3
      }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
  });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

