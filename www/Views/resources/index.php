<?php $user = \App\Core\Auth::instance()->user(); ?>
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800"><?= __('Resources') ?></h1>
    <?php if (can('resources.create')): ?>
        <div class="flex items-center space-x-2">
            <?php if (!empty($isStaff)): ?>
                <a href="/resources/do-not-rent/create" data-tooltip="<?= __('Add to Do Not Rent List') ?>" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700 text-sm font-medium"><?= __('Add Do Not Rent Entry') ?></a>
            <?php endif; ?>
            <a href="/resources/create" data-tooltip="<?= __('Add new') ?>" class="bg-yellow-600 text-white px-4 py-2 rounded-lg hover:bg-yellow-700 text-sm font-medium"><?= __('Add Resource') ?></a>
        </div>
    <?php endif; ?>
</div>

<?php $hasDoNotRent = !empty($isStaff) && !empty($doNotRentEntries); ?>
<?php if (empty($generalLinks) && empty($staffLinks) && !$hasDoNotRent): ?>
    <div class="text-center py-12 text-gray-500"><?= __('No resources added yet.') ?></div>
<?php else: ?>
    <?php if (!empty($generalLinks)): ?>
        <h2 class="text-lg font-semibold text-gray-700 mb-3"><?= __('General Resources') ?></h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
            <?php foreach ($generalLinks as $link): ?>
                <div class="bg-white rounded-lg shadow p-5 hover:shadow-md transition">
                    <?php $isFileResource = !empty($link['file_path']); ?>
                    <?php if ($isFileResource): ?>
                        <a href="/resources/<?= (int)$link['id'] ?>/view" target="_blank" rel="noopener noreferrer" class="text-lg font-semibold text-blue-600 hover:underline flex items-center space-x-2">
                            <span><?= h($link['title']) ?></span>
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        </a>
                    <?php else: ?>
                        <a href="<?= h($link['url'] ?? '#') ?>" target="_blank" rel="noopener noreferrer" class="text-lg font-semibold text-blue-600 hover:underline flex items-center space-x-2">
                            <span><?= h($link['title']) ?></span>
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        </a>
                    <?php endif; ?>
                    <?php if ($isFileResource): ?>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <a href="/resources/<?= (int)$link['id'] ?>/view" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-2.5 py-1 rounded border border-blue-600 text-blue-600 hover:bg-blue-50 text-xs font-medium"><?= __('Open') ?></a>
                            <a href="/resources/<?= (int)$link['id'] ?>/download" class="inline-flex items-center px-2.5 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 text-xs font-medium"><?= __('Download') ?></a>
                        </div>
                    <?php endif; ?>
                    <?php if ($link['description']): ?>
                        <p class="text-sm text-gray-600 mt-2"><?= h($link['description']) ?></p>
                    <?php endif; ?>
                    <p class="text-xs text-gray-400 mt-2"><?= __('Added by') ?> <?= h($link['created_by_name']) ?></p>
                    <p class="text-xs text-gray-400"><?= __('Created') ?> <?= h(display_time($link['created_at'], 'M j, Y')) ?><?php if ($link['updated_at'] && $link['updated_at'] !== $link['created_at']): ?> &middot; <?= __('Last updated') ?> <?= h(display_time($link['updated_at'], 'M j, Y')) ?><?php endif; ?></p>
                    <?php $canModifyResource = $user !== null && can_modify_resource($link, $user); ?>
                    <?php if ((can('resources.edit') || can('resources.delete')) && $canModifyResource): ?>
                        <div class="mt-3 pt-3 border-t flex space-x-3">
                            <?php if (can('resources.edit')): ?>
                                <a href="/resources/<?= $link['id'] ?>/edit" data-tooltip="<?= __('Edit this item') ?>" class="text-blue-600 hover:underline text-sm"><?= __('Edit') ?></a>
                            <?php endif; ?>
                            <?php if (can('resources.delete')): ?>
                                <form method="POST" action="/resources/<?= $link['id'] ?>/delete" class="inline" data-confirm="<?= __('Delete this resource?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-600 hover:underline text-sm"><?= __('Delete') ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($staffLinks) && $isStaff): ?>
        <h2 class="text-lg font-semibold text-gray-700 mb-3"><?= __('Staff Resources') ?></h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
            <?php foreach ($staffLinks as $link): ?>
                <div class="bg-white rounded-lg shadow p-5 hover:shadow-md transition">
                    <?php $isFileResource = !empty($link['file_path']); ?>
                    <?php if ($isFileResource): ?>
                        <a href="/resources/<?= (int)$link['id'] ?>/view" target="_blank" rel="noopener noreferrer" class="text-lg font-semibold text-blue-600 hover:underline flex items-center space-x-2">
                            <span><?= h($link['title']) ?></span>
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        </a>
                    <?php else: ?>
                        <a href="<?= h($link['url'] ?? '#') ?>" target="_blank" rel="noopener noreferrer" class="text-lg font-semibold text-blue-600 hover:underline flex items-center space-x-2">
                            <span><?= h($link['title']) ?></span>
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        </a>
                    <?php endif; ?>
                    <?php if ($isFileResource): ?>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <a href="/resources/<?= (int)$link['id'] ?>/view" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-2.5 py-1 rounded border border-blue-600 text-blue-600 hover:bg-blue-50 text-xs font-medium"><?= __('Open') ?></a>
                            <a href="/resources/<?= (int)$link['id'] ?>/download" class="inline-flex items-center px-2.5 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 text-xs font-medium"><?= __('Download') ?></a>
                        </div>
                    <?php endif; ?>
                    <?php if ($link['description']): ?>
                        <p class="text-sm text-gray-600 mt-2"><?= h($link['description']) ?></p>
                    <?php endif; ?>
                    <p class="text-xs text-gray-400 mt-2"><?= __('Added by') ?> <?= h($link['created_by_name']) ?></p>
                    <p class="text-xs text-gray-400"><?= __('Created') ?> <?= h(display_time($link['created_at'], 'M j, Y')) ?><?php if ($link['updated_at'] && $link['updated_at'] !== $link['created_at']): ?> &middot; <?= __('Last updated') ?> <?= h(display_time($link['updated_at'], 'M j, Y')) ?><?php endif; ?></p>
                    <?php $canModifyResource = $user !== null && can_modify_resource($link, $user); ?>
                    <?php if ((can('resources.edit') || can('resources.delete')) && $canModifyResource): ?>
                        <div class="mt-3 pt-3 border-t flex space-x-3">
                            <?php if (can('resources.edit')): ?>
                                <a href="/resources/<?= $link['id'] ?>/edit" data-tooltip="<?= __('Edit this item') ?>" class="text-blue-600 hover:underline text-sm"><?= __('Edit') ?></a>
                            <?php endif; ?>
                            <?php if (can('resources.delete')): ?>
                                <form method="POST" action="/resources/<?= $link['id'] ?>/delete" class="inline" data-confirm="<?= __('Delete this resource?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-600 hover:underline text-sm"><?= __('Delete') ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($hasDoNotRent): ?>
        <h2 class="text-lg font-semibold text-gray-700 mb-3"><?= __('Do Not Rent List') ?></h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
            <?php foreach ($doNotRentEntries as $entry): ?>
                <div class="bg-white rounded-lg shadow p-5 hover:shadow-md transition border-l-4 border-red-500">
                    <div class="text-lg font-semibold text-gray-800"><?= h($entry['name']) ?></div>
                    <?php if (!empty($entry['id_file_path'])): ?>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <a href="/resources/do-not-rent/<?= (int)$entry['id'] ?>/view" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-2.5 py-1 rounded border border-blue-600 text-blue-600 hover:bg-blue-50 text-xs font-medium"><?= __('View ID') ?></a>
                            <a href="/resources/do-not-rent/<?= (int)$entry['id'] ?>/download" class="inline-flex items-center px-2.5 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 text-xs font-medium"><?= __('Download ID') ?></a>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($entry['comment'])): ?>
                        <p class="text-sm text-gray-600 mt-2 whitespace-pre-wrap"><?= h($entry['comment']) ?></p>
                    <?php endif; ?>
                    <p class="text-xs text-gray-400 mt-2"><?= __('Added by') ?> <?= h($entry['created_by_name']) ?></p>
                    <p class="text-xs text-gray-400"><?= __('Created') ?> <?= h(display_time($entry['created_at'], 'M j, Y')) ?><?php if ($entry['updated_at'] && $entry['updated_at'] !== $entry['created_at']): ?> &middot; <?= __('Last updated') ?> <?= h(display_time($entry['updated_at'], 'M j, Y')) ?><?php endif; ?></p>
                    <?php $canModifyEntry = $user !== null && can_modify_resource($entry, $user); ?>
                    <?php if ((can('resources.edit') || can('resources.delete')) && $canModifyEntry): ?>
                        <div class="mt-3 pt-3 border-t flex space-x-3">
                            <?php if (can('resources.edit')): ?>
                                <a href="/resources/do-not-rent/<?= (int)$entry['id'] ?>/edit" data-tooltip="<?= __('Edit this item') ?>" class="text-blue-600 hover:underline text-sm"><?= __('Edit') ?></a>
                            <?php endif; ?>
                            <?php if (can('resources.delete')): ?>
                                <form method="POST" action="/resources/do-not-rent/<?= (int)$entry['id'] ?>/delete" class="inline" data-confirm="<?= __('Delete this Do Not Rent entry?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-600 hover:underline text-sm"><?= __('Delete') ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
