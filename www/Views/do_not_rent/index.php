<?php $user = $user ?? \App\Core\Auth::instance()->user(); ?>
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800"><?= __('Do Not Rent List') ?></h1>
    <?php if (can('resources.create')): ?>
        <a href="/do-not-rent/create" data-tooltip="<?= __('Add to Do Not Rent List') ?>" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700 text-sm font-medium"><?= __('Add Entry') ?></a>
    <?php endif; ?>
</div>

<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (empty($entries)): ?>
        <div class="p-6 text-center text-gray-500"><?= __('No entries added yet.') ?></div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Name') ?></th>
                        <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('ID') ?></th>
                        <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Comment') ?></th>
                        <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Added by') ?></th>
                        <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Created') ?></th>
                        <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Actions') ?></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($entries as $entry): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 text-sm font-medium text-gray-800"><?= h($entry['name']) ?></td>
                            <td class="px-6 py-4 text-sm text-gray-600">
                                <?php if (!empty($entry['id_file_path'])): ?>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="/do-not-rent/<?= (int)$entry['id'] ?>/view" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline"><?= __('View ID') ?></a>
                                        <a href="/do-not-rent/<?= (int)$entry['id'] ?>/download" class="text-gray-600 hover:underline"><?= __('Download ID') ?></a>
                                    </div>
                                <?php else: ?>
                                    <span class="text-gray-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-600 whitespace-pre-wrap"><?php if (!empty($entry['comment'])): ?><?= h($entry['comment']) ?><?php else: ?><span class="text-gray-400">—</span><?php endif; ?></td>
                            <td class="px-6 py-4 text-sm text-gray-600"><?= h($entry['created_by_name']) ?></td>
                            <td class="px-6 py-4 text-sm text-gray-600">
                                <?= h(display_time($entry['created_at'], 'M j, Y')) ?>
                                <?php if ($entry['updated_at'] && $entry['updated_at'] !== $entry['created_at']): ?>
                                    <div class="text-xs text-gray-400"><?= __('Last updated') ?> <?= h(display_time($entry['updated_at'], 'M j, Y')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 space-x-2">
                                <?php $canModifyEntry = $user !== null && can_modify_resource($entry, $user); ?>
                                <?php if ((can('resources.edit') || can('resources.delete')) && $canModifyEntry): ?>
                                    <?php if (can('resources.edit')): ?>
                                        <a href="/do-not-rent/<?= (int)$entry['id'] ?>/edit" class="text-blue-600 hover:underline text-sm" data-tooltip="<?= __('Edit this item') ?>"><?= __('Edit') ?></a>
                                    <?php endif; ?>
                                    <?php if (can('resources.delete')): ?>
                                        <form method="POST" action="/do-not-rent/<?= (int)$entry['id'] ?>/delete" class="inline" data-confirm="<?= __('Delete this Do Not Rent entry?') ?>">
                                            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                            <button type="submit" class="text-red-600 hover:underline text-sm" data-tooltip="<?= __('Delete this item permanently') ?>"><?= __('Delete') ?></button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
