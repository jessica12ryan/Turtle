<div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
    <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= __('Applications') ?></h1>
    <div class="flex flex-wrap items-center gap-2">
        <?php if (can('applications.view')): ?>
            <?php
                // Preserve other filter states when toggling one, consistent with show_archived
                $baseParams = [];
                if ($showArchived) $baseParams['show_archived'] = 1;
                if ($showApproved) $baseParams['show_approved'] = 1;
                if ($showRejected) $baseParams['show_rejected'] = 1;
                $archivedParams = $baseParams;
                if ($showArchived) unset($archivedParams['show_archived']); else $archivedParams['show_archived'] = 1;
                $approvedParams = $baseParams;
                if ($showApproved) unset($approvedParams['show_approved']); else $approvedParams['show_approved'] = 1;
                $rejectedParams = $baseParams;
                if ($showRejected) unset($rejectedParams['show_rejected']); else $rejectedParams['show_rejected'] = 1;
                $archivedUrl = '/applications' . ($archivedParams ? '?' . http_build_query($archivedParams) : '');
                $approvedUrl = '/applications' . ($approvedParams ? '?' . http_build_query($approvedParams) : '');
                $rejectedUrl = '/applications' . ($rejectedParams ? '?' . http_build_query($rejectedParams) : '');
            ?>
            <?php if (can('applications.archive') || can('applications.restore')): ?>
                <a href="<?= h($archivedUrl) ?>" class="text-sm <?= $showArchived ? 'bg-blue-100 text-blue-700' : 'text-gray-600 hover:text-gray-700' ?> px-3 py-1.5 rounded-lg border transition" data-tooltip="<?= __('Show or hide archived') ?>">
                    <?= $showArchived ? __('Showing archived') : __('Show archived') ?>
                </a>
            <?php endif; ?>
            <a href="<?= h($approvedUrl) ?>" class="text-sm <?= $showApproved ? 'bg-blue-100 text-blue-700' : 'text-gray-600 hover:text-gray-700' ?> px-3 py-1.5 rounded-lg border transition" data-tooltip="<?= __('Show or hide approved') ?>">
                <?= $showApproved ? __('Showing approved') : __('Show approved') ?>
            </a>
            <a href="<?= h($rejectedUrl) ?>" class="text-sm <?= $showRejected ? 'bg-blue-100 text-blue-700' : 'text-gray-600 hover:text-gray-700' ?> px-3 py-1.5 rounded-lg border transition" data-tooltip="<?= __('Show or hide rejected') ?>">
                <?= $showRejected ? __('Showing rejected') : __('Show rejected') ?>
            </a>
        <?php endif; ?>
    </div>
