<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

function stream_admin_csv(string $filename, array $headers, array $rows): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// Sales Report by Category
$salesByCat = $pdo->query(
    "SELECT c.name AS category_name,
            COUNT(t.id) AS deal_count,
            COALESCE(SUM(t.agreed_quantity), 0) AS units_sold,
            COALESCE(SUM(t.total_amount), 0) AS total_revenue,
            COALESCE(AVG(t.total_amount), 0) AS avg_deal
     FROM categories c
     LEFT JOIN materials m ON m.category_id = c.id
     LEFT JOIN transactions t ON t.material_id = m.id AND t.status IN ('confirmed', 'completed')
     GROUP BY c.id, c.name
     ORDER BY total_revenue DESC, deal_count DESC, c.name ASC"
)->fetchAll();

// Driver Activity Report
$driverActivity = $pdo->query(
    "SELECT d.id, u.full_name, u.city, u.driver_verified,
            d.vehicle_type, d.vehicle_registration, d.availability_status,
            d.rating_avg, d.total_deliveries,
            COUNT(tb.id) AS assigned_bookings,
            SUM(CASE WHEN tb.status = 'Delivered' THEN 1 ELSE 0 END) AS completed_bookings,
            COALESCE(SUM(CASE WHEN tb.status = 'Delivered' THEN COALESCE(tb.agreed_fare, tb.proposed_fare) ELSE 0 END), 0) AS fare_earned
     FROM drivers d
     INNER JOIN users u ON u.id = d.user_id
     LEFT JOIN transport_bookings tb ON tb.driver_id = d.id
     GROUP BY d.id, u.full_name, u.city, u.driver_verified, d.vehicle_type, d.vehicle_registration, d.availability_status, d.rating_avg, d.total_deliveries
     ORDER BY completed_bookings DESC, d.total_deliveries DESC, d.rating_avg DESC"
)->fetchAll();

// Handle CSV Report Exports
$exportType = $_GET['export'] ?? '';
if ($exportType === 'sales_csv') {
    $csvRows = array_map(fn($r) => [
        $r['category_name'],
        (int)$r['deal_count'],
        round((float)$r['units_sold'], 2),
        round((float)$r['total_revenue'], 2),
        round((float)$r['avg_deal'], 2),
    ], $salesByCat);
    stream_admin_csv('buildback_sales_by_category_' . date('Y-m-d') . '.csv', ['Category', 'Confirmed Deals', 'Units Sold', 'Total Revenue (INR)', 'Avg Deal Value (INR)'], $csvRows);
} elseif ($exportType === 'drivers_csv') {
    $csvRows = array_map(fn($d) => [
        $d['full_name'],
        $d['city'] ?? '',
        $d['vehicle_type'],
        $d['vehicle_registration'],
        $d['availability_status'],
        $d['driver_verified'] ? 'Verified' : 'Unverified',
        (int)$d['assigned_bookings'],
        (int)$d['completed_bookings'],
        (int)$d['total_deliveries'],
        round((float)$d['fare_earned'], 2),
        number_format((float)$d['rating_avg'], 2),
    ], $driverActivity);
    stream_admin_csv('buildback_driver_activity_' . date('Y-m-d') . '.csv', ['Driver', 'City', 'Vehicle Type', 'Registration', 'Status', 'Verification', 'Assigned Bookings', 'Delivered Bookings', 'Historical Deliveries', 'Transport Fare Revenue (INR)', 'Rating'], $csvRows);
} elseif ($exportType === 'materials_csv') {
    $matReport = $pdo->query(
        "SELECT m.id, m.title, c.name AS category_name, u.full_name AS seller_name, m.material_condition,
                m.quantity, m.available_stock, m.unit, m.expected_price, m.status, m.city, m.views_count, m.created_at
         FROM materials m
         INNER JOIN categories c ON c.id = m.category_id
         INNER JOIN users u ON u.id = m.seller_id
         ORDER BY m.created_at DESC"
    )->fetchAll();
    $csvRows = array_map(fn($m) => [
        $m['id'], $m['title'], $m['category_name'], $m['seller_name'], $m['material_condition'],
        $m['quantity'], $m['available_stock'], $m['unit'], $m['expected_price'], $m['status'],
        $m['city'], $m['views_count'], $m['created_at'],
    ], $matReport);
    stream_admin_csv('buildback_materials_report_' . date('Y-m-d') . '.csv', ['ID', 'Title', 'Category', 'Seller', 'Condition', 'Qty', 'Available Stock', 'Unit', 'Expected Price', 'Status', 'City', 'Views', 'Created At'], $csvRows);
} elseif ($exportType === 'users_csv') {
    $usrReport = $pdo->query(
        "SELECT id, full_name, email, phone, role, can_buy, can_sell, city, account_status, seller_verified, driver_verified, created_at
         FROM users ORDER BY created_at DESC"
    )->fetchAll();
    $csvRows = array_map(fn($u) => [
        $u['id'], $u['full_name'], $u['email'], $u['phone'] ?? '', $u['role'],
        $u['can_buy'] ? 'Yes' : 'No', $u['can_sell'] ? 'Yes' : 'No', $u['city'] ?? '',
        $u['account_status'], $u['seller_verified'] ? 'Yes' : 'No', $u['driver_verified'] ? 'Yes' : 'No', $u['created_at'],
    ], $usrReport);
    stream_admin_csv('buildback_users_report_' . date('Y-m-d') . '.csv', ['ID', 'Name', 'Email', 'Phone', 'Role', 'Can Buy', 'Can Sell', 'City', 'Status', 'Seller Verified', 'Driver Verified', 'Joined At'], $csvRows);
}

