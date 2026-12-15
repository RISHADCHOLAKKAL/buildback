<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_role(['seller', 'admin']);
$uid = (int)$user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $matId = (int)($_POST['material_id'] ?? 0);

    $ownStmt = $pdo->prepare('SELECT * FROM materials WHERE id = ? AND seller_id = ? LIMIT 1');
    $ownStmt->execute([$matId, $uid]);
    $mat = $ownStmt->fetch();

    if ($mat) {
        if ($action === 'update_status') {
            $newStatus = $_POST['status'] ?? 'Available';
            if (in_array($newStatus, ['Available', 'Reserved', 'Sold', 'Inactive'], true)) {
                $pdo->prepare('UPDATE materials SET status = ? WHERE id = ?')->execute([$newStatus, $matId]);
                set_flash('success', 'Listing status updated to ' . $newStatus . '.');
            }
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM materials WHERE id = ?')->execute([$matId]);
            set_flash('info', 'Listing deleted.');
        }
    }
    redirect(BASE_URL . '/seller/listings.php');
}

$stmt = $pdo->prepare(
    "SELECT m.*, c.name AS category_name,
            (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS primary_image
     FROM materials m
     INNER JOIN categories c ON c.id = m.category_id
     WHERE m.seller_id = ?
     ORDER BY m.created_at DESC"
);
$stmt->execute([$uid]);
$listings = $stmt->fetchAll();

$pageTitle = 'My Material Listings — BuildBack';
$sidebarActive = 'my_listings';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
      <div>
        <span class="eyebrow">Inventory</span>
        <h1 class="font-display" style="font-size:1.9rem;margin:6px 0 0;">My Material Listings</h1>
      </div>
      <a href="<?= BASE_URL ?>/seller/add_material.php" class="btn btn-primary">+ Add New Material</a>
    </div>

    <?php if (empty($listings)): ?>
      <div class="bb-card bb-card-body" style="text-align:center;padding:48px 20px;">
        <h3 style="margin-top:0;">No listings yet</h3>
        <p style="color:var(--bb-muted);">Turn leftover site materials into cash by adding your first listing.</p>
        <a href="<?= BASE_URL ?>/seller/add_material.php" class="btn btn-primary">+ Add Material</a>
      </div>
    <?php else: ?>
      <div class="bb-table-wrap">
        <table class="bb-table">
          <thead>
            <tr>
              <th>Material</th>
              <th>Category</th>
              <th>Stock</th>
              <th>Price</th>
              <th>Condition</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($listings as $row): ?>
              <tr>
                <td>
                  <div style="display:flex;align-items:center;gap:10px;">
                    <img src="<?= asset_url($row['primary_image']) ?>" style="width:48px;height:48px;border-radius:10px;object-fit:cover;">
                    <div>
                      <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$row['id'] ?>" style="font-weight:700;"><?= e($row['title']) ?></a>
                      <div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($row['city']) ?> &bull; <?= (int)$row['views_count'] ?> views</div>
                    </div>
                  </div>
                </td>
                <td><?= e($row['category_name']) ?></td>
                <td><?= e(number_format((float)$row['available_stock'], 0)) ?> / <?= e(number_format((float)$row['quantity'], 0)) ?> <?= e($row['unit']) ?></td>
                <td><strong><?= format_currency($row['expected_price']) ?></strong></td>
                <td><span class="badge <?= condition_badge_class($row['material_condition']) ?>"><?= e($row['material_condition']) ?></span></td>
                <td>
                  <form method="post" style="display:inline-flex;gap:6px;align-items:center;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="material_id" value="<?= (int)$row['id'] ?>">
                    <select name="status" class="form-select" style="padding:4px 8px;font-size:0.8rem;width:auto;" onchange="this.form.submit()">
                      <?php foreach (['Available', 'Reserved', 'Sold', 'Inactive'] as $st): ?>
                        <option value="<?= $st ?>" <?= $row['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                      <?php endforeach; ?>
                    </select>
                  </form>
                </td>
                <td>
                  <div style="display:flex;gap:6px;">
                    <a href="<?= BASE_URL ?>/seller/edit_material.php?id=<?= (int)$row['id'] ?>" class="btn btn-secondary btn-sm">Edit</a>
                    <form method="post" onsubmit="return confirm('Delete this listing permanently?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="material_id" value="<?= (int)$row['id'] ?>">
                      <button type="submit" class="btn btn-ghost btn-sm" style="color:#DC2626;">Delete</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

