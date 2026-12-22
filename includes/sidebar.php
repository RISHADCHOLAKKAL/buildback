<?php
/**
 * Role-Aware Dashboard Sidebar
 * Shows only the features relevant to the active panel (Admin, Driver, Buyer, or Seller).
 */
$sidebarActive = $sidebarActive ?? '';
$u = current_user();
if (!$u) return;

$initials = strtoupper(substr($u['full_name'], 0, 1));
$isAdmin = $u['role'] === 'admin';
$isDriver = $u['role'] === 'driver';
$canBuy = !empty($u['can_buy']) || $u['role'] === 'buyer';
$canSell = !empty($u['can_sell']) || $u['role'] === 'seller';

// Determine active panel for Buyer/Seller dual-role users
$activePanel = 'buyer';
if (!$isAdmin && !$isDriver) {
    if ($canSell && !$canBuy) {
        $activePanel = 'seller';
    } elseif ($canBuy && !$canSell) {
        $activePanel = 'buyer';
    } else {
        if (in_array($sidebarActive, ['seller_dash', 'add_material', 'my_listings'], true)) {
            $_SESSION['active_panel'] = 'seller';
        } elseif (in_array($sidebarActive, ['buyer_dash', 'favorites', 'compare', 'transport_book'], true)) {
            $_SESSION['active_panel'] = 'buyer';
        }
        $activePanel = $_SESSION['active_panel'] ?? ($u['role'] === 'seller' ? 'seller' : 'buyer');
    }
}
?>
<aside class="bb-sidebar">
  <div class="bb-sidebar-user">
    <?php if (!empty($u['profile_photo'])): ?>
      <img src="<?= asset_url($u['profile_photo']) ?>" alt="<?= e($u['full_name']) ?>" class="bb-avatar">
    <?php else: ?>
      <div class="bb-avatar"><?= e($initials) ?></div>
    <?php endif; ?>
    <div style="min-width:0;">
      <div style="font-weight:700;font-size:0.92rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($u['full_name']) ?></div>
      <div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:2px;">
        <span class="badge badge-green">
          <?= $isAdmin ? 'Admin' : ($isDriver ? 'Driver' : ucfirst($activePanel)) ?>
        </span>
        <?php if (!$isAdmin && !$isDriver && $activePanel === 'seller' && !empty($u['seller_verified'])): ?>
          <span class="badge badge-sky">Verified Seller</span>
        <?php endif; ?>
        <?php if ($isDriver && !empty($u['driver_verified'])): ?>
          <span class="badge badge-sky">Verified Driver</span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <nav class="bb-sidebar-nav">
    <?php if ($isAdmin): ?>
      <div class="bb-sidebar-section">Administration</div>
      <a href="<?= BASE_URL ?>/admin/dashboard.php" class="bb-sidebar-link <?= $sidebarActive === 'admin_dash' ? 'active' : '' ?>">Analytics Overview</a>
      <a href="<?= BASE_URL ?>/admin/users.php" class="bb-sidebar-link <?= $sidebarActive === 'admin_users' ? 'active' : '' ?>">Manage Users</a>
      <a href="<?= BASE_URL ?>/admin/verifications.php" class="bb-sidebar-link <?= $sidebarActive === 'admin_verif' ? 'active' : '' ?>">Verifications</a>
      <a href="<?= BASE_URL ?>/admin/materials.php" class="bb-sidebar-link <?= $sidebarActive === 'admin_materials' ? 'active' : '' ?>">Material Listings</a>
      <a href="<?= BASE_URL ?>/admin/categories.php" class="bb-sidebar-link <?= $sidebarActive === 'admin_cats' ? 'active' : '' ?>">Categories</a>
      <a href="<?= BASE_URL ?>/admin/complaints.php" class="bb-sidebar-link <?= $sidebarActive === 'admin_comp' ? 'active' : '' ?>">Reports &amp; Complaints</a>
      <a href="<?= BASE_URL ?>/admin/bookings.php" class="bb-sidebar-link <?= $sidebarActive === 'admin_bookings' ? 'active' : '' ?>">Transport Bookings</a>
      <a href="<?= BASE_URL ?>/admin/transactions.php" class="bb-sidebar-link <?= $sidebarActive === 'admin_tx' ? 'active' : '' ?>">Transactions</a>
      <a href="<?= BASE_URL ?>/pages/reviews.php" class="bb-sidebar-link <?= $sidebarActive === 'reviews' ? 'active' : '' ?>">Reviews &amp; Feedback</a>
      <a href="<?= BASE_URL ?>/admin/settings.php" class="bb-sidebar-link <?= $sidebarActive === 'admin_settings' ? 'active' : '' ?>">System Settings</a>

      <div class="bb-sidebar-section">Account</div>
      <a href="<?= BASE_URL ?>/pages/notifications.php" class="bb-sidebar-link <?= $sidebarActive === 'notifications' ? 'active' : '' ?>">Notifications</a>
      <a href="<?= BASE_URL ?>/pages/profile.php" class="bb-sidebar-link <?= $sidebarActive === 'profile' ? 'active' : '' ?>">Profile Settings</a>
      <a href="<?= BASE_URL ?>/auth/logout.php" class="bb-sidebar-link" style="color:#B91C1C;">Sign Out</a>

    <?php elseif ($isDriver): ?>
      <div class="bb-sidebar-section">Driver Workspace</div>
      <a href="<?= BASE_URL ?>/driver/dashboard.php" class="bb-sidebar-link <?= $sidebarActive === 'driver_dash' ? 'active' : '' ?>">Driver Dashboard</a>
      <a href="<?= BASE_URL ?>/driver/bookings.php" class="bb-sidebar-link <?= $sidebarActive === 'driver_bookings' ? 'active' : '' ?>">Bookings &amp; Payments</a>
      <a href="<?= BASE_URL ?>/chat/inbox.php" class="bb-sidebar-link <?= $sidebarActive === 'chat' ? 'active' : '' ?>">Messages</a>
      <a href="<?= BASE_URL ?>/pages/reviews.php" class="bb-sidebar-link <?= $sidebarActive === 'reviews' ? 'active' : '' ?>">My Reviews &amp; Feedback</a>
      <a href="<?= BASE_URL ?>/driver/register_driver.php" class="bb-sidebar-link <?= $sidebarActive === 'driver_profile' ? 'active' : '' ?>">Vehicle &amp; License</a>

      <div class="bb-sidebar-section">Account</div>
      <a href="<?= BASE_URL ?>/pages/profile.php" class="bb-sidebar-link <?= $sidebarActive === 'profile' ? 'active' : '' ?>">Profile &amp; Verification</a>
      <a href="<?= BASE_URL ?>/pages/notifications.php" class="bb-sidebar-link <?= $sidebarActive === 'notifications' ? 'active' : '' ?>">Notifications</a>
      <a href="<?= BASE_URL ?>/pages/complaints.php" class="bb-sidebar-link <?= $sidebarActive === 'complaints' ? 'active' : '' ?>">Complaints &amp; Support</a>
      <a href="<?= BASE_URL ?>/auth/logout.php" class="bb-sidebar-link" style="color:#B91C1C;">Sign Out</a>

    <?php elseif ($activePanel === 'seller'): ?>
      <div class="bb-sidebar-section">Seller Workspace</div>
      <a href="<?= BASE_URL ?>/seller/dashboard.php" class="bb-sidebar-link <?= $sidebarActive === 'seller_dash' ? 'active' : '' ?>">Seller Dashboard</a>
      <a href="<?= BASE_URL ?>/seller/add_material.php" class="bb-sidebar-link <?= $sidebarActive === 'add_material' ? 'active' : '' ?>">+ Add Material</a>
      <a href="<?= BASE_URL ?>/seller/listings.php" class="bb-sidebar-link <?= $sidebarActive === 'my_listings' ? 'active' : '' ?>">My Listings</a>
      <a href="<?= BASE_URL ?>/buyer/transactions.php" class="bb-sidebar-link <?= $sidebarActive === 'transactions' ? 'active' : '' ?>">Sales &amp; Deals</a>
      <a href="<?= BASE_URL ?>/pages/order_flow.php" class="bb-sidebar-link <?= $sidebarActive === 'order_flow' ? 'active' : '' ?>">Order Tracker</a>
      <a href="<?= BASE_URL ?>/pages/reviews.php?view=received" class="bb-sidebar-link <?= $sidebarActive === 'reviews' ? 'active' : '' ?>">My Reviews &amp; Feedback</a>

      <div class="bb-sidebar-section">Seller Tools</div>
      <a href="<?= BASE_URL ?>/chat/inbox.php" class="bb-sidebar-link <?= $sidebarActive === 'chat' ? 'active' : '' ?>">Messages &amp; Offers</a>
      <a href="<?= BASE_URL ?>/ai/quality.php" class="bb-sidebar-link <?= $sidebarActive === 'ai_quality' ? 'active' : '' ?>">AI Quality Analysis</a>
      <a href="<?= BASE_URL ?>/ai/price_predict.php" class="bb-sidebar-link <?= $sidebarActive === 'ai_price' ? 'active' : '' ?>">ML Price &amp; Demand</a>

      <div class="bb-sidebar-section">Account</div>
      <?php if ($canBuy): ?>
        <a href="<?= BASE_URL ?>/buyer/dashboard.php" class="bb-sidebar-link" style="color:var(--bb-green-text);font-weight:600;">Switch to Buyer Panel &rarr;</a>
      <?php endif; ?>
      <a href="<?= BASE_URL ?>/pages/profile.php" class="bb-sidebar-link <?= $sidebarActive === 'profile' ? 'active' : '' ?>">Profile &amp; Verification</a>
      <a href="<?= BASE_URL ?>/pages/notifications.php" class="bb-sidebar-link <?= $sidebarActive === 'notifications' ? 'active' : '' ?>">Notifications</a>
      <a href="<?= BASE_URL ?>/pages/complaints.php" class="bb-sidebar-link <?= $sidebarActive === 'complaints' ? 'active' : '' ?>">Complaints &amp; Support</a>
      <a href="<?= BASE_URL ?>/auth/logout.php" class="bb-sidebar-link" style="color:#B91C1C;">Sign Out</a>

    <?php else: ?>
      <div class="bb-sidebar-section">Buyer Workspace</div>
      <a href="<?= BASE_URL ?>/buyer/dashboard.php" class="bb-sidebar-link <?= $sidebarActive === 'buyer_dash' ? 'active' : '' ?>">Buyer Dashboard</a>
      <a href="<?= BASE_URL ?>/marketplace/browse.php" class="bb-sidebar-link <?= $sidebarActive === 'browse' ? 'active' : '' ?>">Browse Materials</a>
      <a href="<?= BASE_URL ?>/marketplace/favorites.php" class="bb-sidebar-link <?= $sidebarActive === 'favorites' ? 'active' : '' ?>">Saved &amp; Alerts</a>
      <a href="<?= BASE_URL ?>/marketplace/compare.php" class="bb-sidebar-link <?= $sidebarActive === 'compare' ? 'active' : '' ?>">Compare Materials</a>
      <a href="<?= BASE_URL ?>/buyer/transactions.php" class="bb-sidebar-link <?= $sidebarActive === 'transactions' ? 'active' : '' ?>">Deals &amp; Transactions</a>
      <a href="<?= BASE_URL ?>/pages/order_flow.php" class="bb-sidebar-link <?= $sidebarActive === 'order_flow' ? 'active' : '' ?>">Order Tracker</a>
      <a href="<?= BASE_URL ?>/pages/reviews.php?view=written" class="bb-sidebar-link <?= $sidebarActive === 'reviews' ? 'active' : '' ?>">Seller &amp; Driver Reviews</a>

      <div class="bb-sidebar-section">Buyer Tools</div>
      <a href="<?= BASE_URL ?>/chat/inbox.php" class="bb-sidebar-link <?= $sidebarActive === 'chat' ? 'active' : '' ?>">Messages &amp; Offers</a>
      <a href="<?= BASE_URL ?>/transport/book.php" class="bb-sidebar-link <?= $sidebarActive === 'transport_book' ? 'active' : '' ?>">Book Transport</a>
      <a href="<?= BASE_URL ?>/ai/quality.php" class="bb-sidebar-link <?= $sidebarActive === 'ai_quality' ? 'active' : '' ?>">AI Quality Analysis</a>
      <a href="<?= BASE_URL ?>/ai/price_predict.php" class="bb-sidebar-link <?= $sidebarActive === 'ai_price' ? 'active' : '' ?>">ML Price &amp; Demand</a>

      <div class="bb-sidebar-section">Account</div>
      <?php if ($canSell): ?>
        <a href="<?= BASE_URL ?>/seller/dashboard.php" class="bb-sidebar-link" style="color:var(--bb-green-text);font-weight:600;">Switch to Seller Panel &rarr;</a>
      <?php endif; ?>
      <a href="<?= BASE_URL ?>/pages/profile.php" class="bb-sidebar-link <?= $sidebarActive === 'profile' ? 'active' : '' ?>"><?= $canSell ? 'Profile &amp; Verification' : 'Profile Settings' ?></a>
      <a href="<?= BASE_URL ?>/pages/notifications.php" class="bb-sidebar-link <?= $sidebarActive === 'notifications' ? 'active' : '' ?>">Notifications</a>
      <a href="<?= BASE_URL ?>/pages/complaints.php" class="bb-sidebar-link <?= $sidebarActive === 'complaints' ? 'active' : '' ?>">Complaints &amp; Support</a>
      <a href="<?= BASE_URL ?>/auth/logout.php" class="bb-sidebar-link" style="color:#B91C1C;">Sign Out</a>
    <?php endif; ?>
  </nav>
</aside>
