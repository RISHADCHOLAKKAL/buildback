<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    foreach ($_POST['settings'] ?? [] as $k => $v) {
        $pdo->prepare('UPDATE system_settings SET setting_value = ? WHERE setting_key = ?')->execute([trim((string)$v), $k]);
    }
    set_flash('success', 'System settings saved.');
    redirect(BASE_URL . '/admin/settings.php');
}

$settings = $pdo->query('SELECT * FROM system_settings ORDER BY setting_group ASC, id ASC')->fetchAll();

$pageTitle = 'System Settings — BuildBack Admin';
$sidebarActive = 'admin_settings';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div class="bb-card bb-card-body" style="padding:26px;">
      <span class="eyebrow">Configuration</span>
      <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 18px;">Platform System Settings</h1>
      <form method="post">
        <?= csrf_field() ?>
        <?php foreach ($settings as $s): ?>
          <div class="form-group">
            <label class="form-label"><?= e($s['setting_key']) ?> <span style="font-weight:400;color:var(--bb-muted);">(<?= e($s['description']) ?>)</span></label>
            <input type="text" name="settings[<?= e($s['setting_key']) ?>]" class="form-control" value="<?= e($s['setting_value']) ?>">
          </div>
        <?php endforeach; ?>
        <button type="submit" class="btn btn-primary">Save Settings</button>
      </form>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

