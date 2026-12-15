<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    redirect(dashboard_url_for_user(current_user()));
}

$error = '';
$email = '';
$redirectTarget = $_GET['redirect'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $redirectTarget = $_POST['redirect'] ?? '';

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $error = 'Invalid email or password.';
    } elseif (in_array($user['account_status'], ['suspended', 'banned'], true)) {
        $error = 'Your account is currently ' . $user['account_status'] . '. Contact platform support.';
    } else {
        login_user($user);
        set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
        if ($redirectTarget && str_starts_with($redirectTarget, '/') && !str_starts_with($redirectTarget, '//')) {
            redirect($redirectTarget);
        }
        redirect(dashboard_url_for_user($user));
    }
}

$pageTitle = 'Sign In — BuildBack';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="bb-container bb-page-shell" style="max-width:480px;">
  <div class="bb-surface-frame bb-card-body" style="padding:32px;">
    <span class="eyebrow">Welcome Back</span>
    <h1 class="font-display" style="font-size:2rem;margin:8px 0 6px;">Sign In to BuildBack</h1>
    <p style="color:var(--bb-muted);margin-top:0;margin-bottom:22px;font-size:0.92rem;">
      Access your marketplace listings, AI inspections, bargaining chats, and deliveries.
    </p>

    <?php if ($error): ?>
      <div class="bb-alert bb-alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect" value="<?= e($redirectTarget) ?>">
      <div class="form-group">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-control" value="<?= e($email) ?>" required autofocus>
      </div>
      <div class="form-group">
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <label class="form-label">Password</label>
          <a href="<?= BASE_URL ?>/auth/forgot_password.php" style="font-size:0.8rem;color:var(--bb-green-text);font-weight:600;">Forgot password?</a>
        </div>
        <input type="password" name="password" class="form-control" required>
      </div>
      <button type="submit" class="btn btn-primary btn-lg" style="width:100%;margin-top:8px;">Sign In &rarr;</button>
    </form>

    <div class="bb-sand-box" style="padding:14px 16px;margin-top:20px;font-size:0.8rem;">
      <div style="font-weight:700;margin-bottom:6px;color:var(--bb-ink);">Seeded Local Accounts (XAMPP Testing):</div>
      <div>Admin: <code>admin@buildback.local</code> / <code>Admin@123</code></div>
      <div>Seller/Buyer: <code>arjun@buildback.local</code> / <code>Builder@123</code></div>
      <div>Buyer/Seller: <code>meera@buildback.local</code> / <code>Builder@123</code></div>
      <div>Driver: <code>ramesh@buildback.local</code> / <code>Driver@123</code></div>
    </div>

    <p style="text-align:center;margin-top:18px;font-size:0.88rem;color:var(--bb-muted);">
      New to BuildBack? <a href="<?= BASE_URL ?>/auth/register.php" style="color:var(--bb-green-text);font-weight:600;">Create an account</a>
    </p>
  </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

