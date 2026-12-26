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
            <div class="bg-white dark:bg-slate-900 rounded-lg shadow p-6">
                <h2 class="text-lg font-semibold text-red-600 mb-2"><?= __('Reset Data') ?></h2>
                <p class="text-sm text-gray-600 dark:text-slate-400 mb-6"><?= __('Select the data you want to reset. You will see a confirmation listing exactly what will be wiped before anything is deleted.') ?></p>

                <form method="POST" action="/settings/reset" id="reset-form">
                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

                    <div class="space-y-3 mb-6">
                        <label class="flex items-start gap-3 p-3 border border-red-200 dark:border-red-900/50 rounded-lg hover:bg-red-50 dark:hover:bg-red-950/20 cursor-pointer">
                            <input type="checkbox" id="reset_all" name="reset_all" value="1" class="mt-1 rounded border-gray-300 text-red-600 focus:ring-red-500">
                            <span>
                                <span class="block font-medium text-gray-800 dark:text-slate-100"><?= __('Everything') ?></span>
                                <span class="block text-xs text-gray-500 dark:text-slate-400 mt-1"><?= __('Erases all app data and uploaded files, then returns to setup. Only the installed app and database structure remain.') ?></span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3 p-3 border rounded-lg hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer ml-6 dark:border-slate-700">
                            <input type="checkbox" name="reset_properties" value="1" class="reset-checkbox mt-1 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span>
                                <span class="block text-gray-700 dark:text-slate-200"><?= __('Property Data') ?></span>
                                <span class="block text-xs text-gray-500 dark:text-slate-400 mt-1"><?= __('Removes properties, photos, tenancies, leases/documents, tickets, payments, preventive maintenance, guest chats, and applications tied to properties.') ?></span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3 p-3 border rounded-lg hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer ml-6 dark:border-slate-700">
                            <input type="checkbox" name="reset_tenants" value="1" class="reset-checkbox mt-1 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span>
                                <span class="block text-gray-700 dark:text-slate-200"><?= __('Tenant Data') ?></span>
                                <span class="block text-xs text-gray-500 dark:text-slate-400 mt-1"><?= __('Removes tenant-only accounts and their related tenancies, leases, payments, tickets/comments/files, messages, notifications, and presence records. Staff/admin accounts are kept.') ?></span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3 p-3 border rounded-lg hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer ml-6 dark:border-slate-700">
                            <input type="checkbox" name="reset_staff" value="1" class="reset-checkbox mt-1 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span>
                                <span class="block text-gray-700 dark:text-slate-200"><?= __('Staff Data (leaves your admin account alone)') ?></span>
                                <span class="block text-xs text-gray-500 dark:text-slate-400 mt-1"><?= __('Removes staff accounts (not your admin account) and their messages/notifications/presence records. Business records they created are kept and reassigned where needed.') ?></span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3 p-3 border rounded-lg hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer ml-6 dark:border-slate-700">
                            <input type="checkbox" name="reset_leases" value="1" class="reset-checkbox mt-1 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span>
                                <span class="block text-gray-700 dark:text-slate-200"><?= __('Lease Data') ?></span>
                                <span class="block text-xs text-gray-500 dark:text-slate-400 mt-1"><?= __('Removes all leases and their uploaded lease documents/files.') ?></span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3 p-3 border rounded-lg hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer ml-6 dark:border-slate-700">
                            <input type="checkbox" name="reset_tickets" value="1" class="reset-checkbox mt-1 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span>
                                <span class="block text-gray-700 dark:text-slate-200"><?= __('Ticket Data') ?></span>
                                <span class="block text-xs text-gray-500 dark:text-slate-400 mt-1"><?= __('Removes all tickets, comments, and ticket photo/document uploads.') ?></span>
                            </span>
                        </label>

                        <label class="flex items-start gap-3 p-3 border rounded-lg hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer ml-6 dark:border-slate-700">
                            <input type="checkbox" name="reset_resources" value="1" class="reset-checkbox mt-1 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span>
                                <span class="block text-gray-700 dark:text-slate-200"><?= __('Resource Data') ?></span>
                                <span class="block text-xs text-gray-500 dark:text-slate-400 mt-1"><?= __('Removes all resources and their uploaded files.') ?></span>
                            </span>
                        </label>
                    </div>

                    <p id="reset-everything-note" class="hidden text-xs text-amber-700 dark:text-amber-400 mb-3"><?= __('“Everything” is selected. Individual options below are included automatically.') ?></p>
                    <button type="submit" id="reset-submit-btn" class="bg-red-600 text-white px-6 py-2 rounded-lg hover:bg-red-700 font-medium"><?= __('Reset Selected Data') ?></button>
                </form>

                <div id="reset-confirm-modal" class="hidden fixed inset-0 z-50 overflow-y-auto" aria-hidden="true">
                    <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                        <div id="reset-confirm-backdrop" class="fixed inset-0 bg-gray-500/75 dark:bg-slate-950/80"></div>
                        <div role="dialog" aria-modal="true" aria-labelledby="reset-confirm-title" class="relative transform overflow-hidden rounded-lg bg-white dark:bg-slate-900 text-left shadow-xl sm:my-8 sm:w-full sm:max-w-xl border border-gray-200 dark:border-slate-700">
                            <div class="px-4 pb-4 pt-5 sm:p-6">
                                <h3 id="reset-confirm-title" class="text-lg font-semibold text-red-700 dark:text-red-400"><?= __('Confirm reset') ?></h3>
                                <p id="reset-confirm-message" class="mt-2 text-sm text-gray-600 dark:text-slate-300"></p>
                                <div id="reset-confirm-list-wrap" class="mt-4">
                                    <p class="text-sm font-medium text-gray-800 dark:text-slate-100"><?= __('This will be wiped:') ?></p>
                                    <ul id="reset-confirm-list" class="mt-2 list-disc pl-5 space-y-1 text-sm text-gray-700 dark:text-slate-300"></ul>
                                </div>
                                <p id="reset-confirm-kept" class="mt-4 text-sm text-gray-600 dark:text-slate-400"></p>
                                <div id="reset-confirm-typed-wrap" class="mt-4 hidden">
                                    <label for="reset-confirm-typed" class="block text-sm font-medium text-gray-800 dark:text-slate-100"><?= __('Type RESET to continue') ?></label>
                                    <input id="reset-confirm-typed" type="text" autocomplete="off" class="mt-2 w-full rounded-md border-gray-300 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 shadow-sm focus:border-red-500 focus:ring-red-500" placeholder="RESET">
                                </div>
                            </div>
                            <div class="bg-gray-50 dark:bg-slate-800/60 px-4 py-3 sm:flex sm:flex-row-reverse gap-2">
                                <button type="button" id="reset-confirm-submit" class="inline-flex w-full justify-center rounded-md bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed sm:w-auto"><?= __('Yes, reset selected data') ?></button>
                                <button type="button" id="reset-confirm-cancel" class="mt-3 inline-flex w-full justify-center rounded-md bg-white dark:bg-slate-900 px-4 py-2 text-sm font-semibold text-gray-900 dark:text-slate-100 shadow-sm ring-1 ring-inset ring-gray-300 dark:ring-slate-600 hover:bg-gray-50 dark:hover:bg-slate-800 sm:mt-0 sm:w-auto"><?= __('Cancel') ?></button>
                            </div>
                        </div>
                    </div>
                </div>

                <script nonce="<?= h(csp_nonce()) ?>">
                (function() {
                    var form = document.getElementById('reset-form');
                    if (!form) return;
                    var all = form.querySelector('#reset_all');
                    var items = Array.prototype.slice.call(form.querySelectorAll('.reset-checkbox'));
                    var modal = document.getElementById('reset-confirm-modal');
                    var dialog = modal ? modal.querySelector('[role="dialog"]') : null;
                    var backdrop = document.getElementById('reset-confirm-backdrop');
                    var list = document.getElementById('reset-confirm-list');
                    var msg = document.getElementById('reset-confirm-message');
                    var kept = document.getElementById('reset-confirm-kept');
                    var typedWrap = document.getElementById('reset-confirm-typed-wrap');
                    var typed = document.getElementById('reset-confirm-typed');
                    var submitBtn = document.getElementById('reset-confirm-submit');
                    var cancelBtn = document.getElementById('reset-confirm-cancel');
                    var triggerBtn = document.getElementById('reset-submit-btn');
                    var everythingNote = document.getElementById('reset-everything-note');
                    var confirmed = false;
                    var lastFocus = null;

                    var scopes = {
                        reset_all: { label: <?= json_encode(__('Everything')) ?>, wipes: <?= json_encode(__('All app data (users, properties, leases, tickets, payments, messages, settings, logs, and related records) and all uploaded files.')) ?>, keeps: <?= json_encode(__('Only the installed app and database structure. You will be taken to setup.')) ?> },
                        reset_properties: { label: <?= json_encode(__('Property Data')) ?>, wipes: <?= json_encode(__('Properties, property photos, tenancies, leases and lease documents, tickets/comments/files, payments, preventive maintenance, guest chats, and applications tied to properties.')) ?>, keeps: <?= json_encode(__('User accounts, staff settings, resources, and data not tied to properties.')) ?> },
                        reset_tenants: { label: <?= json_encode(__('Tenant Data')) ?>, wipes: <?= json_encode(__('Tenant-only accounts and their related tenancies, leases, payments, tickets/comments/files, messages, notifications, presence, and password reset tokens.')) ?>, keeps: <?= json_encode(__('Staff/admin accounts and property records.')) ?> },
                        reset_staff: { label: <?= json_encode(__('Staff Data')) ?>, wipes: <?= json_encode(__('Staff accounts (except your admin account) and their messages, notifications, presence, and password reset tokens.')) ?>, keeps: <?= json_encode(__('Your admin account. Business records are kept; ownership/assignment is reassigned where needed.')) ?> },
                        reset_leases: { label: <?= json_encode(__('Lease Data')) ?>, wipes: <?= json_encode(__('All leases and uploaded lease documents/files.')) ?>, keeps: <?= json_encode(__('Properties, tenants, tickets, payments, and other data.')) ?> },
                        reset_tickets: { label: <?= json_encode(__('Ticket Data')) ?>, wipes: <?= json_encode(__('All tickets, ticket comments, and ticket photo/document uploads.')) ?>, keeps: <?= json_encode(__('Properties, tenants, leases, payments, and other data.')) ?> },
                        reset_resources: { label: <?= json_encode(__('Resource Data')) ?>, wipes: <?= json_encode(__('All resources and uploaded resource files.')) ?>, keeps: <?= json_encode(__('All other data.')) ?> }
                    };

                    function syncEverythingState() {
                        var isAll = !!(all && all.checked);
                        items.forEach(function(cb) {
                            cb.disabled = isAll;
                            var label = cb.closest('label');
                            if (label) {
                                label.classList.toggle('opacity-60', isAll);
                                label.classList.toggle('cursor-not-allowed', isAll);
                            }
                        });
                        if (everythingNote) everythingNote.classList.toggle('hidden', !isAll);
                        if (triggerBtn) triggerBtn.textContent = isAll ? <?= json_encode(__('Erase Everything...')) ?> : <?= json_encode(__('Reset Selected Data')) ?>;
                    }

                    if (all) {
                        all.addEventListener('change', function() {
                            if (all.checked) {
                                items.forEach(function(cb) { cb.checked = true; });
                            } else {
                                items.forEach(function(cb) { cb.checked = false; });
                            }
                            syncEverythingState();
                        });
                    }
                    items.forEach(function(cb) {
                        cb.addEventListener('change', function() {
                            if (all && all.checked) {
                                all.checked = false;
                            }
                            syncEverythingState();
                        });
                    });
                    syncEverythingState();

                    function selectedKeys() {
                        if (all && all.checked) return ['reset_all'];
                        return items.filter(function(cb) { return cb.checked; }).map(function(cb) { return cb.name; });
                    }

                    function focusable() {
                        if (!modal) return [];
                        return Array.prototype.slice.call(modal.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'))
                            .filter(function(el) { return !el.disabled && !el.classList.contains('hidden') && el.offsetParent !== null; });
                    }

                    function openModal(keys) {
                        list.innerHTML = '';
                        keys.forEach(function(key) {
                            var scope = scopes[key];
                            if (!scope) return;
                            var li = document.createElement('li');
                            li.textContent = scope.label + ': ' + scope.wipes;
                            list.appendChild(li);
                        });
                        var isAll = keys.indexOf('reset_all') !== -1;
                        msg.textContent = isAll
                            ? <?= json_encode(__('This will permanently erase this Turtle installation\'s data. This cannot be undone.')) ?>
                            : <?= json_encode(__('This cannot be undone. The selected data will be permanently removed.')) ?>;
                        kept.textContent = isAll ? (<?= json_encode(__('Kept: ')) ?> + scopes.reset_all.keeps) : (<?= json_encode(__('Kept: ')) ?> + (keys.length === 1 && scopes[keys[0]] ? scopes[keys[0]].keeps : <?= json_encode(__('Anything not listed above.')) ?>));
                        typedWrap.classList.toggle('hidden', !isAll);
                        typed.value = '';
                        submitBtn.disabled = isAll;
                        submitBtn.textContent = isAll ? <?= json_encode(__('Type RESET to enable')) ?> : <?= json_encode(__('Yes, reset selected data')) ?>;
                        lastFocus = document.activeElement;
                        modal.classList.remove('hidden');
                        modal.setAttribute('aria-hidden', 'false');
                        setTimeout(function() {
                            if (isAll) { typed.focus(); }
                            else { submitBtn.focus(); }
                        }, 0);
                    }

                    function closeModal() {
                        modal.classList.add('hidden');
                        modal.setAttribute('aria-hidden', 'true');
                        confirmed = false;
                        if (lastFocus && typeof lastFocus.focus === 'function') {
                            lastFocus.focus();
                        }
                    }

                    if (typed) {
                        typed.addEventListener('input', function() {
                            var ok = typed.value === 'RESET';
                            submitBtn.disabled = !ok;
                            submitBtn.textContent = ok ? <?= json_encode(__('Erase everything')) ?> : <?= json_encode(__('Type RESET to enable')) ?>;
                        });
                    }

                    form.addEventListener('submit', function(e) {
                        if (confirmed) return;
                        var keys = selectedKeys();
                        if (keys.length === 0) {
                            e.preventDefault();
                            window.alert(<?= json_encode(__('Select at least one data type to reset.')) ?>);
                            return;
                        }
                        e.preventDefault();
                        openModal(keys);
                    });

                    submitBtn.addEventListener('click', function() {
                        var keys = selectedKeys();
                        if (keys.indexOf('reset_all') !== -1 && typed.value !== 'RESET') return;
                        confirmed = true;
                        closeModal();
                        if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
                    });
                    cancelBtn.addEventListener('click', closeModal);
                    backdrop.addEventListener('click', closeModal);
                    document.addEventListener('keydown', function(e) {
                        if (!modal || modal.classList.contains('hidden')) return;
                        if (e.key === 'Escape') {
                            e.preventDefault();
                            closeModal();
                            return;
                        }
                        if (e.key === 'Tab') {
                            var nodes = focusable();
                            if (nodes.length === 0) return;
                            var first = nodes[0];
                            var last = nodes[nodes.length - 1];
                            if (e.shiftKey && document.activeElement === first) {
                                e.preventDefault(); last.focus();
                            } else if (!e.shiftKey && document.activeElement === last) {
                                e.preventDefault(); first.focus();
                            }
                        }
                    });
                })();
                </script>
            </div>
        <?php endif; ?>
    </div>
</div>
