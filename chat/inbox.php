<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$convsStmt = $pdo->prepare(
    "SELECT c.*, m.title AS material_title, m.expected_price, m.unit, m.available_stock,
            (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS material_image,
            b.full_name AS buyer_name, s.full_name AS seller_name,
            (SELECT COUNT(*) FROM messages msg WHERE msg.conversation_id = c.id AND msg.sender_id != ? AND msg.is_read = 0) AS unread_count,
            (SELECT msg2.body FROM messages msg2 WHERE msg2.conversation_id = c.id ORDER BY msg2.id DESC LIMIT 1) AS last_body
     FROM conversations c
     INNER JOIN materials m ON m.id = c.material_id
     INNER JOIN users b ON b.id = c.buyer_id
     INNER JOIN users s ON s.id = c.seller_id
     WHERE c.buyer_id = ? OR c.seller_id = ?
     ORDER BY c.last_message_at DESC"
);
$convsStmt->execute([$uid, $uid, $uid]);
$conversations = $convsStmt->fetchAll();

$activeConvId = (int)($_GET['conv_id'] ?? ($conversations[0]['id'] ?? 0));
$activeConv = null;
foreach ($conversations as $cv) {
    if ((int)$cv['id'] === $activeConvId) {
        $activeConv = $cv;
        break;
    }
}

$pageTitle = 'Chat & Price Bargaining — BuildBack';
$sidebarActive = 'chat';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:10px;">
      <div>
        <span class="eyebrow">Direct Negotiation</span>
        <h1 class="font-display" style="font-size:1.85rem;margin:4px 0 0;">Messages &amp; Price Bargaining</h1>
      </div>
      <a href="<?= BASE_URL ?>/buyer/transactions.php" class="btn btn-secondary btn-sm">View Confirmed Deals</a>
    </div>

    <?php if (empty($conversations)): ?>
      <div class="bb-card bb-card-body" style="text-align:center;padding:50px 20px;">
        <h3 style="margin-top:0;">No conversations yet</h3>
        <p style="color:var(--bb-muted);">Open any material listing and click <strong>Chat with Seller / Make Offer</strong> to start bargaining.</p>
        <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary">Browse Marketplace</a>
      </div>
    <?php else: ?>
      <div class="chat-shell">
        <!-- Conversations List -->
        <div class="chat-list">
          <?php foreach ($conversations as $cv): ?>
            <?php
              $isBuyer = ((int)$cv['buyer_id'] === $uid);
              $peerName = $isBuyer ? $cv['seller_name'] : $cv['buyer_name'];
              $isAct = ((int)$cv['id'] === $activeConvId);
            ?>
            <a href="<?= BASE_URL ?>/chat/inbox.php?conv_id=<?= (int)$cv['id'] ?>" class="chat-item <?= $isAct ? 'active' : '' ?>">
              <img src="<?= asset_url($cv['material_image']) ?>" style="width:46px;height:46px;border-radius:10px;object-fit:cover;flex-shrink:0;">
              <div style="min-width:0;flex:1;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
                  <strong style="font-size:0.88rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($peerName) ?></strong>
                  <?php if ((int)$cv['unread_count'] > 0): ?>
                    <span class="badge badge-terracotta"><?= (int)$cv['unread_count'] ?></span>
                  <?php endif; ?>
                </div>
                <div style="font-size:0.78rem;color:var(--bb-green-text);font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($cv['material_title']) ?></div>
                <div style="font-size:0.76rem;color:var(--bb-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($cv['last_body'] ?: 'Start messaging...') ?></div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>

        <!-- Active Chat Area -->
        <?php if ($activeConv): ?>
          <?php $peerName = ((int)$activeConv['buyer_id'] === $uid) ? $activeConv['seller_name'] : $activeConv['buyer_name']; ?>
          <div class="chat-main">
            <div style="padding:14px 18px;border-bottom:1px solid var(--bb-border);display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
              <div>
                <div style="font-weight:700;font-size:1rem;"><?= e($peerName) ?></div>
                <div style="font-size:0.8rem;color:var(--bb-muted);">
                  <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$activeConv['material_id'] ?>" style="text-decoration:underline;"><?= e($activeConv['material_title']) ?></a>
                  &bull; Listed at <strong><?= format_currency($activeConv['expected_price']) ?></strong> (<?= e($activeConv['available_stock']) ?> <?= e($activeConv['unit']) ?>)
                </div>
              </div>
              <button type="button" class="btn btn-terracotta btn-sm" onclick="document.getElementById('offerDrawer').classList.toggle('open-drawer')">
                Make Price Offer
              </button>
            </div>

            <!-- Inline Offer Drawer -->
            <div id="offerDrawer" style="display:none;padding:14px 18px;background:var(--bb-sand-light);border-bottom:1px solid var(--bb-border-warm);">
              <form id="offerForm" onsubmit="submitOffer(event)" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;">
                <div>
                  <label class="form-label" style="font-size:0.78rem;">Quantity (<?= e($activeConv['unit']) ?>)</label>
                  <input type="number" step="0.01" name="quantity" class="form-control" style="width:110px;" value="<?= e($activeConv['available_stock']) ?>" required>
                </div>
                <div>
                  <label class="form-label" style="font-size:0.78rem;">Unit Price (₹)</label>
                  <input type="number" step="0.01" name="unit_price" class="form-control" style="width:120px;" required placeholder="Offer/unit">
                </div>
                <div>
                  <label class="form-label" style="font-size:0.78rem;">Expires (Hours)</label>
                  <input type="number" name="expires_hours" class="form-control" style="width:90px;" value="48" min="1">
                </div>
                <div style="flex:1;min-width:160px;">
                  <label class="form-label" style="font-size:0.78rem;">Notes</label>
                  <input type="text" name="notes" class="form-control" placeholder="Pickup terms or notes...">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Send Offer</button>
              </form>
            </div>

            <div class="chat-messages" id="chatMessages">
              <div style="text-align:center;color:var(--bb-muted);font-size:0.86rem;">Loading conversation...</div>
            </div>

            <form id="chatSendForm" onsubmit="sendChatMessage(event)" enctype="multipart/form-data" style="padding:12px 16px;border-top:1px solid var(--bb-border);display:flex;gap:8px;align-items:center;background:#fff;">
              <label class="btn btn-secondary btn-sm" style="cursor:pointer;margin:0;" title="Share Image">
                Photo
                <input type="file" name="image" id="chatImageInput" accept="image/*" style="display:none;" onchange="document.getElementById('chatImgLabel').textContent = this.files[0]?.name || ''">
              </label>
              <span id="chatImgLabel" style="font-size:0.75rem;color:var(--bb-muted);max-width:90px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
              <input type="text" name="body" id="chatBodyInput" class="form-control" placeholder="Type a message or negotiate..." style="flex:1;border-radius:999px;">
              <button type="submit" class="btn btn-primary btn-sm">Send &rarr;</button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </main>
</div>

<style>
#offerDrawer.open-drawer { display: block !important; }
</style>

<?php if ($activeConv): ?>
<script>
const ACTIVE_CONV_ID = <?= (int)$activeConv['id'] ?>;
const CURRENT_USER_ID = <?= $uid ?>;
</script>
<script src="<?= BASE_URL ?>/assets/js/chat.js"></script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

