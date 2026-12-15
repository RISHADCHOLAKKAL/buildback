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
        $canBuy = ($user['role'] === 'driver') ? (int)$user['can_buy'] : (!empty($_POST['can_buy']) ? 1 : 0);
        $canSell = ($user['role'] === 'driver') ? (int)$user['can_sell'] : (!empty($_POST['can_sell']) ? 1 : 0);
        if ($user['role'] !== 'driver' && !$canBuy && !$canSell) {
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
        $verifType = $_POST['verification_type'] ?? 'seller';
        if (!in_array($verifType, ['account', 'seller', 'driver'], true)) $verifType = 'seller';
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
}

$verifStmt = db()->prepare('SELECT * FROM user_verifications WHERE user_id = ? ORDER BY created_at DESC');
$verifStmt->execute([$userId]);
$verifications = $verifStmt->fetchAll();

$pageTitle = 'Profile & Verification — BuildBack';
$sidebarActive = 'profile';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:22px;">
    <div class="bb-card bb-card-body">
      <span class="eyebrow">Account Settings</span>
      <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 4px;">Profile &amp; Contact Information</h1>
      <p style="color:var(--bb-muted);margin:0 0 20px;">Manage your contact details, dual buyer/seller capabilities, and photo.</p>

      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_profile">
        <div class="bb-grid bb-grid-2">
          <div class="form-group">
            <label class="form-label">Full Name / Business Name</label>
            <input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Phone Number</label>
            <input type="text" name="phone" class="form-control" value="<?= e($user['phone']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Address</label>
            <input type="text" name="address" class="form-control" value="<?= e($user['address']) ?>">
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
            <input type="number" step="0.000001" name="latitude" class="form-control" value="<?= e($user['latitude']) ?>" placeholder="e.g., 12.9716">
          </div>
          <div class="form-group">
            <label class="form-label">Longitude</label>
            <input type="number" step="0.000001" name="longitude" class="form-control" value="<?= e($user['longitude']) ?>" placeholder="e.g., 77.5946">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Bio / Company Overview</label>
          <textarea name="bio" class="form-control"><?= e($user['bio']) ?></textarea>
        </div>
        <?php if ($user['role'] !== 'driver'): ?>
          <div style="display:flex;gap:20px;margin-bottom:18px;flex-wrap:wrap;">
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

    <div class="bb-grid bb-grid-2">
      <div class="bb-card bb-card-body">
        <span class="eyebrow">Trust Badges</span>
        <h2 style="margin:6px 0 14px;font-size:1.25rem;">Account &amp; Role Verification</h2>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
          <span class="badge <?= $user['email_verified'] ? 'badge-green' : 'badge-neutral' ?>">Account: <?= $user['email_verified'] ? 'Verified' : 'Unverified' ?></span>
          <span class="badge <?= $user['seller_verified'] ? 'badge-green' : 'badge-sand' ?>">Seller: <?= $user['seller_verified'] ? 'Verified' : 'Pending / Not Verified' ?></span>
          <span class="badge <?= $user['driver_verified'] ? 'badge-green' : 'badge-sand' ?>">Driver: <?= $user['driver_verified'] ? 'Verified' : 'Not Verified' ?></span>
        </div>

        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="submit_verification">
          <div class="form-group">
            <label class="form-label">Verification Type</label>
            <select name="verification_type" class="form-select">
              <option value="seller">Seller / Contractor Verification</option>
              <option value="account">Identity / Account Verification</option>
              <option value="driver">Driver License / Vehicle Verification</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Document Type</label>
            <input type="text" name="document_type" class="form-control" required placeholder="e.g., GST Certificate, Contractor ID, Driving License">
          </div>
          <div class="form-group">
            <label class="form-label">Document Number</label>
            <input type="text" name="document_number" class="form-control" required placeholder="ID / Registration Number">
          </div>
          <div class="form-group">
            <label class="form-label">Business Name (Optional)</label>
            <input type="text" name="business_name" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Upload Document (Image or PDF)</label>
            <input type="file" name="document_file" class="form-control" required accept=".jpg,.jpeg,.png,.webp,.pdf">
          </div>
          <div class="form-group">
            <label class="form-label">Notes</label>
            <input type="text" name="notes" class="form-control" placeholder="Additional context for reviewer">
          </div>
          <button type="submit" class="btn btn-terracotta">Submit Verification Request</button>
        </form>
      </div>

      <div class="bb-card bb-card-body">
        <span class="eyebrow">Security</span>
        <h2 style="margin:6px 0 14px;font-size:1.25rem;">Change Password</h2>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="change_password">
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
          <button type="submit" class="btn btn-secondary">Update Password</button>
        </form>

        <h3 style="margin:26px 0 10px;font-size:1.05rem;">Submitted Verification History</h3>
        <?php if (empty($verifications)): ?>
          <p style="color:var(--bb-muted);font-size:0.86rem;">No verification requests submitted yet.</p>
        <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:8px;">
            <?php foreach ($verifications as $v): ?>
              <div style="padding:10px 12px;border:1px solid var(--bb-border);border-radius:12px;display:flex;justify-content:space-between;align-items:center;gap:8px;">
                <div>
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
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

