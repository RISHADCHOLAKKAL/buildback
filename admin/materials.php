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
        if ($action === 'status') {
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

$materials = $pdo->query(
    "SELECT m.*, c.name AS category_name, u.full_name AS seller_name
     FROM materials m
     INNER JOIN categories c ON c.id = m.category_id
     INNER JOIN users u ON u.id = m.seller_id
     ORDER BY m.created_at DESC"
)->fetchAll();

$pageTitle = 'Manage Materials — BuildBack Admin';
$sidebarActive = 'admin_materials';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <span class="eyebrow">Moderation</span>
    <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 18px;">All Material Listings</h1>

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
                <form method="post" onsubmit="return confirm('Delete this listing?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="material_id" value="<?= (int)$m['id'] ?>">
                  <button type="submit" class="btn btn-ghost btn-sm" style="color:#DC2626;">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

