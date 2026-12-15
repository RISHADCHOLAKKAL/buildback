<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (($_POST['action'] ?? '') === 'mark_all') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$uid]);
        set_flash('success', 'All notifications marked as read.');
    }
    redirect(BASE_URL . '/pages/notifications.php');
}

$stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50');
$stmt->execute([$uid]);
$notifications = $stmt->fetchAll();

// Mark viewed ones as read
$pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$uid]);

$pageTitle = 'Notifications — BuildBack';
$sidebarActive = 'notifications';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;flex-wrap:wrap;gap:10px;">
      <div>
        <span class="eyebrow">Inbox</span>
        <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 0;">Notifications</h1>
      </div>
      <?php if ($notifications): ?>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="mark_all">
          <button type="submit" class="btn btn-secondary btn-sm">Mark All Read</button>
        </form>
      <?php endif; ?>
    </div>

    <?php if (empty($notifications)): ?>
      <div class="bb-card bb-card-body"><p style="margin:0;color:var(--bb-muted);">You have no notifications yet.</p></div>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:10px;">
        <?php foreach ($notifications as $n): ?>
          <div class="bb-card bb-card-body" style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
            <div>
              <div style="font-weight:700;"><?= e($n['title']) ?></div>
              <p style="margin:4px 0 2px;font-size:0.88rem;color:var(--bb-muted);"><?= e($n['message']) ?></p>
              <span style="font-size:0.75rem;color:var(--bb-muted);"><?= time_ago($n['created_at']) ?></span>
            </div>
            <?php if ($n['link_url']): ?>
              <a href="<?= e($n['link_url']) ?>" class="btn btn-secondary btn-sm">Open &rarr;</a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

