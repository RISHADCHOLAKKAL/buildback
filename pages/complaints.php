<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $type = $_POST['complaint_type'] ?? 'platform_issue';
    if (!in_array($type, ['listing_report', 'user_complaint', 'transport_issue', 'platform_issue'], true)) {
        $type = 'platform_issue';
    }
    $reason = trim($_POST['reason'] ?? 'General Issue');
    $subject = trim($_POST['subject'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $evFile = null;

    if (!empty($_FILES['evidence']['name'])) {
        $up = handle_file_upload($_FILES['evidence'], 'complaints', true);
        if (isset($up['path'])) $evFile = $up['path'];
    }

    if ($subject !== '' && $desc !== '') {
        $pdo->prepare(
            'INSERT INTO complaints (reporter_id, complaint_type, reason, subject, description, evidence_file) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$uid, $type, $reason, $subject, $desc, $evFile]);
        set_flash('success', 'Complaint submitted. You can track its status below.');
    } else {
        set_flash('error', 'Subject and description are required.');
    }
    redirect(BASE_URL . '/pages/complaints.php');
}

$myComp = $pdo->prepare('SELECT * FROM complaints WHERE reporter_id = ? ORDER BY created_at DESC');
$myComp->execute([$uid]);
$complaints = $myComp->fetchAll();

$pageTitle = 'Complaints & Support — BuildBack';
$sidebarActive = 'complaints';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:22px;">
    <div class="bb-card bb-card-body" style="padding:26px;">
      <span class="eyebrow">Support Center</span>
      <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 14px;">Submit &amp; Track Complaints</h1>
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="bb-grid bb-grid-2">
          <div class="form-group">
            <label class="form-label">Complaint Category</label>
            <select name="complaint_type" class="form-select">
              <option value="user_complaint">Buyer / Seller Issue</option>
              <option value="transport_issue">Transport / Driver Issue</option>
              <option value="listing_report">Listing Dispute</option>
              <option value="platform_issue">Platform / Technical Issue</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Reason Summary</label>
            <input type="text" name="reason" class="form-control" required placeholder="e.g., Delayed pickup, Damaged batch">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Subject</label>
          <input type="text" name="subject" class="form-control" required placeholder="Short title for your complaint">
        </div>
        <div class="form-group">
          <label class="form-label">Detailed Description</label>
          <textarea name="description" class="form-control" required placeholder="Provide dates, listing/booking codes, and details..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Supporting Photo or Document (Optional)</label>
          <input type="file" name="evidence" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf">
        </div>
        <button type="submit" class="btn btn-primary">Submit Complaint</button>
      </form>
    </div>

    <div class="bb-card bb-card-body">
      <h2 style="margin-top:0;font-size:1.2rem;">Your Submitted Complaints</h2>
      <?php if (empty($complaints)): ?>
        <p style="color:var(--bb-muted);margin:0;">No complaints submitted.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:10px;">
          <?php foreach ($complaints as $cp): ?>
            <div style="padding:12px 14px;border:1px solid var(--bb-border);border-radius:12px;">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                <strong><?= e($cp['subject']) ?></strong>
                <span class="badge <?= status_badge_class($cp['status']) ?>"><?= e($cp['status']) ?></span>
              </div>
              <div style="font-size:0.82rem;color:var(--bb-muted);margin-top:4px;"><?= e($cp['description']) ?></div>
              <?php if ($cp['admin_notes']): ?>
                <div style="margin-top:6px;font-size:0.82rem;color:var(--bb-green-text);"><strong>Admin Note:</strong> <?= e($cp['admin_notes']) ?></div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

