<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$currentUser = current_user();
$pageTitle = $pageTitle ?? 'BuildBack — Sustainable Construction Material Marketplace';
$activeNav = $activeNav ?? '';
$includeLeaflet = $includeLeaflet ?? false;
$includeChartJs = $includeChartJs ?? false;

$unreadNotifs = $currentUser ? unread_notification_count((int)$currentUser['id']) : 0;
$unreadMsgs = $currentUser ? unread_message_count((int)$currentUser['id']) : 0;
$compareIds = $_SESSION['compare_materials'] ?? [];
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <?php if ($includeLeaflet): ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
  <?php endif; ?>
  <script>
    (function () {
      var saved = null;
      try { saved = localStorage.getItem('bb_theme'); } catch (e) {}
      var theme = (saved === 'dark' || saved === 'light')
        ? saved
        : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
      document.documentElement.setAttribute('data-theme', theme);
    })();
  </script>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
  <script>
    window.BUILDBACK_BASE = <?= json_encode(BASE_URL) ?>;
    window.BUILDBACK_CSRF = <?= json_encode(csrf_token()) ?>;
    window.BUILDBACK_LOGGED_IN = <?= $currentUser ? 'true' : 'false' ?>;
  </script>
</head>
<body>
<header class="bb-navbar-wrap">
  <div class="bb-container bb-navbar">
    <a href="<?= BASE_URL ?>/index.php" class="bb-brand" aria-label="BuildBack Home">
      <span class="bb-brand-cube" aria-hidden="true">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 2L2 7l10 5 10-5-10-5z"/>
          <path d="M2 17l10 5 10-5"/>
          <path d="M2 12l10 5 10-5"/>
        </svg>
      </span>
      <span class="font-display">BuildBack</span>
    </a>
    <nav class="bb-nav-links" id="mainNav">
      <a href="<?= BASE_URL ?>/index.php" class="bb-nav-link <?= $activeNav === 'home' ? 'active' : '' ?>">Home</a>
      <?php if (!$currentUser || !in_array($currentUser['role'], ['driver', 'admin'], true)): ?>
        <a href="<?= BASE_URL ?>/marketplace/browse.php" class="bb-nav-link <?= $activeNav === 'browse' ? 'active' : '' ?>">Marketplace</a>
        <a href="<?= BASE_URL ?>/marketplace/map.php" class="bb-nav-link <?= $activeNav === 'map' ? 'active' : '' ?>">Map Discovery</a>
        <a href="<?= BASE_URL ?>/ai/quality.php" class="bb-nav-link <?= $activeNav === 'ai' ? 'active' : '' ?>">AI Quality &amp; Pricing</a>
        <a href="<?= BASE_URL ?>/driver/directory.php" class="bb-nav-link <?= $activeNav === 'drivers' ? 'active' : '' ?>">Transport</a>
      <?php elseif ($currentUser['role'] === 'admin'): ?>
        <a href="<?= BASE_URL ?>/marketplace/browse.php" class="bb-nav-link <?= $activeNav === 'browse' ? 'active' : '' ?>">Marketplace</a>
        <a href="<?= BASE_URL ?>/marketplace/map.php" class="bb-nav-link <?= $activeNav === 'map' ? 'active' : '' ?>">Map Discovery</a>
      <?php endif; ?>
      <a href="<?= BASE_URL ?>/pages/faq.php" class="bb-nav-link <?= $activeNav === 'faq' ? 'active' : '' ?>">Help &amp; Safety</a>
    </nav>

    <div class="bb-nav-actions">
      <button type="button" id="themeToggleBtn" class="btn-icon-circle" onclick="toggleBuildBackTheme()" title="Toggle Dark Mode" aria-label="Toggle dark mode">
        <svg id="themeIconSun" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none;"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
        <svg id="themeIconMoon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
      </button>
      <?php if ($currentUser): ?>
        <?php if (!in_array($currentUser['role'], ['driver', 'admin'], true)): ?>
          <a href="<?= BASE_URL ?>/chat/inbox.php" class="btn-icon-circle" title="Messages">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <?php if ($unreadMsgs > 0): ?><span class="icon-badge-count" id="navMsgBadge"><?= $unreadMsgs ?></span><?php endif; ?>
          </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/pages/notifications.php" class="btn-icon-circle" title="Notifications">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
          <?php if ($unreadNotifs > 0): ?><span class="icon-badge-count" id="navNotifBadge"><?= $unreadNotifs ?></span><?php endif; ?>
        </a>
        <a href="<?= dashboard_url_for_user($currentUser) ?>" class="btn btn-primary btn-sm">
          Dashboard
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M7 17L17 7M7 7h10v10"/></svg>
        </a>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-secondary btn-sm">Sign In</a>
        <a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-primary btn-sm">
          Join Free
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M7 17L17 7M7 7h10v10"/></svg>
        </a>
      <?php endif; ?>
      <button type="button" class="btn-icon-circle bb-mobile-toggle" onclick="document.getElementById('mainNav').classList.toggle('open')" aria-label="Menu">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
    </div>
  </div>
</header>

<?php if (!empty($flashes)): ?>
  <div class="bb-container" style="margin-top: 16px;">
    <?php foreach ($flashes as $f): ?>
      <div class="bb-alert bb-alert-<?= e($f['type']) ?>">
        <span><?= e($f['message']) ?></span>
        <button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;cursor:pointer;font-weight:700;">&times;</button>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

