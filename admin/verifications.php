<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$admin = require_role(['admin']);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $vid = (int)($_POST['verif_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $notes = trim($_POST['review_notes'] ?? '');

    $vStmt = $pdo->prepare(
        "SELECT uv.*, u.can_sell, u.role AS user_role
         FROM user_verifications uv
         INNER JOIN users u ON u.id = uv.user_id
         WHERE uv.id = ? LIMIT 1"
    );
    $vStmt->execute([$vid]);
    $v = $vStmt->fetch();

    $isValidTarget = $v && (
        ($v['verification_type'] === 'seller' && !empty($v['can_sell'])) ||
        ($v['verification_type'] === 'driver' && $v['user_role'] === 'driver')
    );

    if ($isValidTarget && in_array($decision, ['approved', 'rejected'], true)) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE user_verifications SET status=?, reviewed_by=?, reviewed_at=NOW(), review_notes=? WHERE id=?')
                ->execute([$decision, (int)$admin['id'], $notes ?: null, $vid]);

            if ($decision === 'approved') {
                $col = ($v['verification_type'] === 'driver') ? 'driver_verified' : 'seller_verified';
                $pdo->prepare("UPDATE users SET {$col} = 1 WHERE id = ?")->execute([(int)$v['user_id']]);
            }
            $pdo->commit();

            create_notification(
                (int)$v['user_id'],
                'verification_' . $decision,
                ucfirst($v['verification_type']) . ' Verification ' . ucfirst($decision),
                $decision === 'approved' ? 'Congratulations! Your verification badge is now active.' : ('Your verification request was declined. ' . $notes),
                BASE_URL . '/pages/profile.php'
            );
            set_flash('success', 'Verification ' . $decision . '.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', 'Update failed.');
        }
    }
    redirect(BASE_URL . '/admin/verifications.php');
}

$rows = $pdo->query(
    "SELECT uv.*, u.full_name, u.email, u.role
     FROM user_verifications uv
     INNER JOIN users u ON u.id = uv.user_id
     WHERE (uv.verification_type = 'seller' AND u.can_sell = 1)
        OR (uv.verification_type = 'driver' AND u.role = 'driver')
     ORDER BY FIELD(uv.status, 'pending', 'approved', 'rejected'), uv.created_at DESC"
)->fetchAll();

$pageTitle = 'Seller & Driver Verifications — BuildBack Admin';
$sidebarActive = 'admin_verif';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <span class="eyebrow">Trust &amp; Safety</span>
    <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 18px;">Seller &amp; Driver Verifications</h1>

    <?php if (empty($rows)): ?>
      <div class="bb-card bb-card-body"><p style="margin:0;color:var(--bb-muted);">No verification requests found.</p></div>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:14px;">
        <?php foreach ($rows as $r): ?>
          <div class="bb-card bb-card-body" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;">
            <div>
              <div style="display:flex;gap:8px;align-items:center;">
                <strong><?= e($r['full_name']) ?></strong>
                <span class="badge badge-sky"><?= e(ucfirst($r['verification_type'])) ?></span>
                <span class="badge <?= status_badge_class($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span>
              </div>
              <div style="font-size:0.84rem;color:var(--bb-muted);margin-top:4px;">
                <?= e($r['document_type']) ?>: <strong><?= e($r['document_number']) ?></strong>
                <?= $r['business_name'] ? ' &bull; ' . e($r['business_name']) : '' ?>
              </div>
              <div style="margin-top:6px;">
                <a href="<?= asset_url($r['document_file']) ?>" target="_blank" class="btn btn-secondary btn-sm">View Uploaded Document &nearr;</a>
              </div>
            </div>
            <?php if ($r['status'] === 'pending'): ?>
              <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="verif_id" value="<?= (int)$r['id'] ?>">
                <input type="text" name="review_notes" class="form-control" style="width:180px;" placeholder="Optional notes...">
                <button type="submit" name="decision" value="approved" class="btn btn-primary btn-sm">Approve</button>
                <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm">Reject</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

