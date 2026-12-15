<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'create_alert') {
        $catId = $_POST['category_id'] !== '' ? (int)$_POST['category_id'] : null;
        $city = trim($_POST['city'] ?? '');
        $maxPrice = $_POST['max_price'] !== '' ? (float)$_POST['max_price'] : null;

        log_user_activity($uid, 'alert_subscription', null, $catId, null, $city ?: null, [
            'max_price' => $maxPrice,
            'active' => true,
        ]);
        set_flash('success', 'Material availability alert created! You will receive notifications when matching stock is listed.');
    } elseif ($action === 'delete_alert') {
        $alertId = (int)($_POST['alert_id'] ?? 0);
        $pdo->prepare("DELETE FROM user_activity WHERE id = ? AND user_id = ? AND activity_type = 'alert_subscription'")->execute([$alertId, $uid]);
        set_flash('info', 'Availability alert removed.');
    }
    redirect(BASE_URL . '/buyer/alerts.php');
}

$categories = get_active_categories();
$alertsStmt = $pdo->prepare(
    "SELECT ua.*, c.name AS category_name
     FROM user_activity ua
     LEFT JOIN categories c ON c.id = ua.category_id
     WHERE ua.user_id = ? AND ua.activity_type = 'alert_subscription'
     ORDER BY ua.created_at DESC"
);
$alertsStmt->execute([$uid]);
$alerts = $alertsStmt->fetchAll();

$pageTitle = 'Material Availability Alerts — BuildBack';
$sidebarActive = 'favorites';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:20px;">
    <div class="bb-card bb-card-body">
      <span class="eyebrow">Availability Alerts</span>
      <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 8px;">Get Notified When Materials Arrive</h1>
      <p style="color:var(--bb-muted);margin:0 0 18px;">Create alerts for specific categories, cities, or maximum budgets.</p>

      <form method="post" class="bb-grid bb-grid-3" style="align-items:end;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_alert">
        <div>
          <label class="form-label">Category</label>
          <select name="category_id" class="form-select">
            <option value="">Any Category</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label">City (Optional)</label>
          <input type="text" name="city" class="form-control" placeholder="e.g., Bengaluru">
        </div>
        <div>
          <label class="form-label">Max Price ₹ (Optional)</label>
          <input type="number" step="0.01" name="max_price" class="form-control" placeholder="e.g., 25000">
        </div>
        <div>
          <button type="submit" class="btn btn-primary">Create Alert</button>
        </div>
      </form>
    </div>

    <div class="bb-card bb-card-body">
      <h2 style="margin-top:0;font-size:1.2rem;">Your Active Alerts</h2>
      <?php if (empty($alerts)): ?>
        <p style="color:var(--bb-muted);">No alerts set yet.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:10px;">
          <?php foreach ($alerts as $al): $meta = json_decode((string)$al['metadata'], true) ?: []; ?>
            <div style="padding:12px 14px;border:1px solid var(--bb-border);border-radius:12px;display:flex;justify-content:space-between;align-items:center;gap:12px;">
              <div>
                <strong><?= e($al['category_name'] ?: 'All Categories') ?></strong>
                <div style="font-size:0.82rem;color:var(--bb-muted);">
                  City: <?= e($al['location_query'] ?: 'Any') ?> &bull;
                  Max Price: <?= !empty($meta['max_price']) ? format_currency($meta['max_price']) : 'Any' ?>
                </div>
              </div>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_alert">
                <input type="hidden" name="alert_id" value="<?= (int)$al['id'] ?>">
                <button type="submit" class="btn btn-ghost btn-sm" style="color:#DC2626;">Remove</button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

