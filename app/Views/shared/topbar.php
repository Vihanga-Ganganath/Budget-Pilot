<?php
// Budget Pilot - Unified Topbar
require_once APPROOT . '/Models/Shared/Notification.php';
$userRole = strtolower($_SESSION['user_role'] ?? 'customer');
$userName = trim($_SESSION['user_name'] ?? 'User');
$topbarUnreadCount = 0;
if (!empty($_SESSION['user_id']) && in_array($userRole, ['customer','supplier','admin'], true)) {
    try { $topbarUnreadCount = (new Notification())->getUnreadCount((int)$_SESSION['user_id']); } catch (Throwable $e) { error_log('Topbar notification count: '.$e->getMessage()); }
}

// Determine home link
$homeLink = URLROOT;
if ($userRole === 'admin') {
    $homeLink .= '/admin/dashboard';
} elseif ($userRole === 'supplier') {
    $homeLink .= '/supplier/overview';
} else {
    $homeLink .= '/customer/dashboard';
}

// Generate initials for avatar
$initials = '';
foreach (preg_split('/\s+/', $userName) as $part) {
    if ($part !== '' && strlen($initials) < 2) {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}
if (!$initials) $initials = strtoupper(substr($userRole, 0, 1));
?>
<header class="appbar">
  <!-- Mobile Menu Toggle -->
  <button class="appbar__menu" type="button" data-nav-toggle aria-controls="sidebar" aria-expanded="false" aria-label="Open menu">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
  </button>

  <!-- Mobile Brand Logo -->
  <a class="appbar__brand" href="<?php echo $homeLink; ?>">
    <img src="<?php echo URLROOT; ?>/public/assets/logos/budget-pilot-mark.png" alt="">
    <span>Budget Pilot</span>
  </a>

 

  <!-- Right Actions -->
  <div class="appbar__actions">
    
    <?php if ($userRole === 'admin'): ?>
      <a class="icon-btn notification-icon-link" data-unread-url="<?php echo htmlspecialchars(URLROOT . '/notification/count', ENT_QUOTES, 'UTF-8'); ?>" href="<?php echo URLROOT; ?>/admin/notifications" aria-label="Notifications"><span class="topbar-notification-count" aria-live="polite"<?= $topbarUnreadCount > 0 ? '' : ' hidden' ?>><?= $topbarUnreadCount > 99 ? '99+' : $topbarUnreadCount ?></span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
      </a>
    <?php elseif ($userRole === 'supplier'): ?>
      <a class="icon-btn notification-icon-link" data-unread-url="<?php echo htmlspecialchars(URLROOT . '/notification/count', ENT_QUOTES, 'UTF-8'); ?>" href="<?php echo URLROOT; ?>/supplier/notifications" aria-label="Notifications"><span class="topbar-notification-count" aria-live="polite"<?= $topbarUnreadCount > 0 ? '' : ' hidden' ?>><?= $topbarUnreadCount > 99 ? '99+' : $topbarUnreadCount ?></span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
      </a>
    <?php else: ?>
      <a class="icon-btn notification-icon-link" data-unread-url="<?php echo htmlspecialchars(URLROOT . '/notification/count', ENT_QUOTES, 'UTF-8'); ?>" href="<?php echo URLROOT; ?>/customer/notifications" aria-label="Notifications"><span class="topbar-notification-count" aria-live="polite"<?= $topbarUnreadCount > 0 ? '' : ' hidden' ?>><?= $topbarUnreadCount > 99 ? '99+' : $topbarUnreadCount ?></span>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
      </a>
    <?php endif; ?>

    <?php
    $settingsPath = [
        'admin' => '/admin/settings',
        'supplier' => '/supplier/settings',
        'customer' => '/customer/settings',
    ][$userRole] ?? '/customer/settings';
    ?>
    <a class="appbar__profile" href="<?= htmlspecialchars(URLROOT . $settingsPath, ENT_QUOTES, 'UTF-8') ?>" aria-label="Settings">
      <?php $userPhoto = $_SESSION['user_photo'] ?? ''; // set at customer login / settings ?>
      <span class="appbar__avatar has-bg" title="<?php echo htmlspecialchars($userName); ?>" aria-hidden="true" style="<?php echo $userPhoto ? "background-image:url('" . htmlspecialchars($userPhoto) . "')" : ''; ?>">
        <?php echo $userPhoto ? '' : htmlspecialchars($initials); ?>
      </span>
    </a>
  </div>
</header>
