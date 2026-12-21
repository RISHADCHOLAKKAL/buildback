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
    $accountType = $_POST['role'] ?? 'buyer';
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    $old = [
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone,
        'city' => $city,
        'role' => $accountType,
    ];

    if (strlen($fullName) < 2) $errors[] = 'Please enter your full name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters long.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';
    if (!in_array($accountType, ['buyer', 'seller', 'both', 'driver'], true)) {
        $accountType = 'buyer';
    }

    if (empty($errors)) {
        $check = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$email]);
        if ($check->fetch()) {
            $errors[] = 'An account with this email already exists.';
        } else {
            [$dbRole, $canBuy, $canSell] = match ($accountType) {
                'buyer'  => ['buyer', 1, 0],
                'seller' => ['seller', 0, 1],
                'both'   => ['seller', 1, 1],
                'driver' => ['driver', 0, 0],
            };

            $stmt = db()->prepare(
                'INSERT INTO users (full_name, email, phone, password_hash, role, can_buy, can_sell, city, account_status, email_verified)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            );
            $stmt->execute([
                $fullName,
                $email,
                $phone ?: null,
                password_hash($password, PASSWORD_DEFAULT),
                $dbRole,
                $canBuy,
                $canSell,
                $city ?: null,
                'active',
            ]);
            $newId = (int)db()->lastInsertId();
            $user = db()->query("SELECT * FROM users WHERE id = {$newId}")->fetch();
            login_user($user);

            $welcomeMsg = match ($accountType) {
                'driver' => 'Complete your vehicle & license registration to start accepting transport bookings.',
                'buyer'  => 'Your Buyer account is active. Browse surplus materials, run AI checks, and send offers.',
                'seller' => 'Your Seller account is active. List leftover construction materials and verify your profile to build trust.',
                default  => 'Your Seller & Buyer account supports both listing and purchasing construction materials.',
            };
            create_notification(
                $newId,
                'welcome',
                'Welcome to BuildBack!',
                $welcomeMsg,
                $accountType === 'driver'
                    ? BASE_URL . '/driver/register_driver.php'
                    : ($accountType === 'buyer' ? BASE_URL . '/buyer/dashboard.php' : BASE_URL . '/pages/profile.php#kyc-verification')
            );

            if (in_array($accountType, ['seller', 'both'], true)) {
                create_notification(
                    $newId,
                    'kyc_required',
                    'Complete Seller KYC Verification',
                    'Upload your Contractor ID, GST certificate, or business proof on your Profile page to unlock the Verified Seller badge.',
                    BASE_URL . '/pages/profile.php#kyc-verification'
                );
                set_flash('info', 'Account created! Complete your Seller KYC verification below to earn the Verified Seller badge (or open your Seller Dashboard anytime).');
                redirect(BASE_URL . '/pages/profile.php?onboarding=seller#kyc-verification');
            }

            set_flash('success', 'Account created! Welcome to BuildBack.');
            if ($accountType === 'driver') {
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
      Select whether you want to join as a Buyer, Seller, Seller &amp; Buyer (both), or Transport Driver.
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
        <label class="form-label">Account Type</label>
        <select name="role" class="form-select" required>
          <option value="buyer" <?= $old['role'] === 'buyer' ? 'selected' : '' ?>>Buyer (Buy Surplus Materials)</option>
          <option value="seller" <?= $old['role'] === 'seller' ? 'selected' : '' ?>>Seller (Sell Surplus Materials)</option>
          <option value="both" <?= $old['role'] === 'both' ? 'selected' : '' ?>>Seller &amp; Buyer (Buy &amp; Sell Materials)</option>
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

