<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $uid = (int)($_POST['user_id'] ?? 0);
    $status = $_POST['account_status'] ?? 'active';
    $role = $_POST['role'] ?? '';
    if ($uid > 0 && $uid !== (int)$admin['id']) {
        if (in_array($status, ['active', 'pending', 'suspended', 'banned'], true)) {
            $pdo->prepare('UPDATE users SET account_status = ? WHERE id = ?')->execute([$status, $uid]);
        }
        if (in_array($role, ['buyer', 'seller', 'driver', 'admin'], true)) {
            if ($role === 'admin') {
                $pdo->prepare('UPDATE users SET role = ?, can_buy = 0, can_sell = 0, seller_verified = 0, driver_verified = 0 WHERE id = ?')->execute([$role, $uid]);
            } elseif ($role === 'driver') {
                $pdo->prepare('UPDATE users SET role = ?, can_buy = 0, can_sell = 0, seller_verified = 0 WHERE id = ?')->execute([$role, $uid]);
            } else {
                $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $uid]);
            }
        }
        set_flash('success', 'User account updated.');
    }
    redirect(BASE_URL . '/admin/users.php');
}

$roleFilter = $_GET['role'] ?? '';
$where = '1=1';
$params = [];
if (in_array($roleFilter, ['buyer', 'seller', 'driver', 'admin'], true)) {
    $where = 'role = ?';
    $params[] = $roleFilter;
}
$stmt = $pdo->prepare("SELECT * FROM users WHERE {$where} ORDER BY created_at DESC");
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle = 'Manage Users — BuildBack Admin';
$sidebarActive = 'admin_users';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:18px;">
      <div>
        <span class="eyebrow">Users &amp; Roles</span>
        <h1 class="font-display" style="font-size:1.85rem;margin:4px 0 0;">Manage Registered Users</h1>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        <a href="users.php" class="btn btn-sm <?= $roleFilter === '' ? 'btn-primary' : 'btn-secondary' ?>">All</a>
        <a href="users.php?role=buyer" class="btn btn-sm <?= $roleFilter === 'buyer' ? 'btn-primary' : 'btn-secondary' ?>">Buyers</a>
        <a href="users.php?role=seller" class="btn btn-sm <?= $roleFilter === 'seller' ? 'btn-primary' : 'btn-secondary' ?>">Sellers</a>
        <a href="users.php?role=driver" class="btn btn-sm <?= $roleFilter === 'driver' ? 'btn-primary' : 'btn-secondary' ?>">Drivers</a>
      </div>
    </div>

    <div class="bb-table-wrap">
      <table class="bb-table">
        <thead><tr><th>User</th><th>Role</th><th>Verifications</th><th>City</th><th>Status</th><th>Update</th></tr></thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td>
                <strong><?= e($u['full_name']) ?></strong>
                <div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($u['email']) ?> &bull; <?= e($u['phone']) ?></div>
              </td>
              <td><span class="badge badge-neutral"><?= e(ucfirst($u['role'])) ?></span></td>
              <td>
                <?php if (!empty($u['can_sell']) && $u['seller_verified']): ?><span class="badge badge-green">Seller ✓</span><?php endif; ?>
                <?php if ($u['role'] === 'driver' && $u['driver_verified']): ?><span class="badge badge-sky">Driver ✓</span><?php endif; ?>
              </td>
              <td><?= e($u['city'] ?: '—') ?></td>
              <td><span class="badge <?= status_badge_class($u['account_status']) ?>"><?= e(ucfirst($u['account_status'])) ?></span></td>
              <td>
                <?php if ((int)$u['id'] !== (int)$admin['id']): ?>
                  <form method="post" style="display:flex;gap:6px;align-items:center;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                    <select name="account_status" class="form-select" style="padding:4px 8px;font-size:0.78rem;width:auto;">
                      <?php foreach (['active', 'pending', 'suspended', 'banned'] as $st): ?>
                        <option value="<?= $st ?>" <?= $u['account_status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <select name="role" class="form-select" style="padding:4px 8px;font-size:0.78rem;width:auto;">
                      <?php foreach (['buyer', 'seller', 'driver', 'admin'] as $rl): ?>
                        <option value="<?= $rl ?>" <?= $u['role'] === $rl ? 'selected' : '' ?>><?= ucfirst($rl) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                  </form>
                <?php else: ?>
                  <span style="font-size:0.8rem;color:var(--bb-muted);">Current Admin</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

