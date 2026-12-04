<?php
$auth = \App\Core\Auth::instance();
$user = $auth->user();
$isImpersonating = $auth->isImpersonating();
$impersonator = $isImpersonating ? $auth->impersonator() : null;
$canViewAs = !$isImpersonating && $user !== null && is_admin_user($user);
$unread = \App\Core\Database::fetch("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND read_at IS NULL AND (type IS NULL OR type != 'message')", [$user['id']])['count'] ?? 0;
$listedPropertyCount = (int) (\App\Core\Database::fetch("SELECT COUNT(*) as count FROM properties WHERE listed = 1 AND archived_at IS NULL")['count'] ?? 0);
$logoUrl = site_logo();
$isDefaultLogo = $logoUrl === '/assets/logo.svg';
?>
<nav class="bg-white shadow-md dark:bg-slate-900 dark:border-b dark:border-slate-700 sticky top-0 z-20">
    <div class="max-w-7xl mx-auto px-4">
        <div class="flex justify-between h-16 items-center">
            <div class="flex items-center space-x-3">
                <button type="button" @click="sidebarOpen = true"
                        class="md:hidden p-2 rounded-md text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-slate-800"
                        aria-label="<?= __('Open navigation') ?>" aria-controls="sidebar" :aria-expanded="sidebarOpen"
                        data-tooltip="<?= __('Open navigation') ?>">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <a href="/home" data-tooltip="<?= __('Home') ?>">
                    <img src="<?= h($logoUrl) ?>" alt="<?= h(site_name()) ?>" class="h-8<?= $isDefaultLogo ? ' logo-default' : '' ?>">
                </a>
            </div>

            <div class="flex items-center space-x-2">
                <?php if ($listedPropertyCount > 0 && $auth->isStaff()): ?>
                    <a href="/listings"
                       data-testid="view-listings-link" data-tooltip="<?= __('View Listings') ?>" aria-label="<?= __('View Listings') ?>"
                       class="text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white p-1 sm:px-2 sm:py-1">
                        <svg class="w-6 h-6 sm:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        <span class="hidden sm:inline text-sm"><?= __('View Listings') ?></span>
                    </a>
                <?php endif; ?>
                <?php if (messaging_enabled()): ?>
                    <button type="button" id="messenger-toggle" data-dispatch="messenger:toggle" class="panel-toggle relative text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white p-1" data-tooltip="<?= __('Messages') ?>" aria-label="<?= __('Messages') ?>">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                        <span id="message-badge" class="hidden absolute -top-1 -right-1 bg-red-500 text-white text-xs rounded-full w-5 h-5 items-center justify-center"></span>
                    </button>
                <?php endif; ?>
                <button type="button" data-dispatch="notifications:toggle"
                        class="panel-toggle relative text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white p-1"
                        data-tooltip="<?= __('View notifications') ?>" aria-label="<?= __('View notifications') ?>">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                    <span id="notification-badge" class="absolute -top-1 -right-1 bg-red-500 text-white text-xs rounded-full w-5 h-5 items-center justify-center <?= $unread > 0 ? 'flex' : 'hidden' ?>"><?= $unread ?></span>
                </button>
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" class="flex items-center space-x-2 text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white" data-tooltip="<?= __('Open user menu') ?>">
                        <?php $avatarUrl = avatar_url($user); ?>
                        <?php if ($avatarUrl): ?>
                            <img src="<?= h($avatarUrl) ?>" alt="<?= h($user['name']) ?>" class="w-8 h-8 rounded-full object-cover border border-gray-200">
                        <?php else: ?>
                            <div class="w-8 h-8 bg-blue-600 rounded-full flex items-center justify-center text-white text-sm font-medium"><?= h(initials_for($user['name'])) ?></div>
                        <?php endif; ?>
                        <span class="hidden lg:block text-sm"><?= h($user['name']) ?></span>
                    </button>
                    <div x-show="open" x-cloak x-transition @click.away="open = false" class="absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg border z-50 dark:bg-slate-900 dark:border-slate-700">
                        <a href="/profile" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-t-lg dark:text-gray-200 dark:hover:bg-slate-800" data-tooltip="<?= __('Edit your profile') ?>"><?= __('Profile') ?></a>
                        <?php if (can('ai_assistant.access') && getCachedSetting('ai_assistant_enabled') === '1'): ?>
                            <a href="/ai-assistant" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-slate-800" data-tooltip="<?= __('Open AI assistant') ?>"><?= __('AI Assistant') ?></a>
                        <?php endif; ?>
                        <?php if ($canViewAs): ?>
                            <a href="/view-as" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-slate-800" data-tooltip="<?= __('View the app as another account') ?>"><?= __('View As') ?></a>
                        <?php endif; ?>
                        <?php if (is_admin_user($user)): ?>
                            <a href="/settings" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-slate-800" data-tooltip="<?= __('Open settings') ?>"><?= __('Settings') ?></a>
                        <?php endif; ?>
                        <?php if ($isImpersonating && $impersonator): ?>
                            <form method="POST" action="/view-as/stop">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" class="w-full text-left px-4 py-2 text-sm text-yellow-700 hover:bg-gray-100 dark:text-yellow-200 dark:hover:bg-slate-800" data-tooltip="<?= __('Return to your admin account') ?>"><?= __('Return to Admin') ?></button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" action="/logout">
                            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                            <button type="submit" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-b-lg dark:text-gray-200 dark:hover:bg-slate-800" data-tooltip="<?= __('Sign out') ?>"><?= __('Logout') ?></button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</nav>
