<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$validUser = null;

if ($token !== '') {
    $stmt = db()->prepare('SELECT id, full_name FROM users WHERE reset_token = ? AND reset_expires > NOW() LIMIT 1');
    $stmt->execute([$token]);
    $validUser = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $pass = $_POST['password'] ?? '';
    $conf = $_POST['password_confirm'] ?? '';
    if (!$validUser) {
        $error = 'Reset link is invalid or has expired.';
    } elseif (strlen($pass) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($pass !== $conf) {
        $error = 'Passwords do not match.';
    } else {
        $upd = db()->prepare('UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?');
        $upd->execute([password_hash($pass, PASSWORD_DEFAULT), (int)$validUser['id']]);
        set_flash('success', 'Password updated successfully. You may now sign in.');
        redirect(BASE_URL . '/auth/login.php');
    }
}

$pageTitle = 'Set New Password — BuildBack';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="bb-container bb-page-shell" style="max-width:480px;">
  <div class="bb-surface-frame bb-card-body" style="padding:32px;">
    <span class="eyebrow">Account Recovery</span>
    <h1 class="font-display" style="font-size:1.9rem;margin:8px 0 12px;">Choose New Password</h1>

    <?php if ($error): ?>
      <div class="bb-alert bb-alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$validUser): ?>
      <div class="bb-alert bb-alert-warning">This password reset link is invalid or expired. <a href="<?= BASE_URL ?>/auth/forgot_password.php" style="text-decoration:underline;">Request a new one</a>.</div>
    <?php else: ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="form-group">
          <label class="form-label">New Password (min 8 chars)</label>
          <input type="password" name="password" class="form-control" required minlength="8">
        </div>
        <div class="form-group">
          <label class="form-label">Confirm New Password</label>
          <input type="password" name="password_confirm" class="form-control" required minlength="8">
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Update Password</button>
      </form>
    <?php endif; ?>
  </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

