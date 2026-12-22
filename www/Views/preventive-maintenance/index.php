<?php
$canCreate = can('preventive_maintenance.create');
$canEdit = can('preventive_maintenance.edit');
$canArchive = can('preventive_maintenance.archive');
$canRestore = can('preventive_maintenance.restore');
$canDelete = can('preventive_maintenance.delete');
$showActions = false;
foreach (($items ?? []) as $pmItem) {
    $pmArchived = !empty($pmItem['archived_at']);
    if (!$pmArchived && $canEdit) { $showActions = true; break; }
    if (!$pmArchived && $canArchive) { $showActions = true; break; }
    if ($pmArchived && $canRestore) { $showActions = true; break; }
    if ($canDelete) { $showActions = true; break; }
}
?>
<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= __('Preventive Maintenance') ?></h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1"><?= __('Track maintenance items and upcoming service dates for your properties.') ?></p>
    </div>
    <div class="flex items-center gap-3">
        <?php if ($canArchive || $canRestore): ?>
            <a href="/preventive-maintenance<?= $showArchived ? '' : '?show_archived=1' ?>" class="text-sm <?= $showArchived ? 'bg-blue-100 text-blue-700' : 'text-gray-600 hover:text-gray-700' ?> px-3 py-1.5 rounded-lg border transition" data-tooltip="<?= __('Show or hide archived') ?>">
                <?= $showArchived ? __('Showing archived') : __('Show archived') ?>
            </a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <a href="/preventive-maintenance/create" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium"><?= __('Add Item') ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="bg-white dark:bg-slate-900 rounded-lg shadow overflow-hidden">
    <?php if (empty($items)): ?>
        <div class="p-8 text-center text-gray-500 dark:text-gray-400"><?= __('No preventive maintenance items found.') ?></div>
    <?php else: ?>
        <div class="md:hidden divide-y divide-gray-200 dark:divide-slate-700">
            <?php foreach ($items as $item): ?>
                <?php
                    $isArchived = !empty($item['archived_at']);
                    $next = (string)($item['next_service_date'] ?? '');
                    $isOverdue = !$isArchived && $next !== '' && $next < date('Y-m-d');
                    $isDueSoon = !$isArchived && $next !== '' && $next >= date('Y-m-d') && $next <= date('Y-m-d', strtotime('+14 days'));
                ?>
                <div class="p-4 space-y-2 <?= $isArchived ? 'opacity-60' : '' ?>">
                    <div class="flex items-start justify-between gap-3">
                        <a href="/preventive-maintenance/<?= (int)$item['id'] ?>" class="font-medium text-blue-600 hover:underline break-words"><?= h($item['title']) ?></a>
                        <?php if ($isArchived): ?>
                            <span class="shrink-0 inline-flex px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700 dark:bg-slate-800 dark:text-gray-300"><?= __('Archived') ?></span>
                        <?php else: ?>
                            <span class="shrink-0 inline-flex px-2 py-1 text-xs rounded-full bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300"><?= __('Active') ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="text-sm text-gray-600 dark:text-gray-300 break-words"><span class="text-gray-500 dark:text-gray-400"><?= __('Property') ?>:</span> <?= h($item['property_name']) ?></div>
                    <div class="text-sm text-gray-600 dark:text-gray-300">
                        <span class="text-gray-500 dark:text-gray-400"><?= __('Next Service') ?>:</span>
                        <?php if ($next !== ''): ?>
                            <span class="<?= $isOverdue ? 'text-red-600 font-medium' : ($isDueSoon ? 'text-yellow-600 dark:text-yellow-400 font-medium' : 'text-gray-700 dark:text-gray-300') ?>">
                                <?= h($next) ?>
                            </span>
                            <?php if ($isOverdue): ?>
                                <span class="ml-1 text-xs text-red-600">(<?= __('Overdue') ?>)</span>
                            <?php elseif ($isDueSoon): ?>
                                <span class="ml-1 text-xs text-yellow-600 dark:text-yellow-400">(<?= __('Due soon') ?>)</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-gray-400">—</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($item['initial_service_date'])): ?>
                        <div class="text-sm text-gray-600 dark:text-gray-300"><span class="text-gray-500 dark:text-gray-400"><?= __('Initial Service') ?>:</span> <?= h($item['initial_service_date']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($item['description'])): ?>
                        <div class="text-xs text-gray-500 dark:text-gray-400 break-words"><?= h(mb_strimwidth((string)$item['description'], 0, 100, '…')) ?></div>
                    <?php endif; ?>
                    <div class="flex flex-wrap gap-3 pt-1">
                        <?php if ($canEdit && !$isArchived): ?>
                            <a href="/preventive-maintenance/<?= (int)$item['id'] ?>/edit" class="text-blue-600 hover:underline text-sm"><?= __('Edit') ?></a>
                        <?php endif; ?>
                        <?php if ($canArchive && !$isArchived): ?>
                            <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/delete" class="inline" onsubmit="return confirm('<?= h(__('Archive this item?')) ?>')">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" class="text-orange-700 dark:text-orange-400 hover:underline text-sm"><?= __('Archive') ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canRestore && $isArchived): ?>
                            <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/restore" class="inline">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" class="text-green-700 dark:text-green-400 hover:underline text-sm"><?= __('Restore') ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/hard-delete" class="inline" onsubmit="return confirm('<?= h(__('Permanently delete this item? This cannot be undone.')) ?>')">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" class="text-red-700 dark:text-red-400 hover:underline text-sm"><?= __('Delete') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="hidden md:block overflow-x-auto">
            <table class="w-full divide-y divide-gray-200 dark:divide-slate-700">
                <thead class="bg-gray-50 dark:bg-slate-800">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-full"><?= __('Item') ?></th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap"><?= __('Property') ?></th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap"><?= __('Next Service') ?></th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap"><?= __('Initial Service') ?></th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap"><?= __('Status') ?></th>
                        <?php if ($showActions): ?><th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider whitespace-nowrap"><?= __('Actions') ?></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-slate-900 divide-y divide-gray-200 dark:divide-slate-700">
                    <?php foreach ($items as $item): ?>
                        <?php
                            $isArchived = !empty($item['archived_at']);
                            $next = (string)($item['next_service_date'] ?? '');
                            $isOverdue = !$isArchived && $next !== '' && $next < date('Y-m-d');
                            $isDueSoon = !$isArchived && $next !== '' && $next >= date('Y-m-d') && $next <= date('Y-m-d', strtotime('+14 days'));
                        ?>
                        <tr class="<?= $isArchived ? 'opacity-60' : '' ?>">
                            <td class="px-4 py-3">
                                <a href="/preventive-maintenance/<?= (int)$item['id'] ?>" class="font-medium text-blue-600 hover:underline"><?= h($item['title']) ?></a>
                                <?php if (!empty($item['description'])): ?>
                                    <div class="text-xs text-gray-500 truncate max-w-xs"><?= h(mb_strimwidth((string)$item['description'], 0, 80, '…')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300 whitespace-nowrap"><?= h($item['property_name']) ?></td>
                            <td class="px-4 py-3 text-sm whitespace-nowrap">
                                <?php if ($next !== ''): ?>
                                    <span class="<?= $isOverdue ? 'text-red-600 font-medium' : ($isDueSoon ? 'text-yellow-600 dark:text-yellow-400 font-medium' : 'text-gray-700 dark:text-gray-300') ?>">
                                        <?= h($next) ?>
                                    </span>
                                    <?php if ($isOverdue): ?>
                                        <span class="ml-1 text-xs text-red-600">(<?= __('Overdue') ?>)</span>
                                    <?php elseif ($isDueSoon): ?>
                                        <span class="ml-1 text-xs text-yellow-600 dark:text-yellow-400">(<?= __('Due soon') ?>)</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-gray-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300 whitespace-nowrap"><?= h($item['initial_service_date'] ?? '') ?></td>
                            <td class="px-4 py-3 text-sm whitespace-nowrap">
                                <?php if ($isArchived): ?>
                                    <span class="inline-flex px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700 dark:bg-slate-800 dark:text-gray-300"><?= __('Archived') ?></span>
                                <?php else: ?>
                                    <span class="inline-flex px-2 py-1 text-xs rounded-full bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300"><?= __('Active') ?></span>
                                <?php endif; ?>
                            </td>
<?php if ($showActions): ?>                            <td class="px-4 py-3 text-sm text-right space-x-2 whitespace-nowrap">
                                <?php if ($canEdit && !$isArchived): ?>
                                    <a href="/preventive-maintenance/<?= (int)$item['id'] ?>/edit" class="text-blue-600 hover:underline"><?= __('Edit') ?></a>
                                <?php endif; ?>
                                <?php if ($canArchive && !$isArchived): ?>
                                    <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/delete" class="inline" onsubmit="return confirm('<?= h(__('Archive this item?')) ?>')">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" class="text-orange-700 dark:text-orange-400 hover:underline"><?= __('Archive') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canRestore && $isArchived): ?>
                                    <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/restore" class="inline">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" class="text-green-700 dark:text-green-400 hover:underline"><?= __('Restore') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/hard-delete" class="inline" onsubmit="return confirm('<?= h(__('Permanently delete this item? This cannot be undone.')) ?>')">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" class="text-red-700 dark:text-red-400 hover:underline"><?= __('Delete') ?></button>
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
