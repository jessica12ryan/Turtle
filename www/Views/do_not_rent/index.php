<?php
$user = $user ?? \App\Core\Auth::instance()->user();
$canViewId = can('dnr.view_id');
$canViewComments = can('dnr.view_comments');
?>
<div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
    <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= __('Do Not Rent List') ?></h1>
    <?php if (can('dnr.create')): ?>
        <a href="/do-not-rent/create" data-tooltip="<?= __('Add to Do Not Rent List') ?>" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium w-fit"><?= __('Add Entry') ?></a>
    <?php endif; ?>
</div>

<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (empty($entries)): ?>
        <div class="p-6 text-center text-gray-500"><?= __('No entries added yet.') ?></div>
    <?php else: ?>
        <?php
        $showActions = false;
        if (can('dnr.edit') || can('dnr.delete')) {
            foreach ($entries as $entry) {
                $canModifyEntry = $user !== null && can_modify_resource($entry, $user);
                if ($canModifyEntry) { $showActions = true; break; }
            }
        }
        ?>
        <div class="md:hidden divide-y divide-gray-200">
            <?php foreach ($entries as $entry): ?>
                <div class="p-4 space-y-2">
                    <div class="text-sm font-medium text-gray-800 break-words"><?= h($entry['name']) ?></div>
                    <?php if ($canViewId): ?>
                        <div class="text-sm text-gray-600">
                            <span class="text-gray-500"><?= __('ID') ?>:</span>
                            <?php if (!empty($entry['id_file_path'])): ?>
                                <span class="inline-flex flex-wrap items-center gap-2 ml-1">
                                    <a href="/do-not-rent/<?= (int)$entry['id'] ?>/view" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline"><?= __('View') ?></a>
                                    <a href="/do-not-rent/<?= (int)$entry['id'] ?>/download" class="text-gray-600 hover:underline"><?= __('Download') ?></a>
                                </span>
                            <?php else: ?>
                                <span class="text-gray-400 ml-1">—</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($canViewComments): ?>
                        <div class="text-sm text-gray-600 whitespace-pre-wrap break-words"><span class="text-gray-500"><?= __('Comment') ?>:</span> <?php if (!empty($entry['comment'])): ?><?= h($entry['comment']) ?><?php else: ?><span class="text-gray-400">—</span><?php endif; ?></div>
                    <?php endif; ?>
                    <div class="text-sm text-gray-600 break-words"><span class="text-gray-500"><?= __('Added by') ?>:</span> <?= h($entry['created_by_name']) ?></div>
                    <div class="text-sm text-gray-600">
                        <span class="text-gray-500"><?= __('Created') ?>:</span> <?= h(display_time($entry['created_at'], 'M j, Y')) ?>
                        <?php if ($entry['updated_at'] && $entry['updated_at'] !== $entry['created_at']): ?>
                            <div class="text-xs text-gray-400 mt-0.5"><?= __('Last updated') ?> <?= h(display_time($entry['updated_at'], 'M j, Y')) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="flex flex-wrap gap-3 pt-1">
                        <?php $canModifyEntry = $user !== null && can_modify_resource($entry, $user); ?>
                        <?php if ((can('dnr.edit') || can('dnr.delete')) && $canModifyEntry): ?>
                            <?php if (can('dnr.edit')): ?>
                                <a href="/do-not-rent/<?= (int)$entry['id'] ?>/edit" class="text-blue-600 hover:underline text-sm" data-tooltip="<?= __('Edit this item') ?>"><?= __('Edit') ?></a>
                            <?php endif; ?>
                            <?php if (can('dnr.delete')): ?>
                                <form method="POST" action="/do-not-rent/<?= (int)$entry['id'] ?>/delete" class="inline" data-confirm="<?= __('Delete this Do Not Rent entry?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" class="text-red-700 dark:text-red-400 hover:underline text-sm" data-tooltip="<?= __('Delete this item permanently') ?>"><?= __('Delete') ?></button>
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
                        <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Name') ?></th>
                        <?php if ($canViewId): ?>
                            <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('ID') ?></th>
                        <?php endif; ?>
                        <?php if ($canViewComments): ?>
                            <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Comment') ?></th>
                        <?php endif; ?>
                        <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Added by') ?></th>
                        <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Created') ?></th>
                        <?php if ($showActions): ?><th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Actions') ?></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($entries as $entry): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 text-sm font-medium text-gray-800"><?= h($entry['name']) ?></td>
                            <?php if ($canViewId): ?>
                                <td class="px-6 py-4 text-sm text-gray-600">
                                    <?php if (!empty($entry['id_file_path'])): ?>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <a href="/do-not-rent/<?= (int)$entry['id'] ?>/view" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline"><?= __('View') ?></a>
                                            <a href="/do-not-rent/<?= (int)$entry['id'] ?>/download" class="text-gray-600 hover:underline"><?= __('Download') ?></a>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-gray-400">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <?php if ($canViewComments): ?>
                                <td class="px-6 py-4 text-sm text-gray-600 whitespace-pre-wrap"><?php if (!empty($entry['comment'])): ?><?= h($entry['comment']) ?><?php else: ?><span class="text-gray-400">—</span><?php endif; ?></td>
                            <?php endif; ?>
                            <td class="px-6 py-4 text-sm text-gray-600"><?= h($entry['created_by_name']) ?></td>
                            <td class="px-6 py-4 text-sm text-gray-600">
                                <?= h(display_time($entry['created_at'], 'M j, Y')) ?>
                                <?php if ($entry['updated_at'] && $entry['updated_at'] !== $entry['created_at']): ?>
                                    <div class="text-xs text-gray-400"><?= __('Last updated') ?> <?= h(display_time($entry['updated_at'], 'M j, Y')) ?></div>
                                <?php endif; ?>
                            </td>
<?php if ($showActions): ?>                            <td class="px-6 py-4 space-x-2">
                                <?php $canModifyEntry = $user !== null && can_modify_resource($entry, $user); ?>
                                <?php if ((can('dnr.edit') || can('dnr.delete')) && $canModifyEntry): ?>
                                    <?php if (can('dnr.edit')): ?>
                                        <a href="/do-not-rent/<?= (int)$entry['id'] ?>/edit" class="text-blue-600 hover:underline text-sm" data-tooltip="<?= __('Edit this item') ?>"><?= __('Edit') ?></a>
                                    <?php endif; ?>
                                    <?php if (can('dnr.delete')): ?>
                                        <form method="POST" action="/do-not-rent/<?= (int)$entry['id'] ?>/delete" class="inline" data-confirm="<?= __('Delete this Do Not Rent entry?') ?>">
                                            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                            <button type="submit" class="text-red-700 dark:text-red-400 hover:underline text-sm" data-tooltip="<?= __('Delete this item permanently') ?>"><?= __('Delete') ?></button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
