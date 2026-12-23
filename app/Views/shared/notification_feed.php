<?php
// Admin notices and personal alerts come from separate database tables.
$notices = $data['notices'] ?? [];
$alerts = $data['notifications'] ?? [];
$isPersonalFeed = !empty($_SESSION['user_id']);
$feedRole = strtolower($_SESSION['user_role'] ?? 'customer');
$alertLabels = [
    'budget_alert' => 'Budget Alerts',
    'promotion' => 'Promotions',
    'family_invite' => 'Family Invitations',
    'system' => 'System Alerts'
];
$isAdminFeed = $feedRole === 'admin';
$filters = $isAdminFeed
    ? ['all' => 'All', 'system' => 'System Alerts', 'history' => 'Read Alerts']
    : ['all' => 'All', 'admin' => 'Admin Notices'] + $alertLabels + ['history' => 'Read Alerts'];
$filter = $_GET['category'] ?? 'all';
if (!$isPersonalFeed || !is_string($filter) || !isset($filters[$filter])) {
    $filter = 'all';
}
$unreadCount = count(array_filter($alerts, static function ($alert) {
    return !(bool)$alert->is_read;
}));

$items = [];
foreach ($notices as $notice) {
    if ($filter !== 'all' && $filter !== 'admin') continue;
    $items[] = ['kind' => 'admin', 'record' => $notice];
}
foreach ($alerts as $alert) {
    if ($filter === 'admin') continue;
    if ($filter === 'history' && !(bool)$alert->is_read) continue;
    if ($filter !== 'all' && $filter !== 'history' && $filter !== $alert->type) continue;
    $items[] = ['kind' => 'alert', 'record' => $alert];
}
usort($items, static function ($a, $b) {
    return strcmp($b['record']->created_at, $a['record']->created_at);
});
$escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>

<div class="nothead">
    <div>
        <h1 class="page__title">Notifications</h1>
        <p class="page__sub"><?php echo $isAdminFeed
            ? 'Review supplier registrations, product submissions and security alerts.'
            : ($isCustomerFeed
                ? 'Stay updated with admin announcements, budget and shopping alerts.'
                : 'Stay updated with supplier updates and announcements from the Budget Pilot admin team.'); ?></p>
    </div>
    <?php if ($isPersonalFeed && $unreadCount > 0): ?>
        <form method="post" action="<?php echo URLROOT; ?>/<?php echo $escape($feedRole); ?>/notifications">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($data['csrfToken']); ?>">
            <input type="hidden" name="action" value="mark_all_read">
            <input type="hidden" name="return_category" value="<?php echo $escape($filter); ?>">
            <button type="submit" class="btn btn-outline">Mark all alerts as read</button>
        </form>
    <?php endif; ?>
</div>

<?php if ($isPersonalFeed && !empty($data['flash'])): ?>
    <p class="notification-flash<?php echo ($data['flash_type'] ?? '') === 'error' ? ' notification-flash--error' : ''; ?>" role="status"><?php echo $escape($data['flash']); ?></p>
<?php endif; ?>

<?php if ($isPersonalFeed): ?>
    <nav class="chips" aria-label="Filter notifications">
        <?php foreach ($filters as $key => $label): ?>
            <a class="chip<?php echo $filter === $key ? ' chip--on' : ''; ?>"
                href="<?php echo URLROOT; ?>/<?php echo $escape($feedRole); ?>/notifications?category=<?php echo $escape($key); ?>"
                <?php echo $filter === $key ? 'aria-current="page"' : ''; ?>>
                <?php echo $escape($label); ?>
            </a>
        <?php endforeach; ?>
    </nav>
<?php elseif (!$isCustomerFeed): ?>
    <h2 class="notification-section-title">Admin Notices &amp; Supplier Notifications</h2>
<?php endif; ?>

<?php if (empty($items)): ?>
    <div class="notification-empty">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
        <strong><?php echo $filter === 'admin' ? 'No active admin notices' : 'No notifications to show'; ?></strong>
        <p>You're all caught up.</p>
    </div>
<?php else: ?>
    <ul class="notes">
        <?php foreach ($items as $item):
            $record = $item['record'];
            $isNotice = $item['kind'] === 'admin';
            $isUnread = !$isNotice && !(bool)$record->is_read;
            $label = $isNotice ? 'Admin Notice' : ($alertLabels[$record->type] ?? 'Notification');
            $tone = $isNotice ? 'admin' : ($record->type === 'budget_alert' ? 'warn' : 'info');
        ?>
            <li class="note note--<?php echo $tone; ?><?php echo $isUnread ? ' is-unread' : ''; ?>">
                <span class="note__icon" aria-hidden="true">
                    <?php if ($isNotice): ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9v6h4l10 4V5L7 9H3z"/><path d="M7 15l2 5h3l-2-4M20 9l2-1M20 15l2 1"/></svg>
                    <?php else: ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                    <?php endif; ?>
                </span>
                <div class="note__body">
                    <div class="note__head">
                        <div class="note__label">
                            <span class="note__category"><?php echo $escape($label); ?></span>
                            <?php if ($isNotice): ?>
                                <span class="note__audience"><?php echo $record->audience === 'all' ? 'Everyone' : ($isCustomerFeed ? 'Customers' : 'Suppliers'); ?></span>
                            <?php elseif ($isUnread): ?>
                                <span class="note__unread">Unread</span>
                            <?php endif; ?>
                        </div>
                        <time class="note__time"><?php echo $escape(date('M j, Y · g:i A', strtotime($record->created_at))); ?></time>
                    </div>
                    <h2 class="note__title"><?php echo $escape($record->title); ?></h2>
                    <p class="note__text"><?php echo $escape($record->message); ?></p>
                    <?php if (!$isNotice && $isUnread && $isPersonalFeed): ?>
                        <form method="post" action="<?php echo URLROOT; ?>/<?php echo $escape($feedRole); ?>/notifications" class="notification-read-form">
                            <input type="hidden" name="csrf_token" value="<?php echo $escape($data['csrfToken'] ?? ''); ?>">
                            <input type="hidden" name="action" value="mark_read">
                            <input type="hidden" name="notification_id" value="<?php echo (int)$record->id; ?>">
                            <input type="hidden" name="return_category" value="<?php echo $escape($filter); ?>">
                            <button type="submit" class="btn btn-outline">Mark as read</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($isNotice && !empty($record->expires_at)): ?>
                        <p class="note__expiry">Available until <?php echo $escape(date('M j, Y · g:i A', strtotime($record->expires_at))); ?></p>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
