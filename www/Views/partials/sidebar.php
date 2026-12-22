<?php
$currentUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$user = \App\Core\Auth::instance()->user();
$logoUrl = site_logo();
$isDefaultLogo = $logoUrl === '/assets/logo.svg';
$guestChatUnread = can('guest_chats.access') && $user && is_staff_access_user($user)
    ? \App\Core\GuestChat::unreadCount($user)
    : 0;
$applicationUnseen = $user ? application_unseen_count_for_user($user) : 0;
$pmBadge = $user ? preventive_maintenance_badge_for_user($user) : null;
$propertyBadge = $user ? property_status_badge_for_user($user) : null;

if (!function_exists('navActive')) {
    function navActive(string $prefix, string $currentUri): string
    {
        return str_starts_with($currentUri, $prefix)
            ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300'
            : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-slate-800 dark:hover:text-white';
    }
}
?>
<!-- Mobile backdrop -->
<div x-show="sidebarOpen"
     @click="sidebarOpen = false"
     class="fixed inset-0 z-30 bg-black/40 md:hidden"
     x-cloak></div>

<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 flex flex-col bg-white border-r border-gray-200 shadow-sm transition-all duration-200 dark:bg-slate-900 dark:border-slate-700 transform -translate-x-full md:translate-x-0"
       :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
    <div class="flex items-center justify-between h-16 px-3 border-b border-gray-200 dark:border-slate-700 sidebar-header">
        <a href="/home" class="flex items-center space-x-2 min-w-0 sidebar-logo" data-tooltip="<?= __('Home') ?>" @click="sidebarOpen = false">
            <img src="<?= h($logoUrl) ?>" alt="<?= h(site_name()) ?>" class="h-8 flex-shrink-0<?= $isDefaultLogo ? ' logo-default' : '' ?>">
        </a>
        <button type="button" @click="sidebarCollapsed = !sidebarCollapsed"
                class="sidebar-toggle hidden md:flex p-1.5 rounded-md text-gray-500 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-slate-800"
                aria-label="<?= __('Collapse sidebar') ?>"
                data-tooltip="<?= __('Collapse sidebar') ?>"
                :aria-label="sidebarCollapsed ? '<?= __('Expand sidebar') ?>' : '<?= __('Collapse sidebar') ?>'"
                :data-tooltip="sidebarCollapsed ? '<?= __('Expand sidebar') ?>' : '<?= __('Collapse sidebar') ?>'">
            <svg class="w-5 h-5 collapse-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/></svg>
        </button>
        <button type="button" @click="sidebarOpen = false"
                class="md:hidden p-1.5 rounded-md text-gray-500 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-slate-800"
                aria-label="<?= __('Close navigation') ?>">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto py-3 space-y-1 px-2" aria-label="<?= __('Main navigation') ?>">
        <?php
        $items = [];
        $items[] = ['/home', __('Home'), 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'];

        if (can('properties.access')) {
            $items[] = ['/properties', __('Properties'), 'M4 21V5a2 2 0 012-2h8a2 2 0 012 2v16M16 21V9h2a2 2 0 012 2v10M3 21h18M8 7h2m2 0h2M8 11h2m2 0h2M8 15h2m2 0h2M10 21v-3h4v3', $propertyBadge, 'dot'];
        }
        if (can('rents.access') && is_staff_access_user($user)) {
            $items[] = ['/rent', __('Rent'), 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'];
        }
        if (can('tenants.access') && is_staff_access_user($user)) {
            $items[] = ['/tenants', __('Tenants'), 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z'];
        }
        if (can('leases.access') && is_staff_access_user($user)) {
            $items[] = ['/leases', __('Documents'), 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'];
        }
        if (can('tickets.access')) {
            $items[] = ['/tickets', __('Tickets'), 'M11 5a8 8 0 100 16 8 8 0 000-16zm0 0l3-3m-3 3l-3-3m3 3v6m0 0l3 3m-3-3l-3 3'];
        }
        if (can('staff.access') && is_staff_access_user($user)) {
            $items[] = ['/staff', __('Staff'), 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z'];
        }
        if (can('resources.access')) {
            $items[] = ['/resources', __('Resources'), 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1'];
        }
        if (can('dnr.access') && is_staff_access_user($user)) {
            $items[] = ['/do-not-rent', __('Do Not Rent'), 'M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636'];
        }
        if (can('calendar.access') && is_staff_access_user($user)) {
            $items[] = ['/calendar', __('Calendar'), 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'];
        }
        if (can('preventive_maintenance.access') && is_staff_access_user($user)) {
            $items[] = ['/preventive-maintenance', __('Preventive Maintenance'), 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z', $pmBadge, 'dot'];
        }
        if (can('applications.view') && applications_enabled()) {
            $items[] = ['/applications', __('Applications'), 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', $applicationUnseen, 'count-blue'];
        }
        if (can('guest_chats.access') && is_staff_access_user($user)) {
            $items[] = ['/guest-chats', __('Guest Chats'), 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z', $guestChatUnread, 'count-blue'];
        }

        foreach ($items as $item) {
            [$href, $label, $icon] = $item;
            $badge = $item[3] ?? null;
            $badgeType = $item[4] ?? 'count-blue';
            $showCount = $badgeType === 'count-blue' && is_numeric($badge) && (int)$badge > 0;
            $showDot = $badgeType === 'dot' && in_array($badge, ['red', 'yellow'], true);
            $dotColor = $badge === 'red' ? 'bg-red-500' : 'bg-yellow-400';
            $badgeTestId = $href === '/guest-chats' ? 'guest-chat-unread-badge' : ($href === '/applications' ? 'applications-unseen-badge' : null);
            $badgeAria = $href === '/guest-chats' ? ((int) $badge . ' ' . __('unread')) : ((int) $badge . ' ' . __('new'));
            $dotAria = __('Status');
            if ($href === '/preventive-maintenance') {
                $dotAria = $badge === 'red' ? __('Overdue') : __('Due soon');
            } elseif ($href === '/properties') {
                $dotAria = $badge === 'red' ? __('No active tenants') : __('Needs attention');
            }
            ?>
            <a href="<?= $href ?>"
               data-tooltip="<?= h($label) ?>"
               @click="sidebarOpen = false"
               class="flex items-center space-x-3 px-3 py-2.5 rounded-lg text-sm font-medium transition <?= navActive($href, $currentUri) ?>">
                <span class="relative flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="<?= $icon ?>"/></svg>
                    <?php if ($showCount): ?>
                        <span class="absolute -top-2 -right-2 min-w-[18px] h-[18px] px-1 rounded-full bg-blue-600 text-white text-[10px] font-semibold flex items-center justify-center"
                              <?php if ($badgeTestId): ?>data-testid="<?= h($badgeTestId) ?>"<?php endif; ?>
                              aria-label="<?= h($badgeAria) ?>"><?= (int) $badge ?></span>
                    <?php elseif ($showDot): ?>
                        <span class="absolute -top-1 -right-1 w-3 h-3 rounded-full <?= $dotColor ?> border-2 border-white dark:border-slate-900"
                              <?php if ($href === '/preventive-maintenance'): ?>data-testid="pm-status-badge"<?php elseif ($href === '/properties'): ?>data-testid="properties-status-badge"<?php endif; ?>
                              aria-label="<?= h($dotAria) ?>"></span>
                    <?php endif; ?>
                </span>
                <span class="truncate nav-label"><?= h($label) ?></span>
            </a>
            <?php
        }
        ?>
    </nav>

    <div class="px-2 py-3 border-t border-gray-200 dark:border-slate-700">
        <?php $avatarUrl = avatar_url($user); ?>
        <a href="/profile" data-tooltip="<?= __('Profile') ?>" @click="sidebarOpen = false"
           class="flex items-center space-x-3 px-3 py-2.5 rounded-lg text-sm font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-slate-800">
            <?php if ($avatarUrl): ?>
                <img src="<?= h($avatarUrl) ?>" alt="<?= h($user['name']) ?>" class="w-6 h-6 rounded-full object-cover border border-gray-200 flex-shrink-0">
            <?php else: ?>
                <div class="w-6 h-6 rounded-full bg-blue-600 flex items-center justify-center text-white text-xs font-medium flex-shrink-0"><?= h(initials_for($user['name'])) ?></div>
            <?php endif; ?>
            <span class="truncate nav-label"><?= __('Profile') ?></span>
        </a>
    </div>
</aside>