</div>
<div class="bg-white dark:bg-slate-800 rounded-lg shadow overflow-hidden">
    <?php if (empty($applications)): ?>
        <div class="p-6 text-center text-gray-500 dark:text-gray-400"><?= __('No applications found.') ?></div>
    <?php else: ?>
        <?php
        $showActions = false;
        $isAdminUser = is_admin_user($user ?? \App\Core\Auth::instance()->user());
        foreach ($applications as $app) {
            if (!empty($app['archived_at'])) {
                if (can('applications.restore') || $isAdminUser) { $showActions = true; break; }
            } else {
                if (can('applications.archive') || $isAdminUser) { $showActions = true; break; }
            }
        }
        ?>
        <div class="md:hidden divide-y divide-gray-200 dark:divide-gray-700">
            <?php foreach ($applications as $app): ?>
                <?php $data = json_decode($app['data'], true); ?>
                <?php $status = $app['status']; ?>
                <?php $dnrMatches = $dnrMatchesByAppId[(int)$app['id']] ?? []; ?>
                <?php $dnrSeverity = application_dnr_highest_severity($dnrMatches); ?>
                <?php $dnrTooltip = application_dnr_match_summary($dnrMatches); ?>
                <?php $isUnseen = empty($app['seen_at']) && empty($app['archived_at']); ?>
                <div class="p-4 space-y-2 <?= $app['archived_at'] ? 'opacity-60' : '' ?>">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-xs text-gray-500 dark:text-gray-400">#<?= $app['id'] ?></div>
                            <div class="flex items-center gap-1.5 min-w-0">
                                <?php if ($isUnseen): ?>
                                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-blue-600 shrink-0" data-testid="application-unseen-dot" aria-label="<?= h(__('New')) ?>" title="<?= h(__('New')) ?>"></span>
                                <?php endif; ?>
                                <a href="/applications/<?= $app['id'] ?>" class="text-blue-600 dark:text-blue-400 hover:underline font-medium break-words">
                                    <?= h($data['primary_applicant']['first_name'] ?? '') ?> <?= h($data['primary_applicant']['last_name'] ?? '') ?>
                                </a>
                                <?php if ($dnrSeverity !== null && $dnrTooltip !== null): ?>
                                    <span class="inline-flex shrink-0 <?= $dnrSeverity === 'exact' ? 'text-red-600 dark:text-red-400' : 'text-yellow-600 dark:text-yellow-400' ?>" data-tooltip="<?= h($dnrTooltip) ?>" aria-label="<?= h($dnrTooltip) ?>">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/>
                                        </svg>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <?php if ($app['archived_at']): ?>
                                <span class="ml-1 text-xs bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200 px-2 py-0.5 rounded"><?= __('Archived') ?></span>
                            <?php endif; ?>
                        </div>
                        <span class="shrink-0 px-2 py-1 text-xs rounded-full <?= $status === 'new' ? 'bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200' : ($status === 'in_progress' ? 'bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200' : ($status === 'accepted' ? 'bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200' : ($status === 'rejected' ? 'bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200' : 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200'))) ?>">
                            <?= h(ucfirst(str_replace('_', ' ', $status))) ?>
                        </span>
                    </div>
                    <div class="text-sm text-gray-600 dark:text-gray-400 break-words"><span class="text-gray-500 dark:text-gray-400"><?= __('Property') ?>:</span> <?= h($app['property_name'] ?? '—') ?></div>
                    <div class="text-sm text-gray-600 dark:text-gray-400"><span class="text-gray-500 dark:text-gray-400"><?= __('Submitted') ?>:</span> <?= h(display_time($app['created_at'], 'M j, Y')) ?></div>
                    <div class="flex flex-wrap gap-3 pt-1">
                        <?php if (!$app['archived_at']): ?>
                            <?php if (can('applications.archive')): ?>
                                <form method="POST" action="/applications/<?= $app['id'] ?>/archive" class="inline" data-confirm="<?= __('Archive this application?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" class="text-orange-700 dark:text-orange-400 hover:underline text-sm" data-tooltip="<?= __('Archive this item') ?>"><?= __('Archive') ?></button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if (can('applications.restore')): ?>
                                <form method="POST" action="/applications/<?= $app['id'] ?>/restore" class="inline">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" class="text-green-700 dark:text-green-400 hover:underline text-sm" data-tooltip="<?= __('Restore this item') ?>"><?= __('Restore') ?></button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (is_admin_user($user ?? \App\Core\Auth::instance()->user())): ?>
                            <form method="POST" action="/applications/<?= $app['id'] ?>/delete" class="inline" data-confirm="<?= __('Permanently delete this application? This cannot be undone.') ?>">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" class="text-red-700 dark:text-red-400 hover:underline text-sm" data-tooltip="<?= __('Delete this item permanently') ?>"><?= __('Delete') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="hidden md:block overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('ID') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Applicant') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Property') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Submitted') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Status') ?></th>
                    <?php if ($showActions): ?><th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Actions') ?></th><?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                <?php foreach ($applications as $app): ?>
                    <?php $data = json_decode($app['data'], true); ?>
                    <?php $dnrMatches = $dnrMatchesByAppId[(int)$app['id']] ?? []; ?>
                    <?php $dnrSeverity = application_dnr_highest_severity($dnrMatches); ?>
                    <?php $dnrTooltip = application_dnr_match_summary($dnrMatches); ?>
                <?php $isUnseen = empty($app['seen_at']) && empty($app['archived_at']); ?>
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700 <?= $app['archived_at'] ? 'opacity-60' : '' ?>">
                        <td class="px-6 py-4 text-sm font-medium text-gray-900 dark:text-gray-200">#<?= $app['id'] ?></td>
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-1.5">
                                <?php if ($isUnseen): ?>
                                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-blue-600 shrink-0" data-testid="application-unseen-dot" aria-label="<?= h(__('New')) ?>" title="<?= h(__('New')) ?>"></span>
                                <?php endif; ?>
                                <a href="/applications/<?= $app['id'] ?>" class="text-blue-600 dark:text-blue-400 hover:underline font-medium">
                                    <?= h($data['primary_applicant']['first_name'] ?? '') ?> <?= h($data['primary_applicant']['last_name'] ?? '') ?>
                                </a>
                                <?php if ($dnrSeverity !== null && $dnrTooltip !== null): ?>
                                    <span class="inline-flex shrink-0 <?= $dnrSeverity === 'exact' ? 'text-red-600 dark:text-red-400' : 'text-yellow-600 dark:text-yellow-400' ?>" data-tooltip="<?= h($dnrTooltip) ?>" aria-label="<?= h($dnrTooltip) ?>">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/>
                                        </svg>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <?php if ($app['archived_at']): ?>
                                <span class="text-xs bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200 px-2 py-0.5 rounded ml-1"><?= __('Archived') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400"><?= h($app['property_name'] ?? '—') ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400"><?= h(display_time($app['created_at'], 'M j, Y')) ?></td>
                        <td class="px-6 py-4">
                            <?php $status = $app['status']; ?>
                            <span class="px-2 py-1 text-xs rounded-full <?= $status === 'new' ? 'bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200' : ($status === 'in_progress' ? 'bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200' : ($status === 'accepted' ? 'bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200' : ($status === 'rejected' ? 'bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200' : 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200'))) ?>">
                                <?= h(ucfirst(str_replace('_', ' ', $status))) ?>
                            </span>
                        </td>
<?php if ($showActions): ?>                        <td class="px-6 py-4 space-x-2 whitespace-nowrap">
                            <?php if (!$app['archived_at']): ?>
                                <?php if (can('applications.archive')): ?>
                                    <form method="POST" action="/applications/<?= $app['id'] ?>/archive" class="inline" data-confirm="<?= __('Archive this application?') ?>">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" class="text-orange-700 dark:text-orange-400 hover:underline text-sm" data-tooltip="<?= __('Archive this item') ?>"><?= __('Archive') ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if (can('applications.restore')): ?>
                                    <form method="POST" action="/applications/<?= $app['id'] ?>/restore" class="inline">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" class="text-green-700 dark:text-green-400 hover:underline text-sm" data-tooltip="<?= __('Restore this item') ?>"><?= __('Restore') ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if (is_admin_user($user ?? \App\Core\Auth::instance()->user())): ?>
                                <form method="POST" action="/applications/<?= $app['id'] ?>/delete" class="inline" data-confirm="<?= __('Permanently delete this application? This cannot be undone.') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" class="text-red-700 dark:text-red-400 hover:underline text-sm" data-tooltip="<?= __('Delete this item permanently') ?>"><?= __('Delete') ?></button>
                                </form>
                            <?php endif; ?>
                        </td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (isset($pagination)): ?>
            <?php include base_path('www/Views/partials/pagination.php'); ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
