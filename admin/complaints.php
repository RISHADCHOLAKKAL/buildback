<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $cid = (int)($_POST['complaint_id'] ?? 0);
    $status = $_POST['status'] ?? 'Under Review';
    $notes = trim($_POST['admin_notes'] ?? '');

    if ($cid > 0 && in_array($status, ['Open', 'Under Review', 'Resolved', 'Dismissed'], true)) {
        $pdo->prepare("UPDATE complaints SET status=?, admin_notes=?, resolved_by=?, resolved_at=IF(? IN ('Resolved','Dismissed'), NOW(), resolved_at) WHERE id=?")
            ->execute([$status, $notes ?: null, (int)$admin['id'], $status, $cid]);
        $repUid = (int)$pdo->query("SELECT reporter_id FROM complaints WHERE id = {$cid}")->fetchColumn();
        if ($repUid) {
            create_notification($repUid, 'complaint_update', 'Complaint Status: ' . $status, 'Your report #' . $cid . ' was updated to ' . $status . '.', BASE_URL . '/pages/complaints.php');
        }
        set_flash('success', 'Complaint status updated.');
    }
    redirect(BASE_URL . '/admin/complaints.php');
}

$complaints = $pdo->query(
    "SELECT c.*, u.full_name AS reporter_name, m.title AS material_title
     FROM complaints c
     INNER JOIN users u ON u.id = c.reporter_id
     LEFT JOIN materials m ON m.id = c.material_id
     ORDER BY FIELD(c.status, 'Open', 'Under Review', 'Resolved', 'Dismissed'), c.created_at DESC"
)->fetchAll();

$pageTitle = 'Reports & Complaints — BuildBack Admin';
$sidebarActive = 'admin_comp';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <span class="eyebrow">Moderation</span>
    <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 18px;">Reported Listings &amp; User Complaints</h1>

    <?php if (empty($complaints)): ?>
      <div class="bb-card bb-card-body"><p style="margin:0;color:var(--bb-muted);">No reports or complaints filed.</p></div>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:14px;">
        <?php foreach ($complaints as $cp): ?>
          <div class="bb-card bb-card-body">
            <div style="display:flex;justify-content:space-between;align-items:start;flex-wrap:wrap;gap:10px;">
              <div>
                <div style="display:flex;gap:8px;align-items:center;">
                  <span class="badge badge-sand"><?= e($cp['complaint_type']) ?></span>
                  <span class="badge <?= status_badge_class($cp['status']) ?>"><?= e($cp['status']) ?></span>
                </div>
                <h3 style="margin:6px 0 4px;"><?= e($cp['subject']) ?></h3>
                <div style="font-size:0.82rem;color:var(--bb-muted);">
                  Reported by <?= e($cp['reporter_name']) ?> &bull; <?= time_ago($cp['created_at']) ?>
                  <?php if ($cp['material_title']): ?>
                    &bull; Listing: <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$cp['material_id'] ?>" style="text-decoration:underline;"><?= e($cp['material_title']) ?></a>
                  <?php endif; ?>
                </div>
                <p style="margin:8px 0 0;font-size:0.9rem;"><?= e($cp['description']) ?></p>
              </div>
              <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="complaint_id" value="<?= (int)$cp['id'] ?>">
                <select name="status" class="form-select" style="width:auto;">
                  <?php foreach (['Open', 'Under Review', 'Resolved', 'Dismissed'] as $st): ?>
                    <option value="<?= $st ?>" <?= $cp['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                  <?php endforeach; ?>
                </select>
                <input type="text" name="admin_notes" class="form-control" style="width:200px;" value="<?= e($cp['admin_notes']) ?>" placeholder="Resolution notes...">
                <button type="submit" class="btn btn-primary btn-sm">Update</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

