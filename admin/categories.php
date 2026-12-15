<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $unit = trim($_POST['default_unit'] ?? 'Units');
        $desc = trim($_POST['description'] ?? '');
        if ($name !== '') {
            $pdo->prepare('INSERT INTO categories (name, slug, description, default_unit, sort_order) VALUES (?, ?, ?, ?, 99)')
                ->execute([$name, slugify($name), $desc ?: null, $unit]);
            set_flash('success', 'Category added.');
        }
    } elseif ($action === 'toggle') {
        $cid = (int)($_POST['cat_id'] ?? 0);
        $pdo->prepare('UPDATE categories SET is_active = NOT is_active WHERE id = ?')->execute([$cid]);
        set_flash('info', 'Category visibility toggled.');
    }
    redirect(BASE_URL . '/admin/categories.php');
}

$categories = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM materials m WHERE m.category_id = c.id) AS mat_count FROM categories c ORDER BY c.sort_order ASC, c.name ASC')->fetchAll();

$pageTitle = 'Manage Categories — BuildBack Admin';
$sidebarActive = 'admin_cats';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:20px;">
    <div class="bb-card bb-card-body">
      <span class="eyebrow">Taxonomy</span>
      <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 14px;">Manage Material Categories</h1>
      <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div><label class="form-label">Category Name</label><input type="text" name="name" class="form-control" required placeholder="e.g., Glass Panels"></div>
        <div><label class="form-label">Default Unit</label><input type="text" name="default_unit" class="form-control" value="Units"></div>
        <div style="flex:1;min-width:180px;"><label class="form-label">Description</label><input type="text" name="description" class="form-control" placeholder="Short description"></div>
        <button type="submit" class="btn btn-primary">+ Add Category</button>
      </form>
    </div>

    <div class="bb-table-wrap">
      <table class="bb-table">
        <thead><tr><th>Name</th><th>Default Unit</th><th>Listings</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
          <?php foreach ($categories as $c): ?>
            <tr>
              <td><strong><?= e($c['name']) ?></strong><div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($c['description']) ?></div></td>
              <td><?= e($c['default_unit']) ?></td>
              <td><?= (int)$c['mat_count'] ?></td>
              <td><span class="badge <?= $c['is_active'] ? 'badge-green' : 'badge-neutral' ?>"><?= $c['is_active'] ? 'Active' : 'Hidden' ?></span></td>
              <td>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="cat_id" value="<?= (int)$c['id'] ?>">
                  <button type="submit" class="btn btn-secondary btn-sm"><?= $c['is_active'] ? 'Hide' : 'Activate' ?></button>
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

