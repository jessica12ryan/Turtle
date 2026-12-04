<?php $user = $user ?? \App\Core\Auth::instance()->user(); ?>
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800"><?= __('Do Not Rent List') ?></h1>
    <?php if (can('resources.create')): ?>
        <a href="/do-not-rent/create" data-tooltip="<?= __('Add to Do Not Rent List') ?>" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700 text-sm font-medium"><?= __('Add Entry') ?></a>
    <?php endif; ?>
</div>

<?php if (empty($entries)): ?>
    <div class="text-center py-12 text-gray-500"><?= __('No entries added yet.') ?></div>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
        <?php foreach ($entries as $entry): ?>
            <div class="bg-white rounded-lg shadow p-5 hover:shadow-md transition border-l-4 border-red-500">
                <div class="text-lg font-semibold text-gray-800"><?= h($entry['name']) ?></div>
                <?php if (!empty($entry['id_file_path'])): ?>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <a href="/do-not-rent/<?= (int)$entry['id'] ?>/view" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-2.5 py-1 rounded border border-blue-600 text-blue-600 hover:bg-blue-50 text-xs font-medium"><?= __('View ID') ?></a>
                        <a href="/do-not-rent/<?= (int)$entry['id'] ?>/download" class="inline-flex items-center px-2.5 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 text-xs font-medium"><?= __('Download ID') ?></a>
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
                            <a href="/do-not-rent/<?= (int)$entry['id'] ?>/edit" data-tooltip="<?= __('Edit this item') ?>" class="text-blue-600 hover:underline text-sm"><?= __('Edit') ?></a>
                        <?php endif; ?>
                        <?php if (can('resources.delete')): ?>
                            <form method="POST" action="/do-not-rent/<?= (int)$entry['id'] ?>/delete" class="inline" data-confirm="<?= __('Delete this Do Not Rent entry?') ?>">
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
