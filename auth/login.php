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

    <form method="post" id="loginForm">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect" value="<?= e($redirectTarget) ?>">
      <div class="form-group">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" id="loginEmail" class="form-control" value="<?= e($email) ?>" required autofocus>
      </div>
      <div class="form-group">
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <label class="form-label">Password</label>
          <a href="<?= BASE_URL ?>/auth/forgot_password.php" style="font-size:0.8rem;color:var(--bb-green-text);font-weight:600;">Forgot password?</a>
        </div>
        <input type="password" name="password" id="loginPassword" class="form-control" required>
      </div>
      <button type="submit" id="loginSubmitBtn" class="btn btn-primary btn-lg" style="width:100%;margin-top:8px;">Sign In &rarr;</button>
    </form>

    <div class="bb-sand-box" style="padding:14px 16px;margin-top:20px;">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
        <span style="font-weight:700;font-size:0.82rem;color:var(--bb-ink);">One-Click Demo Login</span>
        <span style="font-size:0.72rem;color:var(--bb-muted);">Click to fill &amp; sign in</span>
      </div>
      <div class="demo-login-grid">
        <button type="button" class="demo-login-btn" onclick="quickDemoLogin('admin@buildback.local', 'Admin@123')">
          <strong>Admin</strong>
          <span>admin@buildback.local</span>
        </button>
        <button type="button" class="demo-login-btn" onclick="quickDemoLogin('arjun@buildback.local', 'Builder@123')">
          <strong>Seller / Buyer (Arjun)</strong>
          <span>arjun@buildback.local</span>
        </button>
        <button type="button" class="demo-login-btn" onclick="quickDemoLogin('meera@buildback.local', 'Builder@123')">
          <strong>Buyer / Seller (Meera)</strong>
          <span>meera@buildback.local</span>
        </button>
        <button type="button" class="demo-login-btn" onclick="quickDemoLogin('ramesh@buildback.local', 'Driver@123')">
          <strong>Driver (Ramesh)</strong>
          <span>ramesh@buildback.local</span>
        </button>
      </div>
    </div>

    <p style="text-align:center;margin-top:18px;font-size:0.88rem;color:var(--bb-muted);">
      New to BuildBack? <a href="<?= BASE_URL ?>/auth/register.php" style="color:var(--bb-green-text);font-weight:600;">Create an account</a>
    </p>
  </div>
</main>
<script>
function quickDemoLogin(email, password) {
  const emailEl = document.getElementById('loginEmail');
  const passEl = document.getElementById('loginPassword');
  const btnEl = document.getElementById('loginSubmitBtn');
  const formEl = document.getElementById('loginForm');
  if (!emailEl || !passEl || !formEl) return;
  emailEl.value = email;
  passEl.value = password;
  if (btnEl) {
    btnEl.disabled = true;
    btnEl.textContent = 'Signing in...';
  }
  formEl.submit();
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

