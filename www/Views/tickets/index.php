<div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
    <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= __('Tickets') ?></h1>
    <div class="flex flex-wrap items-center gap-3">
        <?php if (can('tickets.archive') || can('tickets.restore')): ?>
            <a href="/tickets?show_archived=<?= $showArchived ? '0' : '1' ?>" data-tooltip="<?= __('Show or hide archived') ?>" class="text-sm <?= $showArchived ? 'bg-blue-100 text-blue-700' : 'text-gray-600 hover:text-gray-700' ?> px-3 py-1.5 rounded-lg border transition">
                <?= $showArchived ? __('Showing archived') : __('Show archived') ?>
            </a>
        <?php endif; ?>
        <?php if (can('tickets.create')): ?>
            <a href="/tickets/create" data-tooltip="<?= __('Add new') ?>" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium"><?= __('New Ticket') ?></a>
        <?php endif; ?>
    </div>
</div>
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (empty($tickets)): ?>
        <div class="p-6 text-center text-gray-500"><?= __('No tickets found.') ?></div>
    <?php else: ?>
        <?php
        $showActions = can('tickets.delete');
        if (!$showActions) {
            foreach ($tickets as $ticket) {
                if (!$ticket['archived_at'] && can('tickets.archive')) { $showActions = true; break; }
                if ($ticket['archived_at'] && can('tickets.restore')) { $showActions = true; break; }
            }
        }
        ?>
        <div class="md:hidden divide-y divide-gray-200">
            <?php foreach ($tickets as $ticket): ?>
                <div class="p-4 space-y-2 <?= $ticket['archived_at'] ? 'opacity-60' : '' ?>">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="/tickets/<?= $ticket['id'] ?>" data-tooltip="<?= __('View this item') ?>" class="text-blue-600 hover:underline font-medium break-words"><?= h($ticket['subject']) ?></a>
                            <?php if ($ticket['archived_at']): ?>
                                <span class="ml-1 text-xs bg-red-100 text-red-800 px-2 py-0.5 rounded"><?= __('Archived') ?></span>
                            <?php endif; ?>
                        </div>
                        <span class="shrink-0 px-2 py-1 text-xs rounded-full <?= $ticket['priority'] === 'emergency' ? 'bg-red-100 text-red-800' : ($ticket['priority'] === 'high' ? 'bg-orange-100 text-orange-800' : ($ticket['priority'] === 'medium' ? 'bg-yellow-100 text-yellow-800' : 'bg-gray-100 text-gray-800')) ?>"><?= ucfirst($ticket['priority']) ?></span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <span class="px-2 py-1 text-xs rounded-full <?= $ticket['status'] === 'open' ? 'bg-yellow-100 text-yellow-800' : ($ticket['status'] === 'in_progress' ? 'bg-blue-100 text-blue-800' : ($ticket['status'] === 'awaiting_parts' ? 'bg-purple-100 text-purple-800' : ($ticket['status'] === 'awaiting_contractor' ? 'bg-indigo-100 text-indigo-800' : ($ticket['status'] === 'awaiting_tenant' ? 'bg-amber-100 text-amber-800' : ($ticket['status'] === 'closed' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'))))) ?>"><?= ucfirst(str_replace('_', ' ', $ticket['status'])) ?></span>
                    </div>
                    <div class="text-sm text-gray-600 break-words"><span class="text-gray-500"><?= __('Property') ?>:</span> <?= h($ticket['property_name']) ?></div>
                    <div class="text-sm text-gray-600 break-words"><span class="text-gray-500"><?= __('Tenant') ?>:</span> <?= h($ticket['tenant_name']) ?></div>
                    <div class="text-sm text-gray-600 break-words"><span class="text-gray-500"><?= __('Assigned To') ?>:</span> <?= h($ticket['assignee_name'] ?? __('Unassigned')) ?></div>
                    <div class="flex flex-wrap gap-3 pt-1">
                        <?php if (!$ticket['archived_at']): ?>
                            <?php if (can('tickets.archive')): ?>
                                <form method="POST" action="/tickets/<?= $ticket['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will archive this ticket. Continue?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Archive this item') ?>" class="text-orange-700 dark:text-orange-400 hover:underline text-sm"><?= __('Archive') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if (can('tickets.delete')): ?>
                                <form method="POST" action="/tickets/<?= $ticket['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this ticket and all associated data. This action cannot be undone. Continue?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-700 dark:text-red-400 hover:underline text-sm"><?= __('Delete') ?></button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if (can('tickets.restore')): ?>
                                <form method="POST" action="/tickets/<?= $ticket['id'] ?>/restore" class="inline">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Restore this item') ?>" class="text-green-700 dark:text-green-400 hover:underline text-sm"><?= __('Restore') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if (can('tickets.delete')): ?>
                                <form method="POST" action="/tickets/<?= $ticket['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this ticket and all associated data. This action cannot be undone. Continue?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-700 dark:text-red-400 hover:underline text-sm"><?= __('Delete') ?></button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="hidden md:block overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Subject') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Property') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Tenant') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Status') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Priority') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Assigned To') ?></th>
                    <?php if ($showActions): ?><th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Actions') ?></th><?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($tickets as $ticket): ?>
                    <tr class="hover:bg-gray-50 <?= $ticket['archived_at'] ? 'opacity-60' : '' ?>">
                        <td class="px-6 py-4">
                            <a href="/tickets/<?= $ticket['id'] ?>" data-tooltip="<?= __('View this item') ?>" class="text-blue-600 hover:underline font-medium"><?= h($ticket['subject']) ?></a>
                            <?php if ($ticket['archived_at']): ?>
                                <span class="text-xs bg-red-100 text-red-800 px-2 py-0.5 rounded ml-1"><?= __('Archived') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-600"><?= h($ticket['property_name']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600"><?= h($ticket['tenant_name']) ?></td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-1 text-xs rounded-full <?= $ticket['status'] === 'open' ? 'bg-yellow-100 text-yellow-800' : ($ticket['status'] === 'in_progress' ? 'bg-blue-100 text-blue-800' : ($ticket['status'] === 'awaiting_parts' ? 'bg-purple-100 text-purple-800' : ($ticket['status'] === 'awaiting_contractor' ? 'bg-indigo-100 text-indigo-800' : ($ticket['status'] === 'awaiting_tenant' ? 'bg-amber-100 text-amber-800' : ($ticket['status'] === 'closed' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'))))) ?>"><?= ucfirst(str_replace('_', ' ', $ticket['status'])) ?></span>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-1 text-xs rounded-full <?= $ticket['priority'] === 'emergency' ? 'bg-red-100 text-red-800' : ($ticket['priority'] === 'high' ? 'bg-orange-100 text-orange-800' : ($ticket['priority'] === 'medium' ? 'bg-yellow-100 text-yellow-800' : 'bg-gray-100 text-gray-800')) ?>"><?= ucfirst($ticket['priority']) ?></span>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-600"><?= h($ticket['assignee_name'] ?? __('Unassigned')) ?></td>
<?php if ($showActions): ?>
                        <td class="px-6 py-4 space-x-2 whitespace-nowrap">
                            <?php if (!$ticket['archived_at']): ?>
                                <?php if (can('tickets.archive')): ?>
                                    <form method="POST" action="/tickets/<?= $ticket['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will archive this ticket. Continue?') ?>">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" data-tooltip="<?= __('Archive this item') ?>" class="text-orange-700 dark:text-orange-400 hover:underline text-sm"><?= __('Archive') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if (can('tickets.delete')): ?>
                                    <form method="POST" action="/tickets/<?= $ticket['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this ticket and all associated data. This action cannot be undone. Continue?') ?>">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-700 dark:text-red-400 hover:underline text-sm"><?= __('Delete') ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if (can('tickets.restore')): ?>
                                    <form method="POST" action="/tickets/<?= $ticket['id'] ?>/restore" class="inline">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" data-tooltip="<?= __('Restore this item') ?>" class="text-green-700 dark:text-green-400 hover:underline text-sm"><?= __('Restore') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if (can('tickets.delete')): ?>
                                    <form method="POST" action="/tickets/<?= $ticket['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this ticket and all associated data. This action cannot be undone. Continue?') ?>">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-700 dark:text-red-400 hover:underline text-sm"><?= __('Delete') ?></button>
                                    </form>
                                <?php endif; ?>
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
