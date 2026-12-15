<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    redirect(dashboard_url_for_user(current_user()));
}

$errors = [];
$old = ['full_name' => '', 'email' => '', 'phone' => '', 'city' => '', 'role' => 'buyer'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $role = $_POST['role'] ?? 'buyer';
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    $old = compact('full_name', 'email', 'phone', 'city', 'role');
    $old['full_name'] = $fullName;

    if (strlen($fullName) < 2) $errors[] = 'Please enter your full name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters long.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';
    if (!in_array($role, ['buyer', 'seller', 'driver'], true)) $role = 'buyer';

    if (empty($errors)) {
        $check = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$email]);
        if ($check->fetch()) {
            $errors[] = 'An account with this email already exists.';
        } else {
            // A registered buyer/seller can act as both Buyer and Seller
            $canBuy = ($role === 'driver') ? 0 : 1;
            $canSell = ($role === 'driver') ? 0 : 1;

            $stmt = db()->prepare(
                'INSERT INTO users (full_name, email, phone, password_hash, role, can_buy, can_sell, city, account_status, email_verified)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            );
            $stmt->execute([
                $fullName,
                $email,
                $phone ?: null,
                password_hash($password, PASSWORD_DEFAULT),
                $role,
                $canBuy,
                $canSell,
                $city ?: null,
                'active',
            ]);
            $newId = (int)db()->lastInsertId();
            $user = db()->query("SELECT * FROM users WHERE id = {$newId}")->fetch();
            login_user($user);
            create_notification(
                $newId,
                'welcome',
                'Welcome to BuildBack!',
                $role === 'driver'
                    ? 'Complete your vehicle & license registration to start accepting transport bookings.'
                    : 'Your account supports both buying and selling construction materials. Complete verification to build trust.',
                $role === 'driver' ? BASE_URL . '/driver/register_driver.php' : BASE_URL . '/pages/profile.php'
            );
            set_flash('success', 'Account created! Welcome to BuildBack.');
            if ($role === 'driver') {
                redirect(BASE_URL . '/driver/register_driver.php');
            }
            redirect(dashboard_url_for_user($user));
        }
    }
}

$pageTitle = 'Create Account — BuildBack';
require_once __DIR__ . '/../includes/header.php';
?>
<main class="bb-container bb-page-shell" style="max-width:560px;">
  <div class="bb-surface-frame bb-card-body" style="padding:32px;">
    <span class="eyebrow">Join BuildBack</span>
    <h1 class="font-display" style="font-size:2rem;margin:8px 0 6px;">Create Your Account</h1>
    <p style="color:var(--bb-muted);margin-top:0;margin-bottom:22px;font-size:0.92rem;">
      Buyers and Sellers automatically receive dual access to both purchase and sell leftover construction materials.
    </p>

    <?php if ($errors): ?>
      <div class="bb-alert bb-alert-error">
        <div>
          <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label">Primary Account Type</label>
        <select name="role" class="form-select" required>
          <option value="buyer" <?= $old['role'] === 'buyer' ? 'selected' : '' ?>>Buyer &amp; Seller (Individual / Contractor)</option>
          <option value="seller" <?= $old['role'] === 'seller' ? 'selected' : '' ?>>Seller &amp; Buyer (Construction Company / Supplier)</option>
          <option value="driver" <?= $old['role'] === 'driver' ? 'selected' : '' ?>>Transport Driver (Vehicle Owner / Carrier)</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Full Name / Company Name</label>
        <input type="text" name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" required placeholder="e.g., Arjun Builders">
      </div>
      <div class="bb-grid bb-grid-2">
        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>" required placeholder="you@company.com">
        </div>
        <div class="form-group">
          <label class="form-label">Phone Number</label>
          <input type="text" name="phone" class="form-control" value="<?= e($old['phone']) ?>" placeholder="+91 98XXXXXXXX">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">City</label>
        <input type="text" name="city" class="form-control" value="<?= e($old['city']) ?>" placeholder="e.g., Bengaluru">
      </div>
      <div class="bb-grid bb-grid-2">
        <div class="form-group">
          <label class="form-label">Password (min 8 chars)</label>
          <input type="password" name="password" class="form-control" required minlength="8">
        </div>
        <div class="form-group">
          <label class="form-label">Confirm Password</label>
          <input type="password" name="password_confirm" class="form-control" required minlength="8">
        </div>
      </div>
      <button type="submit" class="btn btn-primary btn-lg" style="width:100%;margin-top:8px;">Create Account &rarr;</button>
    </form>

    <p style="text-align:center;margin-top:18px;font-size:0.88rem;color:var(--bb-muted);">
      Already registered? <a href="<?= BASE_URL ?>/auth/login.php" style="color:var(--bb-green-text);font-weight:600;">Sign In</a>
    </p>
  </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

