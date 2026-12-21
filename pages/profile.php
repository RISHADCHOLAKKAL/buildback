<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$userId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $state = trim($_POST['state'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        $lat = $_POST['latitude'] !== '' ? (float)$_POST['latitude'] : null;
        $lng = $_POST['longitude'] !== '' ? (float)$_POST['longitude'] : null;
        $isLockedRole = in_array($user['role'], ['driver', 'admin'], true);
        $canBuy = $isLockedRole ? 0 : (!empty($_POST['can_buy']) ? 1 : 0);
        $canSell = $isLockedRole ? 0 : (!empty($_POST['can_sell']) ? 1 : 0);
        if (!$isLockedRole && !$canBuy && !$canSell) {
            $canBuy = 1;
        }

        $photoPath = $user['profile_photo'];
        if (!empty($_FILES['profile_photo']['name'])) {
            $up = handle_file_upload($_FILES['profile_photo'], 'profiles');
            if (isset($up['error'])) {
                set_flash('error', $up['error']);
                redirect(BASE_URL . '/pages/profile.php');
            }
            $photoPath = $up['path'];
        }

        $stmt = db()->prepare(
            'UPDATE users SET full_name=?, phone=?, address=?, city=?, state=?, latitude=?, longitude=?, bio=?, can_buy=?, can_sell=?, profile_photo=? WHERE id=?'
        );
        $stmt->execute([$fullName, $phone, $address, $city, $state, $lat, $lng, $bio, $canBuy, $canSell, $photoPath, $userId]);
        set_flash('success', 'Profile updated successfully.');
        redirect(BASE_URL . '/pages/profile.php');
    }

    if ($action === 'change_password') {
        $curr = $_POST['current_password'] ?? '';
        $newP = $_POST['new_password'] ?? '';
        $confP = $_POST['confirm_password'] ?? '';
        if (!password_verify($curr, $user['password_hash'])) {
            set_flash('error', 'Current password is incorrect.');
        } elseif (strlen($newP) < 8 || $newP !== $confP) {
            set_flash('error', 'New password must be at least 8 characters and match confirmation.');
        } else {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($newP, PASSWORD_DEFAULT), $userId]);
            set_flash('success', 'Password changed successfully.');
        }
        redirect(BASE_URL . '/pages/profile.php');
    }

    if ($action === 'submit_verification') {
        if ($user['role'] === 'admin') {
            set_flash('error', 'Admin accounts do not require KYC verification.');
            redirect(BASE_URL . '/pages/profile.php');
        }
        $canVerifySeller = !empty($user['can_sell']);
        $canVerifyDriver = ($user['role'] === 'driver');
        if (!$canVerifySeller && !$canVerifyDriver) {
            set_flash('error', 'Verification is only required for Sellers and Drivers.');
            redirect(BASE_URL . '/pages/profile.php');
        }
        $verifType = $_POST['verification_type'] ?? ($canVerifyDriver ? 'driver' : 'seller');
        $allowedTypes = [];
        if ($canVerifySeller) $allowedTypes[] = 'seller';
        if ($canVerifyDriver) $allowedTypes[] = 'driver';
        if (!in_array($verifType, $allowedTypes, true)) {
            $verifType = $allowedTypes[0];
        }
        $docType = trim($_POST['document_type'] ?? '');
        $docNumber = trim($_POST['document_number'] ?? '');
        $bizName = trim($_POST['business_name'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if (empty($_FILES['document_file']['name'])) {
            set_flash('error', 'Please upload a verification document image or PDF.');
            redirect(BASE_URL . '/pages/profile.php');
        }
        $up = handle_file_upload($_FILES['document_file'], 'verifications', true);
        if (isset($up['error'])) {
            set_flash('error', $up['error']);
            redirect(BASE_URL . '/pages/profile.php');
        }

        $stmt = db()->prepare(
            'INSERT INTO user_verifications (user_id, verification_type, document_type, document_number, document_file, business_name, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $verifType, $docType, $docNumber, $up['path'], $bizName ?: null, $notes ?: null]);
        set_flash('success', 'Verification request submitted for admin review.');
        redirect(BASE_URL . '/pages/profile.php');
    }

    if ($action === 'deactivate_account' && $user['role'] !== 'admin') {
        $confirmPwd = $_POST['deactivate_password'] ?? '';
        if (!password_verify($confirmPwd, $user['password_hash'])) {
            set_flash('error', 'Incorrect password. Account was not deactivated.');
            redirect(BASE_URL . '/pages/profile.php#deactivate');
        }
        db()->prepare("UPDATE users SET account_status = 'suspended' WHERE id = ?")->execute([$userId]);
        logout_user();
        session_start();
        set_flash('info', 'Your account has been deactivated. Contact support if you wish to reactivate it.');
        redirect(BASE_URL . '/index.php');
    }
}

$isAdmin = ($user['role'] === 'admin');
$needsKyc = !$isAdmin && (!empty($user['can_sell']) || ($user['role'] === 'driver'));
$verifications = [];
if ($needsKyc) {
    $verifStmt = db()->prepare("SELECT * FROM user_verifications WHERE user_id = ? AND verification_type IN ('seller', 'driver') ORDER BY created_at DESC");
    $verifStmt->execute([$userId]);
    $verifications = $verifStmt->fetchAll();
}

$defaultVerifType = ($user['role'] === 'driver') ? 'driver' : 'seller';
$initials = strtoupper(substr($user['full_name'], 0, 1));

$pageTitle = $needsKyc ? 'Profile & Verification — BuildBack' : 'Profile Settings — BuildBack';
$sidebarActive = 'profile';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:20px;">
    <!-- Account Summary Header -->
    <div class="bb-card bb-card-body" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;">
      <div style="display:flex;align-items:center;gap:14px;min-width:0;">
        <?php if (!empty($user['profile_photo'])): ?>
          <img src="<?= asset_url($user['profile_photo']) ?>" alt="<?= e($user['full_name']) ?>" class="bb-avatar" style="width:56px;height:56px;">
        <?php else: ?>
          <div class="bb-avatar" style="width:56px;height:56px;font-size:1.3rem;"><?= e($initials) ?></div>
        <?php endif; ?>
        <div style="min-width:0;">
          <span class="eyebrow"><?= $needsKyc ? 'Account Settings &amp; KYC' : 'Account Settings' ?></span>
          <h1 class="font-display" style="font-size:1.65rem;margin:2px 0 4px;"><?= e($user['full_name']) ?></h1>
          <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:0.84rem;color:var(--bb-muted);">
            <span><?= e($user['email']) ?></span>
            <?php if ($isAdmin): ?>
              <span class="badge badge-green">Platform Administrator</span>
            <?php elseif (!empty($user['can_sell'])): ?>
              <span class="badge <?= $user['seller_verified'] ? 'badge-green' : 'badge-sand' ?>">Seller KYC: <?= $user['seller_verified'] ? 'Verified' : 'Pending' ?></span>
            <?php endif; ?>
            <?php if ($user['role'] === 'driver'): ?>
              <span class="badge <?= $user['driver_verified'] ? 'badge-green' : 'badge-sand' ?>">Driver KYC: <?= $user['driver_verified'] ? 'Verified' : 'Pending' ?></span>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if ($isAdmin): ?>
          <a href="<?= BASE_URL ?>/admin/dashboard.php" class="btn btn-secondary btn-sm">Admin Dashboard &rarr;</a>
        <?php endif; ?>
        <?php if ($needsKyc): ?>
          <a href="#kyc-verification" class="btn btn-terracotta btn-sm">KYC Verification</a>
        <?php endif; ?>
        <?php if (!$isAdmin && !empty($user['can_sell'])): ?>
          <a href="<?= BASE_URL ?>/seller/dashboard.php" class="btn btn-secondary btn-sm">Seller Dashboard &rarr;</a>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!$isAdmin && !empty($user['can_sell']) && empty($user['seller_verified'])): ?>
      <div class="bb-alert bb-alert-warning" style="margin-bottom:0;">
        <div>
          <strong>Seller KYC Verification Required for Verified Badge</strong>
          <div style="font-size:0.86rem;margin-top:2px;">
            Submit your business or contractor ID document in the <a href="#kyc-verification" style="text-decoration:underline;font-weight:700;">KYC Verification section</a> below for admin approval.
          </div>
        </div>
        <a href="#kyc-verification" class="btn btn-primary btn-sm">Fill KYC Now &darr;</a>
      </div>
    <?php endif; ?>

    <!-- 1. Profile & Contact Information -->
    <div class="bb-card bb-card-body">
      <div style="margin-bottom:18px;">
        <span class="eyebrow">Contact Details</span>
        <h2 style="font-size:1.25rem;margin:4px 0 4px;">Profile &amp; Location</h2>
        <p style="color:var(--bb-muted);margin:0;font-size:0.88rem;"><?= $isAdmin ? 'Manage your administrator contact details and profile photo.' : 'Manage your contact info, buyer/seller access, and pickup coordinates.' ?></p>
      </div>

      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_profile">
        <div class="bb-grid bb-grid-2" style="gap:14px;">
          <div class="form-group">
            <label class="form-label">Full Name / Business Name</label>
            <input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Phone Number</label>
            <input type="text" name="phone" class="form-control" value="<?= e($user['phone']) ?>" placeholder="+91 98XXXXXXXX">
          </div>
          <div class="form-group">
            <label class="form-label">Address</label>
            <input type="text" name="address" class="form-control" value="<?= e($user['address']) ?>" placeholder="Street, industrial area, or site">
          </div>
          <div class="form-group">
            <label class="form-label">City</label>
            <input type="text" name="city" class="form-control" value="<?= e($user['city']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">State</label>
            <input type="text" name="state" class="form-control" value="<?= e($user['state']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Profile Photo (JPG/PNG/WebP, max 5MB)</label>
            <input type="file" name="profile_photo" class="form-control" accept="image/*">
          </div>
          <div class="form-group">
            <label class="form-label">Latitude (for Nearby Discovery)</label>
            <input type="number" step="0.000001" name="latitude" id="profLat" class="form-control" value="<?= e($user['latitude']) ?>" placeholder="e.g., 12.9716">
          </div>
          <div class="form-group">
            <label class="form-label" style="display:flex;justify-content:space-between;align-items:center;">
              <span>Longitude</span>
              <button type="button" onclick="detectProfileCoords()" style="background:none;border:none;padding:0;color:var(--bb-green-text);font-size:0.76rem;font-weight:700;cursor:pointer;">Use My GPS</button>
            </label>
            <input type="number" step="0.000001" name="longitude" id="profLng" class="form-control" value="<?= e($user['longitude']) ?>" placeholder="e.g., 77.5946">
          </div>
        </div>

        <div class="form-group" style="margin-top:14px;">
          <label class="form-label">Bio / Company Overview</label>
          <textarea name="bio" class="form-control" placeholder="Describe your company, contractor experience, or typical surplus materials..."><?= e($user['bio']) ?></textarea>
        </div>

        <?php if (!$isAdmin && $user['role'] !== 'driver'): ?>
          <div style="display:flex;gap:20px;margin-bottom:16px;flex-wrap:wrap;">
            <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:0.9rem;">
              <input type="checkbox" name="can_buy" value="1" <?= $user['can_buy'] ? 'checked' : '' ?>> Enable Buyer Features
            </label>
            <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:0.9rem;">
              <input type="checkbox" name="can_sell" value="1" <?= $user['can_sell'] ? 'checked' : '' ?>> Enable Seller Features
            </label>
          </div>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary">Save Profile Changes</button>
      </form>
    </div>

    <!-- 2. Seller & Driver Verification (KYC) + Submission History -->
    <?php if ($needsKyc): ?>
    <div class="bb-card bb-card-body" id="kyc-verification">
      <div style="margin-bottom:18px;">
        <span class="eyebrow">KYC &amp; Trust Badges</span>
        <h2 style="margin:4px 0 4px;font-size:1.25rem;">Seller &amp; Driver Verification (KYC)</h2>
        <p style="margin:0;color:var(--bb-muted);font-size:0.88rem;">Upload GST certificate, contractor license, business ID, or driver &amp; vehicle proof for admin review.</p>
      </div>

      <div class="bb-grid bb-grid-2" style="gap:24px;align-items:start;">
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="submit_verification">
          <div class="bb-grid bb-grid-2" style="gap:12px;margin-bottom:12px;">
            <div class="form-group">
              <label class="form-label">Verification Type</label>
              <select name="verification_type" class="form-select">
                <?php if (!empty($user['can_sell'])): ?>
                  <option value="seller" <?= $defaultVerifType === 'seller' ? 'selected' : '' ?>>Seller / Contractor Verification</option>
                <?php endif; ?>
                <?php if ($user['role'] === 'driver'): ?>
                  <option value="driver" <?= $defaultVerifType === 'driver' ? 'selected' : '' ?>>Driver License / Vehicle Verification</option>
                <?php endif; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Document Type</label>
              <input type="text" name="document_type" class="form-control" required placeholder="e.g., GST Certificate, Contractor ID">
            </div>
            <div class="form-group">
              <label class="form-label">Document Number</label>
              <input type="text" name="document_number" class="form-control" required placeholder="ID / Registration Number">
            </div>
            <div class="form-group">
              <label class="form-label">Business Name (Optional)</label>
              <input type="text" name="business_name" class="form-control" placeholder="Company or firm name">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Upload Document (Image or PDF)</label>
            <input type="file" name="document_file" class="form-control" required accept=".jpg,.jpeg,.png,.webp,.pdf">
          </div>
          <div class="form-group">
            <label class="form-label">Notes (Optional)</label>
            <input type="text" name="notes" class="form-control" placeholder="Additional context for reviewer">
          </div>
          <button type="submit" class="btn btn-terracotta">Submit Verification Request</button>
        </form>

        <div style="background:var(--bb-bg);border:1px solid var(--bb-border);border-radius:var(--bb-radius-md);padding:16px;">
          <h3 style="margin:0 0 12px;font-size:1rem;">Submitted Verification History</h3>
          <?php if (empty($verifications)): ?>
            <p style="color:var(--bb-muted);font-size:0.86rem;margin:0;">No verification requests submitted yet. Submit your KYC document on the left to get verified.</p>
          <?php else: ?>
            <div style="display:flex;flex-direction:column;gap:10px;">
              <?php foreach ($verifications as $v): ?>
                <div style="padding:10px 12px;background:var(--bb-surface);border:1px solid var(--bb-border);border-radius:var(--bb-radius-md);display:flex;justify-content:space-between;align-items:center;gap:8px;">
                  <div style="min-width:0;">
                    <div style="font-weight:600;font-size:0.88rem;"><?= e(ucfirst($v['verification_type'])) ?> &mdash; <?= e($v['document_type']) ?></div>
                    <div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($v['document_number']) ?> &bull; <?= time_ago($v['created_at']) ?></div>
                  </div>
                  <span class="badge <?= status_badge_class($v['status']) ?>"><?= e(ucfirst($v['status'])) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- 3. Security & Password -->
    <div class="bb-card bb-card-body">
      <div style="margin-bottom:16px;">
        <span class="eyebrow">Security</span>
        <h2 style="margin:4px 0 0;font-size:1.2rem;">Change Password</h2>
      </div>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">
        <div class="bb-grid bb-grid-3" style="gap:14px;margin-bottom:14px;">
          <div class="form-group">
            <label class="form-label">Current Password</label>
            <input type="password" name="current_password" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">New Password (min 8 chars)</label>
            <input type="password" name="new_password" class="form-control" required minlength="8">
          </div>
          <div class="form-group">
            <label class="form-label">Confirm New Password</label>
            <input type="password" name="confirm_password" class="form-control" required minlength="8">
          </div>
        </div>
        <button type="submit" class="btn btn-secondary">Update Password</button>
      </form>
    </div>

    <?php if ($user['role'] !== 'admin'): ?>
    <!-- 4. Account Deactivation -->
    <div class="bb-card bb-card-body" id="deactivate" style="border-color:rgba(220,38,38,0.28);">
      <div style="margin-bottom:12px;">
        <span class="eyebrow" style="color:#DC2626;">Danger Zone</span>
        <h2 style="margin:4px 0 4px;font-size:1.15rem;">Deactivate Account</h2>
        <p style="margin:0;font-size:0.86rem;color:var(--bb-muted);">Temporarily disable your BuildBack login. Your past order records and receipts remain safely archived for auditing.</p>
      </div>
      <form method="post" onsubmit="return confirm('Are you sure you want to deactivate your account? You will be signed out immediately.');" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="deactivate_account">
        <input type="password" name="deactivate_password" class="form-control" style="max-width:260px;" required placeholder="Confirm your current password">
        <button type="submit" class="btn btn-danger btn-sm">Deactivate My Account</button>
      </form>
    </div>
    <?php endif; ?>
  </main>
</div>

<script>
function detectProfileCoords() {
  if (!navigator.geolocation) {
    showToast('Geolocation is not supported by your browser.', 'warning');
    return;
  }
  navigator.geolocation.getCurrentPosition(pos => {
    document.getElementById('profLat').value = pos.coords.latitude.toFixed(6);
    document.getElementById('profLng').value = pos.coords.longitude.toFixed(6);
    showToast('GPS coordinates filled! Click Save Profile Changes to store.', 'success');
  }, () => {
    showToast('Unable to access your GPS location.', 'error');
  });
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

