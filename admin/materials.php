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
$sortMode = $_GET['sort'] ?? 'default';
$inspectId = (int)($_GET['inspect'] ?? 0);

$matWhere = in_array($statusFilter, ['Available', 'Reserved', 'Sold', 'Inactive'], true) ? " WHERE m.status = '{$statusFilter}'" : '';
$orderBy = match ($sortMode) {
    'enquiries' => 'enquiry_count DESC, offer_count DESC, m.views_count DESC',
    'booked' => 'order_count DESC, transport_count DESC, enquiry_count DESC',
    'views' => 'm.views_count DESC, fav_count DESC',
    default => "FIELD(m.status, 'Inactive', 'Available', 'Reserved', 'Sold'), m.created_at DESC",
};

$materials = $pdo->query(
    "SELECT m.*, c.name AS category_name, u.full_name AS seller_name,
            (SELECT COUNT(*) FROM conversations cv WHERE cv.material_id = m.id) AS enquiry_count,
            (SELECT COUNT(*) FROM offers o WHERE o.material_id = m.id) AS offer_count,
            (SELECT COUNT(*) FROM transactions t WHERE t.material_id = m.id AND t.status != 'cancelled') AS order_count,
            (SELECT COUNT(*) FROM transactions t2 WHERE t2.material_id = m.id AND t2.status = 'pending_confirmation') AS pending_order_count,
            (SELECT COALESCE(SUM(t3.agreed_quantity), 0) FROM transactions t3 WHERE t3.material_id = m.id AND t3.status IN ('confirmed','completed')) AS booked_qty,
            (SELECT COUNT(*) FROM transport_bookings tb WHERE tb.material_id = m.id AND tb.status != 'Cancelled') AS transport_count,
            (SELECT COUNT(*) FROM favorites f WHERE f.material_id = m.id) AS fav_count
     FROM materials m
     INNER JOIN categories c ON c.id = m.category_id
     INNER JOIN users u ON u.id = m.seller_id
     {$matWhere}
     ORDER BY {$orderBy}"
)->fetchAll();

// Platform-wide overview KPIs across all material listings
$totalListings = count($materials);
$totalEnquiries = 0;
$totalOffers = 0;
$totalOrdersBooked = 0;
$totalTransportBooked = 0;
$totalViews = 0;
foreach ($materials as $item) {
    $totalEnquiries += (int)$item['enquiry_count'];
    $totalOffers += (int)$item['offer_count'];
    $totalOrdersBooked += (int)$item['order_count'];
    $totalTransportBooked += (int)$item['transport_count'];
    $totalViews += (int)$item['views_count'];
}

// Detailed enquiry & booking inspection for a selected material (?inspect=ID)
$inspectMat = null;
$inspectChats = [];
$inspectOffers = [];
$inspectOrders = [];
$inspectTransports = [];
if ($inspectId > 0) {
    $imStmt = $pdo->prepare('SELECT m.*, u.full_name AS seller_name, c.name AS category_name FROM materials m INNER JOIN users u ON u.id = m.seller_id INNER JOIN categories c ON c.id = m.category_id WHERE m.id = ? LIMIT 1');
    $imStmt->execute([$inspectId]);
    $inspectMat = $imStmt->fetch();
    if ($inspectMat) {
        $icStmt = $pdo->prepare(
            "SELECT cv.id, cv.last_message_at, b.full_name AS buyer_name, b.email AS buyer_email,
                    (SELECT COUNT(*) FROM messages msg WHERE msg.conversation_id = cv.id) AS msg_count
             FROM conversations cv
             INNER JOIN users b ON b.id = cv.buyer_id
             WHERE cv.material_id = ?
             ORDER BY cv.last_message_at DESC"
        );
        $icStmt->execute([$inspectId]);
        $inspectChats = $icStmt->fetchAll();

        $ioStmt = $pdo->prepare(
            "SELECT o.*, b.full_name AS buyer_name
             FROM offers o
             INNER JOIN users b ON b.id = o.buyer_id
             WHERE o.material_id = ?
             ORDER BY o.created_at DESC"
        );
        $ioStmt->execute([$inspectId]);
        $inspectOffers = $ioStmt->fetchAll();

        $itStmt = $pdo->prepare(
            "SELECT t.*, b.full_name AS buyer_name
             FROM transactions t
             INNER JOIN users b ON b.id = t.buyer_id
             WHERE t.material_id = ?
             ORDER BY t.created_at DESC"
        );
        $itStmt->execute([$inspectId]);
        $inspectOrders = $itStmt->fetchAll();

        $ibStmt = $pdo->prepare(
            "SELECT tb.*, req.full_name AS requester_name, du.full_name AS driver_name
             FROM transport_bookings tb
             INNER JOIN users req ON req.id = tb.requester_id
             LEFT JOIN drivers d ON d.id = tb.driver_id
             LEFT JOIN users du ON du.id = d.user_id
             WHERE tb.material_id = ?
             ORDER BY tb.created_at DESC"
        );
        $ibStmt->execute([$inspectId]);
        $inspectTransports = $ibStmt->fetchAll();
    }
}

