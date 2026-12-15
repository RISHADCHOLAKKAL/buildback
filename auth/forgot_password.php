<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$message = '';
$resetLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $stmt = db()->prepare('SELECT id, full_name FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user) {
        $token = bin2hex(random_bytes(24));
        $expires = date('Y-m-d H:i:s', time() + 3600);
        $upd = db()->prepare('UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?');
        $upd->execute([$token, $expires, (int)$user['id']]);
        $resetLink = BASE_URL . '/auth/reset_password.php?token=' . urlencode($token);
    }
    $message = 'If an account matches that email, a password reset link has been generated (valid for 1 hour).';
}

$pageTitle = 'Forgot Password — BuildBack';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="bb-container bb-page-shell" style="max-width:480px;">
  <div class="bb-surface-frame bb-card-body" style="padding:32px;">
    <span class="eyebrow">Account Recovery</span>
    <h1 class="font-display" style="font-size:1.9rem;margin:8px 0 10px;">Reset Your Password</h1>
    <p style="color:var(--bb-muted);font-size:0.9rem;margin-bottom:20px;">Enter your registered email address to generate a password reset link.</p>

    <?php if ($message): ?>
      <div class="bb-alert bb-alert-info">
        <div>
          <div><?= e($message) ?></div>
          <?php if ($resetLink): ?>
            <div style="margin-top:8px;">
              <strong>Local XAMPP Reset Link:</strong><br>
              <a href="<?= e($resetLink) ?>" style="text-decoration:underline;word-break:break-all;"><?= e($resetLink) ?></a>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-control" required placeholder="you@company.com">
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;">Generate Reset Link</button>
    </form>
  </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