$kpis = [
    'total_users'       => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'total_materials'   => (int)$pdo->query('SELECT COUNT(*) FROM materials')->fetchColumn(),
    'avail_materials'   => (int)$pdo->query("SELECT COUNT(*) FROM materials WHERE status = 'Available'")->fetchColumn(),
    'sold_materials'    => (int)$pdo->query("SELECT COUNT(*) FROM materials WHERE status = 'Sold'")->fetchColumn(),
    'total_bookings'    => (int)$pdo->query('SELECT COUNT(*) FROM transport_bookings')->fetchColumn(),
    'pending_verifs'    => (int)$pdo->query("SELECT COUNT(*) FROM user_verifications uv INNER JOIN users u ON u.id = uv.user_id WHERE uv.status = 'pending' AND ((uv.verification_type = 'seller' AND u.can_sell = 1) OR (uv.verification_type = 'driver' AND u.role = 'driver'))")->fetchColumn(),
    'open_complaints'   => (int)$pdo->query("SELECT COUNT(*) FROM complaints WHERE status IN ('Open','Under Review')")->fetchColumn(),
    'total_deals'       => (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE status IN ('confirmed','completed')")->fetchColumn(),
    'sales_revenue'     => (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM transactions WHERE status IN ('confirmed','completed')")->fetchColumn(),
    'paid_tx_count'     => (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE payment_status = 'paid' AND status != 'cancelled'")->fetchColumn(),
    'pending_tx_count'  => (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE payment_status IN ('unpaid','marked_paid') AND status IN ('pending_confirmation','confirmed')")->fetchColumn(),
    'transport_revenue' => (float)$pdo->query("SELECT COALESCE(SUM(COALESCE(agreed_fare, proposed_fare)), 0) FROM transport_bookings WHERE status = 'Delivered'")->fetchColumn(),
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
        <h1 class="font-display" style="font-size:1.95rem;margin:6px 0 0;">BuildBack Analytics &amp; Reports</h1>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/admin/dashboard.php?export=users_csv" class="btn btn-secondary btn-sm">Users CSV &darr;</a>
        <a href="<?= BASE_URL ?>/admin/dashboard.php?export=materials_csv" class="btn btn-secondary btn-sm">Materials CSV &darr;</a>
        <a href="<?= BASE_URL ?>/admin/verifications.php" class="btn btn-terracotta btn-sm">Verifications (<?= $kpis['pending_verifs'] ?>)</a>
        <a href="<?= BASE_URL ?>/admin/complaints.php" class="btn btn-secondary btn-sm">Complaints (<?= $kpis['open_complaints'] ?>)</a>
      </div>
    </div>

    <div class="bb-grid bb-grid-4">
      <div class="kpi-card"><div class="kpi-label">Material Sales Revenue</div><div class="kpi-value" style="color:var(--bb-green-text);"><?= format_currency($kpis['sales_revenue']) ?></div></div>
      <div class="kpi-card">
        <div class="kpi-label">Confirmed Deals</div>
        <div class="kpi-value"><?= $kpis['total_deals'] ?></div>
        <div style="font-size:0.75rem;color:var(--bb-muted);margin-top:4px;">Paid: <strong style="color:var(--bb-green-text);"><?= $kpis['paid_tx_count'] ?></strong> &bull; Pending: <strong style="color:var(--bb-terracotta);"><?= $kpis['pending_tx_count'] ?></strong></div>
      </div>
      <div class="kpi-card"><div class="kpi-label">Delivered Transport Value</div><div class="kpi-value" style="color:var(--bb-sky-text);"><?= format_currency($kpis['transport_revenue']) ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Transport Bookings</div><div class="kpi-value"><?= $kpis['total_bookings'] ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Total Users</div><div class="kpi-value"><?= $kpis['total_users'] ?></div></div>
      <div class="kpi-card"><div class="kpi-label">Available / Total Lots</div><div class="kpi-value"><?= $kpis['avail_materials'] ?> / <?= $kpis['total_materials'] ?></div></div>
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

    <!-- Sales Report by Category + Driver Activity Report -->
    <div class="bb-grid bb-grid-2">
      <div class="bb-card bb-card-body">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;flex-wrap:wrap;">
          <div>
            <span class="eyebrow">Sales Report</span>
            <h2 style="margin:4px 0 0;font-size:1.15rem;">Sales Breakdown by Category</h2>
          </div>
          <a href="<?= BASE_URL ?>/admin/dashboard.php?export=sales_csv" class="btn btn-primary btn-sm">Export Sales CSV &darr;</a>
        </div>
        <div class="bb-table-wrap">
          <table class="bb-table">
            <thead><tr><th>Category</th><th>Deals</th><th>Units</th><th>Revenue</th></tr></thead>
            <tbody>
              <?php foreach ($salesByCat as $sr): if ((int)$sr['deal_count'] === 0 && (float)$sr['total_revenue'] <= 0) continue; ?>
                <tr>
                  <td><strong><?= e($sr['category_name']) ?></strong></td>
                  <td><?= (int)$sr['deal_count'] ?></td>
                  <td><?= e(number_format((float)$sr['units_sold'], 0)) ?></td>
                  <td><strong style="color:var(--bb-green-text);"><?= format_currency($sr['total_revenue']) ?></strong></td>
                </tr>
              <?php endforeach; ?>
              <?php if ($kpis['total_deals'] === 0): ?>
                <tr><td colspan="4" style="text-align:center;color:var(--bb-muted);">No confirmed sales yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="bb-card bb-card-body">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;flex-wrap:wrap;">
          <div>
            <span class="eyebrow">Logistics Report</span>
            <h2 style="margin:4px 0 0;font-size:1.15rem;">Driver Activity &amp; Deliveries</h2>
          </div>
          <a href="<?= BASE_URL ?>/admin/dashboard.php?export=drivers_csv" class="btn btn-primary btn-sm">Export Drivers CSV &darr;</a>
        </div>
        <div class="bb-table-wrap">
          <table class="bb-table">
            <thead><tr><th>Driver &amp; Vehicle</th><th>Status</th><th>Deliveries</th><th>Rating</th></tr></thead>
            <tbody>
              <?php if (empty($driverActivity)): ?>
                <tr><td colspan="4" style="text-align:center;color:var(--bb-muted);">No registered drivers yet.</td></tr>
              <?php else: ?>
                <?php foreach ($driverActivity as $da): ?>
                  <tr>
                    <td>
                      <strong><?= e($da['full_name']) ?></strong>
                      <div style="font-size:0.76rem;color:var(--bb-muted);"><?= e($da['vehicle_type']) ?> &bull; <?= e($da['vehicle_registration']) ?></div>
                    </td>
                    <td><span class="badge <?= status_badge_class($da['availability_status']) ?>"><?= e($da['availability_status']) ?></span></td>
                    <td><?= (int)$da['total_deliveries'] ?> total (<?= (int)$da['completed_bookings'] ?> tracked)</td>
                    <td><strong>&#9733; <?= number_format((float)$da['rating_avg'], 1) ?></strong></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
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
        { label: 'Listings', data: catData.map(c => Number(c.mat_count)), backgroundColor: '#16A34A', borderRadius: 6 },
        { label: 'Views', data: catData.map(c => Number(c.views)), backgroundColor: '#93C5FD', borderRadius: 6 }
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
        borderColor: '#D97706',
        backgroundColor: 'rgba(217, 119, 6, 0.16)',
        fill: true,
        tension: 0.3
      }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
  });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
