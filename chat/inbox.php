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
            (SELECT COALESCE(NULLIF(msg2.body, ''), IF(msg2.attachment_path IS NOT NULL, 'Photo attachment', NULL))
             FROM messages msg2 WHERE msg2.conversation_id = c.id ORDER BY msg2.id DESC LIMIT 1) AS last_body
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
  <main style="min-width:0;">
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
          <div class="chat-list-header">
            <span>Conversations</span>
            <span class="badge badge-neutral"><?= count($conversations) ?></span>
          </div>
          <?php foreach ($conversations as $cv): ?>
            <?php
              $isBuyer = ((int)$cv['buyer_id'] === $uid);
              $peerName = $isBuyer ? $cv['seller_name'] : $cv['buyer_name'];
              $isAct = ((int)$cv['id'] === $activeConvId);
            ?>
            <a href="<?= BASE_URL ?>/chat/inbox.php?conv_id=<?= (int)$cv['id'] ?>" class="chat-item <?= $isAct ? 'active' : '' ?>">
              <img src="<?= asset_url($cv['material_image']) ?>" alt="" style="width:46px;height:46px;border-radius:10px;object-fit:cover;flex-shrink:0;border:1px solid var(--bb-border);">
              <div style="min-width:0;flex:1;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
                  <strong style="font-size:0.88rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--bb-ink);"><?= e($peerName) ?></strong>
                  <?php if ((int)$cv['unread_count'] > 0): ?>
                    <span class="badge badge-terracotta"><?= (int)$cv['unread_count'] ?></span>
                  <?php else: ?>
                    <span style="font-size:0.7rem;color:var(--bb-muted);flex-shrink:0;"><?= e(time_ago($cv['last_message_at'])) ?></span>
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
          <?php
            $peerName = ((int)$activeConv['buyer_id'] === $uid) ? $activeConv['seller_name'] : $activeConv['buyer_name'];
            $peerInitial = strtoupper(substr($peerName, 0, 1));
          ?>
          <div class="chat-main">
            <div class="chat-main-header">
              <div style="display:flex;align-items:center;gap:12px;min-width:0;">
                <div class="bb-avatar" style="width:40px;height:40px;font-size:1rem;flex-shrink:0;"><?= e($peerInitial) ?></div>
                <div style="min-width:0;">
                  <div style="font-weight:700;font-size:1rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($peerName) ?></div>
                  <div style="font-size:0.8rem;color:var(--bb-muted);display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                    <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$activeConv['material_id'] ?>" style="text-decoration:underline;font-weight:600;color:var(--bb-ink);"><?= e($activeConv['material_title']) ?></a>
                    <span>&bull;</span>
                    <span>Listed at <strong style="color:var(--bb-green-text);"><?= format_currency($activeConv['expected_price']) ?></strong></span>
                    <span>&bull;</span>
                    <span><?= e($activeConv['available_stock']) ?> <?= e($activeConv['unit']) ?> available</span>
                  </div>
                </div>
              </div>
              <button type="button" class="btn btn-terracotta btn-sm" onclick="openOfferDrawer('create_offer')">
                Make Price Offer
              </button>
            </div>

            <!-- Inline Offer / Counteroffer Drawer -->
            <div id="offerDrawer" class="chat-offer-drawer">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:10px;">
                <strong id="offerDrawerTitle" style="font-size:0.9rem;color:var(--bb-ink);">Send Price Offer</strong>
                <div style="display:flex;align-items:center;gap:12px;">
                  <span id="offerLiveTotal" class="badge badge-green" style="font-size:0.78rem;">Total: <?= format_currency($activeConv['expected_price']) ?></span>
                  <button type="button" onclick="closeOfferDrawer()" style="background:none;border:none;color:var(--bb-muted);font-size:1.2rem;line-height:1;cursor:pointer;" title="Close">&times;</button>
                </div>
              </div>
              <form id="offerForm" onsubmit="submitOffer(event)" class="chat-offer-form">
                <input type="hidden" name="offer_action" id="offerActionInput" value="create_offer">
                <input type="hidden" name="offer_id" id="counterOfferIdInput" value="">
                <div class="chat-offer-field">
                  <label class="form-label" style="font-size:0.75rem;">Quantity (<?= e($activeConv['unit']) ?>)</label>
                  <input type="number" step="0.01" min="0.01" name="quantity" id="offerQtyInput" class="form-control" value="<?= e($activeConv['available_stock']) ?>" oninput="updateOfferPreview()" required>
                </div>
                <div class="chat-offer-field">
                  <label class="form-label" style="font-size:0.75rem;">Unit Price (₹)</label>
                  <input type="number" step="0.01" min="0.01" name="unit_price" id="offerPriceInput" class="form-control" value="<?= e($activeConv['expected_price']) ?>" oninput="updateOfferPreview()" required placeholder="Offer/unit">
                </div>
                <div class="chat-offer-field chat-offer-field-sm">
                  <label class="form-label" style="font-size:0.75rem;">Expires (Hrs)</label>
                  <input type="number" name="expires_hours" id="offerHoursInput" class="form-control" value="48" min="1" max="336">
                </div>
                <div class="chat-offer-field chat-offer-field-notes">
                  <label class="form-label" style="font-size:0.75rem;">Notes (Optional)</label>
                  <input type="text" name="notes" id="offerNotesInput" class="form-control" placeholder="Pickup terms, loading, or batch notes...">
                </div>
                <button type="submit" id="offerSubmitBtn" class="btn btn-primary btn-sm" style="height:38px;">Send Offer</button>
              </form>
            </div>

            <div class="chat-messages" id="chatMessages">
              <div style="text-align:center;color:var(--bb-muted);font-size:0.86rem;padding:24px;">Loading conversation...</div>
            </div>

            <form id="chatSendForm" onsubmit="sendChatMessage(event)" enctype="multipart/form-data" class="chat-composer">
              <label class="btn btn-secondary btn-sm" style="cursor:pointer;margin:0;flex-shrink:0;" title="Share Image">
                Photo
                <input type="file" name="image" id="chatImageInput" accept="image/*" style="display:none;" onchange="handleChatFileSelect(this)">
              </label>
              <span id="chatImgPreviewPill" class="chat-file-pill" style="display:none;">
                <span id="chatImgLabel"></span>
                <button type="button" onclick="clearChatFile()" aria-label="Remove image">&times;</button>
              </span>
              <input type="text" name="body" id="chatBodyInput" class="form-control" placeholder="Write a message or price note..." style="flex:1;min-width:0;border-radius:999px;">
              <button type="submit" id="chatSendBtn" class="btn btn-primary btn-sm" style="flex-shrink:0;">Send &rarr;</button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </main>
</div>

<?php if ($activeConv): ?>
<script>
window.ACTIVE_CONV_ID = <?= (int)$activeConv['id'] ?>;
window.CURRENT_USER_ID = <?= $uid ?>;
window.ACTIVE_MATERIAL_UNIT = <?= json_encode((string)$activeConv['unit']) ?>;
window.ACTIVE_LISTED_PRICE = <?= (float)$activeConv['expected_price'] ?>;
window.ACTIVE_STOCK = <?= (float)$activeConv['available_stock'] ?>;
</script>
<script src="<?= BASE_URL ?>/assets/js/chat.js"></script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

