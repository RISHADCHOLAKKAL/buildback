<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $matId = (int)($_POST['material_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($matId > 0) {
        if ($action === 'approve') {
            $pdo->prepare("UPDATE materials SET status = 'Available' WHERE id = ?")->execute([$matId]);
            $sUid = (int)$pdo->query("SELECT seller_id FROM materials WHERE id = {$matId}")->fetchColumn();
            if ($sUid) create_notification($sUid, 'listing_approved', 'Listing Approved!', 'Your material listing #' . $matId . ' is now live on BuildBack.', BASE_URL . '/marketplace/detail.php?id=' . $matId);
            set_flash('success', 'Listing approved and published.');
        } elseif ($action === 'status') {
            $st = $_POST['status'] ?? 'Available';
            if (in_array($st, ['Available', 'Reserved', 'Sold', 'Inactive'], true)) {
                $pdo->prepare('UPDATE materials SET status = ? WHERE id = ?')->execute([$st, $matId]);
                set_flash('success', 'Listing status updated.');
            }
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM materials WHERE id = ?')->execute([$matId]);
            set_flash('info', 'Listing deleted.');
        }
    }
    redirect(BASE_URL . '/admin/materials.php');
}

$statusFilter = $_GET['status'] ?? 'all';
$matWhere = in_array($statusFilter, ['Available', 'Reserved', 'Sold', 'Inactive'], true) ? " WHERE m.status = '{$statusFilter}'" : '';
$materials = $pdo->query(
    "SELECT m.*, c.name AS category_name, u.full_name AS seller_name
     FROM materials m
     INNER JOIN categories c ON c.id = m.category_id
     INNER JOIN users u ON u.id = m.seller_id
     {$matWhere}
     ORDER BY FIELD(m.status, 'Inactive', 'Available', 'Reserved', 'Sold'), m.created_at DESC"
)->fetchAll();
$requireApprovalOn = (get_setting('require_listing_approval', '0') === '1');

$pageTitle = 'Manage Materials — BuildBack Admin';
$sidebarActive = 'admin_materials';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
      <div>
        <span class="eyebrow">Moderation <?= $requireApprovalOn ? '&bull; Approval Queue Active' : '' ?></span>
        <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 0;">All Material Listings</h1>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;">
        <a href="materials.php" class="btn btn-sm <?= $statusFilter === 'all' ? 'btn-primary' : 'btn-secondary' ?>">All</a>
        <a href="materials.php?status=Inactive" class="btn btn-sm <?= $statusFilter === 'Inactive' ? 'btn-primary' : 'btn-secondary' ?>">Pending / Inactive</a>
        <a href="materials.php?status=Available" class="btn btn-sm <?= $statusFilter === 'Available' ? 'btn-primary' : 'btn-secondary' ?>">Available</a>
        <a href="<?= BASE_URL ?>/admin/settings.php" class="btn btn-ghost btn-sm">Approval Setting</a>
      </div>
    </div>

    <div class="bb-table-wrap">
      <table class="bb-table">
        <thead><tr><th>Material</th><th>Seller</th><th>Category</th><th>Price</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($materials as $m): ?>
            <tr>
              <td>
                <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$m['id'] ?>" style="font-weight:700;text-decoration:underline;"><?= e($m['title']) ?></a>
                <div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($m['city']) ?> &bull; <?= e($m['material_condition']) ?></div>
              </td>
              <td><?= e($m['seller_name']) ?></td>
              <td><?= e($m['category_name']) ?></td>
              <td><strong><?= format_currency($m['expected_price']) ?></strong></td>
              <td>
                <form method="post" style="display:inline-flex;gap:6px;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="material_id" value="<?= (int)$m['id'] ?>">
                  <select name="status" class="form-select" style="padding:4px 8px;font-size:0.78rem;width:auto;" onchange="this.form.submit()">
                    <?php foreach (['Available', 'Reserved', 'Sold', 'Inactive'] as $st): ?>
                      <option value="<?= $st ?>" <?= $m['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td>
                <div style="display:flex;gap:6px;align-items:center;">
                  <?php if ($m['status'] === 'Inactive'): ?>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="approve">
                      <input type="hidden" name="material_id" value="<?= (int)$m['id'] ?>">
                      <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                    </form>
                  <?php endif; ?>
                  <form method="post" onsubmit="return confirm('Delete this listing?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="material_id" value="<?= (int)$m['id'] ?>">
                    <button type="submit" class="btn btn-ghost btn-sm" style="color:#DC2626;">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

