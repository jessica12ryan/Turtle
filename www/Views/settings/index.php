<div class="flex flex-col md:flex-row gap-4 md:gap-6">
    <!-- Sidebar -->
    <div class="w-full md:w-56 md:flex-shrink-0">
        <div class="bg-white dark:bg-slate-900 rounded-lg shadow p-2 md:p-0 flex flex-wrap md:block gap-2 md:gap-0 md:divide-y dark:divide-slate-700 md:overflow-hidden">
            <a href="/settings?tab=general" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'general' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?> md:rounded-t-lg">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span><?= __('General') ?></span>
            </a>
            <a href="/settings?tab=applications" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'applications' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span><?= __('Applications') ?></span>
            </a>
            <a href="/settings?tab=site_policies" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'site_policies' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span><?= __('Site Policies') ?></span>
            </a>
            <a href="/settings?tab=notifications" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'notifications' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                <span><?= __('Notifications') ?></span>
            </a>
            <a href="/settings?tab=messenger" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'messenger' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                <span><?= __('Messenger') ?></span>
            </a>
            <a href="/settings?tab=guest_chats" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'guest_chats' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8h2a2 2 0 012 2v10a2 2 0 01-2 2H7a2 2 0 01-2-2v-3m12-9V6a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2h3m9-9l-5 4-5-4"/></svg>
                <span><?= __('Guest Chats') ?></span>
            </a>
            <a href="/settings?tab=permissions" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'permissions' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span><?= __('Permissions') ?></span>
            </a>
            <a href="/settings?tab=ai_assistant" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'ai_assistant' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023-.501.05-.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.61A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5"/></svg>
                <span><?= __('AI Assistant') ?></span>
            </a>
            <a href="/settings?tab=logging" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'logging' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                <span><?= __('Logging') ?></span>
            </a>
            <a href="/settings?tab=backup" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'backup' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L5 8m4-4v12"/></svg>
                <span><?= __('Backup & Restore') ?></span>
            </a>
            <a href="/settings?tab=updates" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'updates' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span><?= __('Updates') ?></span>
            </a>
            <a href="/settings?tab=reset" class="flex items-center gap-2 px-3 py-2 md:px-4 md:py-3 text-sm font-medium rounded-lg border border-gray-200 dark:border-slate-700 md:border-0 md:rounded-none <?= $tab === 'reset' ? 'bg-blue-50 text-blue-700 dark:bg-slate-800 dark:text-blue-300' : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-slate-800' ?> md:rounded-b-lg">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                <span><?= __('Reset') ?></span>
            </a>
        </div>
    </div>

    <!-- Content -->
    <div class="flex-1 min-w-0">
        <?php if ($tab === 'general'): ?>
            <?php require base_path('www/Views/settings/partials/general.php'); ?>
        <?php elseif ($tab === 'updates'): ?>
            <?php require base_path('www/Views/settings/partials/updates.php'); ?>
        <?php elseif ($tab === 'applications'): ?>
            <?php require base_path('www/Views/settings/partials/applications.php'); ?>
        <?php elseif ($tab === 'notifications'): ?>
            <?php require base_path('www/Views/settings/partials/notifications.php'); ?>
        <?php elseif ($tab === 'messenger'): ?>
            <?php require base_path('www/Views/settings/partials/messenger.php'); ?>
        <?php elseif ($tab === 'guest_chats'): ?>
            <?php require base_path('www/Views/settings/partials/guest_chats.php'); ?>
        <?php elseif ($tab === 'site_policies'): ?>
            <?php require base_path('www/Views/settings/partials/site_policies.php'); ?>
        <?php elseif ($tab === 'permissions'): ?>
            <?php require base_path('www/Views/settings/partials/permissions.php'); ?>
        <?php elseif ($tab === 'ai_assistant'): ?>
            <?php require base_path('www/Views/settings/partials/ai_assistant.php'); ?>
        <?php elseif ($tab === 'backup'): ?>
            <?php require base_path('www/Views/settings/partials/backup.php'); ?>
        <?php elseif ($tab === 'logging'): ?>
            <?php require base_path('www/Views/settings/partials/logging.php'); ?>
        <?php else: ?>
            <div class="bg-white rounded-lg shadow p-6">
                <h2 class="text-lg font-semibold text-red-600 mb-4"><?= __('Reset Data') ?></h2>
                <p class="text-sm text-gray-600 mb-6"><?= __('Select the data you want to reset. This action cannot be undone.') ?></p>

                <form method="POST" action="/settings/reset" id="reset-form" x-data="{
                    resetAll: false,
                    toggleAll() {
                        this.resetAll = !this.resetAll;
                        $el.querySelectorAll('.reset-checkbox:not(#reset_all)').forEach(cb => cb.checked = this.resetAll);
                    }
                }">
                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

                    <div class="space-y-3 mb-6">
                        <label class="flex items-center p-3 border rounded-lg hover:bg-gray-50 cursor-pointer">
                            <input type="checkbox" id="reset_all" name="reset_all" value="1" @change="toggleAll()" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-3 font-medium text-gray-800"><?= __('Everything') ?></span>
                        </label>

                        <label class="flex items-center p-3 border rounded-lg hover:bg-gray-50 cursor-pointer ml-6">
                            <input type="checkbox" name="reset_properties" value="1" class="reset-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-3 text-gray-700"><?= __('Property Data') ?></span>
                        </label>

                        <label class="flex items-center p-3 border rounded-lg hover:bg-gray-50 cursor-pointer ml-6">
                            <input type="checkbox" name="reset_tenants" value="1" class="reset-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-3 text-gray-700"><?= __('Tenant Data') ?></span>
                        </label>

                        <label class="flex items-center p-3 border rounded-lg hover:bg-gray-50 cursor-pointer ml-6">
                            <input type="checkbox" name="reset_staff" value="1" class="reset-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-3 text-gray-700"><?= __('Staff Data (leaves your admin account alone)') ?></span>
                        </label>

                        <label class="flex items-center p-3 border rounded-lg hover:bg-gray-50 cursor-pointer ml-6">
                            <input type="checkbox" name="reset_leases" value="1" class="reset-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-3 text-gray-700"><?= __('Lease Data') ?></span>
                        </label>

                        <label class="flex items-center p-3 border rounded-lg hover:bg-gray-50 cursor-pointer ml-6">
                            <input type="checkbox" name="reset_tickets" value="1" class="reset-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-3 text-gray-700"><?= __('Ticket Data') ?></span>
                        </label>

                        <label class="flex items-center p-3 border rounded-lg hover:bg-gray-50 cursor-pointer ml-6">
                            <input type="checkbox" name="reset_resources" value="1" class="reset-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-3 text-gray-700"><?= __('Resource Data') ?></span>
                        </label>
                    </div>

                    <button type="submit" class="bg-red-600 text-white px-6 py-2 rounded-lg hover:bg-red-700 font-medium"><?= __('Reset Selected Data') ?></button>
                </form>
                <script nonce="<?= h(csp_nonce()) ?>">
                document.getElementById('reset-form')?.addEventListener('submit', function(e) {
                    var resetAll = this.querySelector('#reset_all')?.checked;
                    if (resetAll) {
                        var typed = window.prompt('<?= __('Type RESET to permanently erase all data and files. This cannot be undone.') ?>');
                        if (typed !== 'RESET') {
                            e.preventDefault();
                        }
                        return;
                    }
                    if (!window.confirm('<?= __('Are you sure you want to reset the selected data? This cannot be undone.') ?>')) {
                        e.preventDefault();
                    }
                });
                </script>
            </div>
        <?php endif; ?>
    </div>
</div>
