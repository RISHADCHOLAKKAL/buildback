<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$convsStmt = $pdo->prepare(
    "SELECT c.*,
            m.title AS material_title, m.expected_price, m.unit, m.available_stock,
            (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC LIMIT 1) AS material_image,
            tb.booking_code, tb.status AS booking_status, tb.material_summary AS booking_summary,
            tb.pickup_address, tb.delivery_address, tb.expected_delivery_date,
            tb.proposed_fare, tb.agreed_fare, tb.payment_status AS booking_payment_status,
            t.transaction_code, t.status AS tx_status, t.total_amount AS tx_total_amount,
            t.payment_status AS tx_payment_status, t.payment_method AS tx_payment_method,
            d.id AS driver_profile_id, d.vehicle_type AS driver_vehicle_type,
            d.vehicle_registration AS driver_vehicle_reg, d.vehicle_capacity AS driver_capacity,
            b.full_name AS buyer_name, s.full_name AS seller_name,
            (SELECT COUNT(*) FROM messages msg WHERE msg.conversation_id = c.id AND msg.sender_id != ? AND msg.is_read = 0) AS unread_count,
            (SELECT COALESCE(NULLIF(msg2.body, ''), IF(msg2.attachment_path IS NOT NULL, 'Photo attachment', NULL))
             FROM messages msg2 WHERE msg2.conversation_id = c.id ORDER BY msg2.id DESC LIMIT 1) AS last_body
     FROM conversations c
     LEFT JOIN materials m ON m.id = c.material_id
     LEFT JOIN transport_bookings tb ON tb.id = c.booking_id
     LEFT JOIN transactions t ON t.id = tb.transaction_id
     LEFT JOIN drivers d ON d.user_id = c.seller_id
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

$isDriverUser = ($user['role'] === 'driver');
$pageTitle = $isDriverUser ? 'Driver Messages — BuildBack' : 'Chat & Price Bargaining — BuildBack';
$sidebarActive = 'chat';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="bb-container bb-dashboard-wrap">
  <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
  <main style="min-width:0;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:10px;">
      <div>
        <span class="eyebrow"><?= $isDriverUser ? 'Transport Coordination' : 'Direct Negotiation' ?></span>
        <h1 class="font-display" style="font-size:1.85rem;margin:4px 0 0;"><?= $isDriverUser ? 'Driver Messages' : 'Messages &amp; Price Bargaining' ?></h1>
      </div>
      <?php if ($isDriverUser): ?>
        <a href="<?= BASE_URL ?>/driver/bookings.php" class="btn btn-secondary btn-sm">View Bookings &amp; Payments</a>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/buyer/transactions.php" class="btn btn-secondary btn-sm">View Confirmed Deals</a>
      <?php endif; ?>
    </div>

    <?php if (empty($conversations)): ?>
      <div class="bb-card bb-card-body" style="text-align:center;padding:50px 20px;">
        <h3 style="margin-top:0;">No conversations yet</h3>
        <?php if ($isDriverUser): ?>
          <p style="color:var(--bb-muted);">Open any booking in <strong>Bookings &amp; Payments</strong> and click <strong>Message</strong> to chat directly with the requester.</p>
          <a href="<?= BASE_URL ?>/driver/bookings.php" class="btn btn-primary">Go to Bookings &amp; Payments</a>
        <?php else: ?>
          <p style="color:var(--bb-muted);">Open any material listing to chat with a seller, or open a transport booking / driver profile to message a driver.</p>
          <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
            <a href="<?= BASE_URL ?>/marketplace/browse.php" class="btn btn-primary">Browse Marketplace</a>
            <a href="<?= BASE_URL ?>/driver/directory.php" class="btn btn-secondary">Find Drivers</a>
          </div>
        <?php endif; ?>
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
              $isTransport = (($cv['conversation_type'] ?? 'material') === 'transport');
              $peerName = $isBuyer ? $cv['seller_name'] : $cv['buyer_name'];
              $isAct = ((int)$cv['id'] === $activeConvId);
              if ($isTransport) {
                  $subLabel = !empty($cv['booking_code'])
                      ? ('Transport • ' . $cv['booking_code'])
                      : ('Driver Chat' . (!empty($cv['driver_vehicle_type']) ? ' • ' . $cv['driver_vehicle_type'] : ''));
              } else {
                  $subLabel = $cv['material_title'] ?: 'Material Chat';
              }
            ?>
            <a href="<?= BASE_URL ?>/chat/inbox.php?conv_id=<?= (int)$cv['id'] ?>" class="chat-item <?= $isAct ? 'active' : '' ?>">
              <?php if ($isTransport): ?>
                <div style="width:46px;height:46px;border-radius:10px;background:var(--bb-sand-light);border:1px solid var(--bb-border-warm);display:flex;align-items:center;justify-content:center;flex-shrink:0;color:var(--bb-terracotta);" aria-hidden="true">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="1" y="3" width="15" height="13" rx="2"/>
                    <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/>
                    <circle cx="5.5" cy="18.5" r="2.5"/>
                    <circle cx="18.5" cy="18.5" r="2.5"/>
                  </svg>
                </div>
              <?php else: ?>
                <img src="<?= asset_url($cv['material_image']) ?>" alt="" style="width:46px;height:46px;border-radius:10px;object-fit:cover;flex-shrink:0;border:1px solid var(--bb-border);">
              <?php endif; ?>
              <div style="min-width:0;flex:1;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
                  <strong style="font-size:0.88rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--bb-ink);"><?= e($peerName) ?></strong>
                  <?php if ((int)$cv['unread_count'] > 0): ?>
                    <span class="badge badge-terracotta"><?= (int)$cv['unread_count'] ?></span>
                  <?php else: ?>
                    <span style="font-size:0.7rem;color:var(--bb-muted);flex-shrink:0;"><?= e(time_ago($cv['last_message_at'])) ?></span>
                  <?php endif; ?>
                </div>
                <div style="font-size:0.78rem;color:<?= $isTransport ? 'var(--bb-terracotta)' : 'var(--bb-green-text)' ?>;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($subLabel) ?></div>
                <div style="font-size:0.76rem;color:var(--bb-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($cv['last_body'] ?: 'Start messaging...') ?></div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>

        <!-- Active Chat Area -->
        <?php if ($activeConv): ?>
          <?php
            $activeIsBuyer = ((int)$activeConv['buyer_id'] === $uid);
            $activeIsTransport = (($activeConv['conversation_type'] ?? 'material') === 'transport');
            $peerName = $activeIsBuyer ? $activeConv['seller_name'] : $activeConv['buyer_name'];
            $peerInitial = strtoupper(substr($peerName, 0, 1));
            $peerRoleLabel = $activeIsTransport ? ($activeIsBuyer ? 'Driver' : 'Requester') : ($activeIsBuyer ? 'Seller' : 'Buyer');
          ?>
          <div class="chat-main">
            <div class="chat-main-header">
              <div style="display:flex;align-items:center;gap:12px;min-width:0;">
                <div class="bb-avatar" style="width:40px;height:40px;font-size:1rem;flex-shrink:0;"><?= e($peerInitial) ?></div>
                <div style="min-width:0;">
                  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <span style="font-weight:700;font-size:1rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($peerName) ?></span>
                    <span class="badge <?= $activeIsTransport ? 'badge-sand' : 'badge-neutral' ?>"><?= e($peerRoleLabel) ?></span>
                  </div>
                  <?php if ($activeIsTransport): ?>
                    <div style="font-size:0.8rem;color:var(--bb-muted);display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                      <?php if (!empty($activeConv['booking_id'])): ?>
                        <a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$activeConv['booking_id'] ?>" style="text-decoration:underline;font-weight:600;color:var(--bb-ink);">Booking <?= e($activeConv['booking_code']) ?></a>
                        <?php if (!empty($activeConv['booking_status'])): ?>
                          <span class="badge <?= status_badge_class($activeConv['booking_status']) ?>"><?= e($activeConv['booking_status']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($activeConv['booking_summary'])): ?>
                          <span>&bull;</span>
                          <span><?= e($activeConv['booking_summary']) ?></span>
                        <?php endif; ?>
                        <span>&bull;</span>
                        <span>Fare <strong style="color:var(--bb-green-text);"><?= format_currency($activeConv['agreed_fare'] ?? $activeConv['proposed_fare']) ?></strong></span>
                      <?php else: ?>
                        <span>Direct Driver Inquiry</span>
                        <?php if (!empty($activeConv['driver_vehicle_type'])): ?>
                          <span>&bull;</span>
                          <span><?= e($activeConv['driver_vehicle_type']) ?><?= !empty($activeConv['driver_capacity']) ? ' (' . e($activeConv['driver_capacity']) . ')' : '' ?></span>
                        <?php endif; ?>
                        <?php if (!empty($activeConv['driver_vehicle_reg'])): ?>
                          <span>&bull;</span>
                          <span><?= e($activeConv['driver_vehicle_reg']) ?></span>
                        <?php endif; ?>
                      <?php endif; ?>
                    </div>
                  <?php else: ?>
                    <div style="font-size:0.8rem;color:var(--bb-muted);display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                      <a href="<?= BASE_URL ?>/marketplace/detail.php?id=<?= (int)$activeConv['material_id'] ?>" style="text-decoration:underline;font-weight:600;color:var(--bb-ink);"><?= e($activeConv['material_title']) ?></a>
                      <span>&bull;</span>
                      <span>Listed at <strong style="color:var(--bb-green-text);"><?= format_currency($activeConv['expected_price']) ?></strong></span>
                      <span>&bull;</span>
                      <span><?= e($activeConv['available_stock']) ?> <?= e($activeConv['unit']) ?> available</span>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
              <?php if ($activeIsTransport): ?>
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                  <?php if (!empty($activeConv['booking_id']) && in_array($activeConv['booking_status'] ?? '', ['Requested', 'Accepted'], true)): ?>
                    <button type="button" class="btn btn-terracotta btn-sm" onclick="openFareDrawer()">
                      Propose Fare
                    </button>
                  <?php endif; ?>
                  <?php if (!empty($activeConv['booking_id'])): ?>
                    <a href="<?= BASE_URL ?>/transport/view.php?id=<?= (int)$activeConv['booking_id'] ?>" class="btn btn-secondary btn-sm">
                      View Booking &amp; Fare &rarr;
                    </a>
                  <?php elseif ($activeIsBuyer && !empty($activeConv['driver_profile_id'])): ?>
                    <a href="<?= BASE_URL ?>/transport/book.php?driver_id=<?= (int)$activeConv['driver_profile_id'] ?>" class="btn btn-primary btn-sm">
                      Book Driver &rarr;
                    </a>
                  <?php endif; ?>
                </div>
              <?php else: ?>
                <button type="button" class="btn btn-terracotta btn-sm" onclick="openOfferDrawer('create_offer')">
                  Make Price Offer
                </button>
              <?php endif; ?>
            </div>

            <?php if ($activeIsTransport && !empty($activeConv['booking_id'])): ?>
              <!-- Transport Booking & Linked Transaction Details Strip -->
              <div style="padding:10px 18px;background:var(--bb-bg);border-bottom:1px solid var(--bb-border);font-size:0.78rem;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;">
                <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;min-width:0;">
                  <span><strong>Route:</strong> <?= e($activeConv['pickup_address']) ?> &rarr; <?= e($activeConv['delivery_address']) ?></span>
                  <span>&bull;</span>
                  <span><strong>Date:</strong> <?= e($activeConv['expected_delivery_date']) ?></span>
                  <?php if (!empty($activeConv['transaction_code'])): ?>
                    <span>&bull;</span>
                    <span>
                      <strong>Order:</strong> <?= e($activeConv['transaction_code']) ?>
                      (<?= format_currency($activeConv['tx_total_amount']) ?>,
                      <?= e(ucwords(str_replace('_', ' ', $activeConv['tx_payment_status'] ?? 'unpaid'))) ?>)
                    </span>
                  <?php endif; ?>
                </div>
                <span class="badge <?= status_badge_class($activeConv['booking_payment_status'] ?? 'unpaid') ?>">
                  Fare Payment: <?= e(ucwords(str_replace('_', ' ', $activeConv['booking_payment_status'] ?? 'unpaid'))) ?>
                </span>
              </div>

              <!-- Inline Transport Fare Proposal Drawer -->
              <div id="fareDrawer" class="chat-offer-drawer">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:10px;">
                  <strong style="font-size:0.9rem;color:var(--bb-ink);">Propose / Counter Transport Fare</strong>
                  <button type="button" onclick="closeFareDrawer()" style="background:none;border:none;color:var(--bb-muted);font-size:1.2rem;line-height:1;cursor:pointer;" title="Close">&times;</button>
                </div>
                <form id="fareOfferForm" onsubmit="submitTransportFare(event)" class="chat-offer-form">
                  <div class="chat-offer-field">
                    <label class="form-label" style="font-size:0.75rem;">Fare Amount (₹)</label>
                    <input type="number" step="0.01" min="1" name="fare_amount" id="chatFareInput" class="form-control" value="<?= e($activeConv['agreed_fare'] ?? $activeConv['proposed_fare']) ?>" required>
                  </div>
                  <div class="chat-offer-field chat-offer-field-notes">
                    <label class="form-label" style="font-size:0.75rem;">Notes (Optional)</label>
                    <input type="text" name="message" id="chatFareNoteInput" class="form-control" placeholder="Loading help, toll charges, timing...">
                  </div>
                  <button type="submit" id="chatFareSubmitBtn" class="btn btn-primary btn-sm" style="height:38px;">Send Fare Offer</button>
                </form>
              </div>
            <?php endif; ?>

            <?php if (!$activeIsTransport): ?>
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
            <?php endif; ?>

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
              <input type="text" name="body" id="chatBodyInput" class="form-control" placeholder="<?= $activeIsTransport ? 'Message about pickup, route, or arrival...' : 'Write a message or price note...' ?>" style="flex:1;min-width:0;border-radius:999px;">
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
window.ACTIVE_CONV_TYPE = <?= json_encode($activeIsTransport ? 'transport' : 'material') ?>;
window.ACTIVE_BOOKING_ID = <?= !empty($activeConv['booking_id']) ? (int)$activeConv['booking_id'] : 'null' ?>;
window.ACTIVE_BOOKING_STATUS = <?= json_encode((string)($activeConv['booking_status'] ?? '')) ?>;
window.CURRENT_USER_ID = <?= $uid ?>;
window.ACTIVE_MATERIAL_UNIT = <?= json_encode((string)($activeConv['unit'] ?? 'units')) ?>;
window.ACTIVE_LISTED_PRICE = <?= (float)($activeConv['expected_price'] ?? 0) ?>;
window.ACTIVE_STOCK = <?= (float)($activeConv['available_stock'] ?? 0) ?>;
</script>
<script src="<?= BASE_URL ?>/assets/js/chat.js"></script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