$requireApprovalOn = (get_setting('require_listing_approval', '0') === '1');
$pageTitle = 'Manage Materials — BuildBack Admin';
$sidebarActive = 'admin_materials';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="display:flex;flex-direction:column;gap:18px;min-width:0;">
    <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:12px;">
      <div>
        <span class="eyebrow">Moderation <?= $requireApprovalOn ? '&bull; Approval Queue Active' : '' ?></span>
        <h1 class="font-display" style="font-size:1.85rem;margin:6px 0 0;">All Material Listings</h1>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
        <a href="materials.php" class="btn btn-sm <?= $statusFilter === 'all' ? 'btn-primary' : 'btn-secondary' ?>">All</a>
        <a href="materials.php?status=Inactive" class="btn btn-sm <?= $statusFilter === 'Inactive' ? 'btn-primary' : 'btn-secondary' ?>">Pending</a>
        <a href="materials.php?status=Available" class="btn btn-sm <?= $statusFilter === 'Available' ? 'btn-primary' : 'btn-secondary' ?>">Available</a>
        <a href="materials.php?status=Reserved" class="btn btn-sm <?= $statusFilter === 'Reserved' ? 'btn-primary' : 'btn-secondary' ?>">Reserved</a>
        <a href="materials.php?status=Sold" class="btn btn-sm <?= $statusFilter === 'Sold' ? 'btn-primary' : 'btn-secondary' ?>">Sold</a>
        <select class="form-select" style="width:auto;padding:6px 10px;font-size:0.82rem;" onchange="location.href='materials.php?status=<?= e($statusFilter) ?>&sort='+this.value;">
          <option value="default" <?= $sortMode === 'default' ? 'selected' : '' ?>>Sort: Default</option>
          <option value="enquiries" <?= $sortMode === 'enquiries' ? 'selected' : '' ?>>Sort: Most Enquiries</option>
          <option value="booked" <?= $sortMode === 'booked' ? 'selected' : '' ?>>Sort: Most Booked</option>
          <option value="views" <?= $sortMode === 'views' ? 'selected' : '' ?>>Sort: Most Viewed</option>
        </select>
        <a href="<?= BASE_URL ?>/admin/settings.php" class="btn btn-ghost btn-sm">Approval Setting</a>
      </div>
    </div>

    <!-- Overview KPI Cards -->
    <div class="bb-grid bb-grid-4">
      <div class="kpi-card">
        <div class="kpi-label">Listings Shown</div>
        <div class="kpi-value"><?= $totalListings ?></div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Buyer Enquiries &amp; Offers</div>
        <div class="kpi-value" style="color:var(--bb-sky-text);"><?= $totalEnquiries ?> <span style="font-size:0.85rem;font-weight:600;color:var(--bb-muted);">/ <?= $totalOffers ?> offers</span></div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Material Orders Booked</div>
        <div class="kpi-value" style="color:var(--bb-green-text);"><?= $totalOrdersBooked ?></div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Transport &amp; Views</div>
        <div class="kpi-value" style="color:var(--bb-terracotta);"><?= $totalTransportBooked ?> <span style="font-size:0.85rem;font-weight:600;color:var(--bb-muted);">trips &bull; <?= $totalViews ?> views</span></div>
      </div>
    </div>

    <!-- Detailed Material Enquiry & Booking Drawer -->
    <?php if ($inspectMat): ?>
      <section class="bb-surface-frame bb-card-body" style="padding:22px;">
        <div style="display:flex;justify-content:space-between;align-items:start;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
          <div>
            <span class="eyebrow">Product Activity Breakdown</span>
            <h2 style="margin:4px 0 2px;font-size:1.25rem;"><?= e($inspectMat['title']) ?></h2>
            <div style="font-size:0.82rem;color:var(--bb-muted);">
              Seller: <strong><?= e($inspectMat['seller_name']) ?></strong> &bull;
              <?= e($inspectMat['category_name']) ?> &bull;
              Stock: <?= e($inspectMat['available_stock']) ?> / <?= e($inspectMat['quantity']) ?> <?= e($inspectMat['unit']) ?> &bull;
              Views: <strong><?= (int)$inspectMat['views_count'] ?></strong>
            </div>
          </div>
          <a href="materials.php?status=<?= e($statusFilter) ?>&amp;sort=<?= e($sortMode) ?>" class="btn btn-secondary btn-sm">Close &times;</a>
        </div>

        <div class="bb-grid bb-grid-3" style="gap:14px;">
          <div style="padding:14px;border:1px solid var(--bb-border);border-radius:12px;background:var(--bb-bg);">
            <div class="eyebrow" style="margin-bottom:8px;">Buyer Enquiries (<?= count($inspectChats) ?>)</div>
            <?php if (empty($inspectChats)): ?>
              <div style="font-size:0.82rem;color:var(--bb-muted);">No buyer chat enquiries yet.</div>
            <?php else: ?>
              <div style="display:flex;flex-direction:column;gap:8px;">
                <?php foreach ($inspectChats as $ic): ?>
                  <div style="font-size:0.82rem;padding-bottom:6px;border-bottom:1px solid var(--bb-border);">
                    <strong><?= e($ic['buyer_name']) ?></strong>
                    <div style="color:var(--bb-muted);"><?= (int)$ic['msg_count'] ?> msg(s) &bull; <?= time_ago($ic['last_message_at']) ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <div style="padding:14px;border:1px solid var(--bb-border);border-radius:12px;background:var(--bb-bg);">
            <div class="eyebrow" style="margin-bottom:8px;">Orders Booked (<?= count($inspectOrders) ?>)</div>
            <?php if (empty($inspectOrders)): ?>
              <div style="font-size:0.82rem;color:var(--bb-muted);">No orders booked yet.</div>
            <?php else: ?>
              <div style="display:flex;flex-direction:column;gap:8px;">
                <?php foreach ($inspectOrders as $io): ?>
                  <div style="font-size:0.82rem;padding-bottom:6px;border-bottom:1px solid var(--bb-border);">
                    <div style="display:flex;justify-content:space-between;gap:6px;">
                      <strong><?= e($io['transaction_code']) ?></strong>
                      <span class="badge <?= status_badge_class($io['status']) ?>"><?= e(ucwords(str_replace('_', ' ', $io['status']))) ?></span>
                    </div>
                    <div style="color:var(--bb-muted);">
                      <?= e($io['buyer_name']) ?> &bull; <?= e($io['agreed_quantity']) ?> <?= e($inspectMat['unit']) ?> &bull; <strong><?= format_currency($io['total_amount']) ?></strong>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <div style="padding:14px;border:1px solid var(--bb-border);border-radius:12px;background:var(--bb-bg);">
            <div class="eyebrow" style="margin-bottom:8px;">Offers (<?= count($inspectOffers) ?>) &amp; Transport (<?= count($inspectTransports) ?>)</div>
            <?php if (empty($inspectOffers) && empty($inspectTransports)): ?>
              <div style="font-size:0.82rem;color:var(--bb-muted);">No offers or transport bookings yet.</div>
            <?php else: ?>
              <div style="display:flex;flex-direction:column;gap:8px;">
                <?php foreach (array_slice($inspectOffers, 0, 4) as $iof): ?>
                  <div style="font-size:0.82rem;padding-bottom:6px;border-bottom:1px solid var(--bb-border);">
                    <strong>Offer: <?= format_currency($iof['total_price']) ?></strong>
                    <span class="badge <?= status_badge_class($iof['status']) ?>"><?= e(ucfirst($iof['status'])) ?></span>
                    <div style="color:var(--bb-muted);"><?= e($iof['buyer_name']) ?> &bull; <?= e($iof['quantity']) ?> <?= e($inspectMat['unit']) ?></div>
                  </div>
                <?php endforeach; ?>
                <?php foreach ($inspectTransports as $itb): ?>
                  <div style="font-size:0.82rem;padding-bottom:6px;border-bottom:1px solid var(--bb-border);">
                    <strong><?= e($itb['booking_code']) ?></strong>
                    <span class="badge <?= status_badge_class($itb['status']) ?>"><?= e($itb['status']) ?></span>
                    <div style="color:var(--bb-muted);">Driver: <?= e($itb['driver_name'] ?: 'Open') ?> &bull; <?= format_currency($itb['agreed_fare'] ?? $itb['proposed_fare']) ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <div class="bb-table-wrap">
      <table class="bb-table">
        <thead><tr><th>Material</th><th>Seller</th><th>Price &amp; Stock</th><th>Enquiries &amp; Bookings</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($materials as $m): ?>
            <tr>
              <td>
                <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$m['id'] ?>" style="font-weight:700;text-decoration:underline;"><?= e($m['title']) ?></a>
                <div style="font-size:0.78rem;color:var(--bb-muted);"><?= e($m['category_name']) ?> &bull; <?= e($m['city']) ?> &bull; <?= e($m['material_condition']) ?></div>
              </td>
              <td><?= e($m['seller_name']) ?></td>
              <td>
                <strong><?= format_currency($m['expected_price']) ?></strong>
                <div style="font-size:0.76rem;color:var(--bb-muted);"><?= e($m['available_stock']) ?> / <?= e($m['quantity']) ?> <?= e($m['unit']) ?></div>
              </td>
              <td>
                <div style="display:flex;gap:5px;flex-wrap:wrap;margin-bottom:4px;">
                  <span class="badge <?= (int)$m['enquiry_count'] > 0 ? 'badge-sky' : 'badge-neutral' ?>"><?= (int)$m['enquiry_count'] ?> Enquir<?= (int)$m['enquiry_count'] === 1 ? 'y' : 'ies' ?></span>
                  <span class="badge <?= (int)$m['offer_count'] > 0 ? 'badge-sand' : 'badge-neutral' ?>"><?= (int)$m['offer_count'] ?> Offer<?= (int)$m['offer_count'] === 1 ? '' : 's' ?></span>
                  <span class="badge <?= (int)$m['order_count'] > 0 ? 'badge-green' : 'badge-neutral' ?>"><?= (int)$m['order_count'] ?> Booked</span>
                  <?php if ((int)$m['transport_count'] > 0): ?>
                    <span class="badge badge-sky"><?= (int)$m['transport_count'] ?> Transport</span>
                  <?php endif; ?>
                </div>
                <div style="font-size:0.74rem;color:var(--bb-muted);">
                  <?= (int)$m['views_count'] ?> views &bull; <?= (int)$m['fav_count'] ?> saved
                  <?php if ((float)$m['booked_qty'] > 0): ?>
                    &bull; <strong><?= e($m['booked_qty']) ?> <?= e($m['unit']) ?> sold/reserved</strong>
                  <?php endif; ?>
                </div>
              </td>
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
                <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                  <a href="materials.php?status=<?= e($statusFilter) ?>&amp;sort=<?= e($sortMode) ?>&amp;inspect=<?= (int)$m['id'] ?>" class="btn btn-secondary btn-sm">Details</a>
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
