<div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
    <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= __('Documents') ?></h1>
    <div class="flex flex-wrap items-center gap-3">
        <?php if (can('leases.archive') || can('leases.restore')): ?>
            <a href="/leases?show_archived=<?= $showArchived ? '0' : '1' ?>" data-tooltip="<?= __('Show or hide archived') ?>" class="text-sm <?= $showArchived ? 'bg-blue-100 text-blue-700' : 'text-gray-600 hover:text-gray-700' ?> px-3 py-1.5 rounded-lg border transition">
                <?= $showArchived ? __('Showing archived') : __('Show archived') ?>
            </a>
        <?php endif; ?>
        <?php if (can('leases.create')): ?>
            <a href="/leases/create" data-tooltip="<?= __('Add new') ?>" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium"><?= __('Upload Document') ?></a>
        <?php endif; ?>
    </div>
</div>
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (empty($leases)): ?>
        <div class="p-6 text-center text-gray-500"><?= __('No documents uploaded.') ?></div>
    <?php else: ?>
        <?php
        $docTypeLabels = [
            'lease_agreement' => __('Lease Agreement'),
            'rental_unit_condition' => __('Rental Unit Condition'),
            'government_issued_photo_id' => __('Government Issued Photo ID'),
            'security_deposit_claim' => __('Security Deposit Claim'),
            'notice_to_quit' => __('Notice to Quit'),
            'notice_to_enter' => __('Notice to Enter'),
            'other' => __('Other'),
        ];
        $showActions = false;
        foreach ($leases as $lease) {
            if (can('leases.delete')) { $showActions = true; break; }
            if (!$lease['archived_at'] && can('leases.archive')) { $showActions = true; break; }
            if ($lease['archived_at'] && can('leases.restore')) { $showActions = true; break; }
        }
        ?>
        <div class="md:hidden divide-y divide-gray-200">
            <?php foreach ($leases as $lease): ?>
                <div class="p-4 space-y-2 <?= $lease['archived_at'] ? 'opacity-60' : '' ?>">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="/leases/<?= $lease['id'] ?>" class="text-blue-600 hover:underline font-medium break-words"><?= h($lease['title']) ?></a>
                            <?php if ($lease['archived_at']): ?>
                                <span class="ml-1 text-xs bg-red-100 text-red-800 px-2 py-0.5 rounded"><?= __('Archived') ?></span>
                            <?php endif; ?>
                        </div>
                        <span class="shrink-0 text-xs text-gray-500"><?= display_time($lease['created_at'], 'M j, Y') ?></span>
                    </div>
                    <div class="text-sm text-gray-600 break-words"><span class="text-gray-500"><?= __('Type') ?>:</span> <?= $docTypeLabels[$lease['document_type']] ?? h($lease['document_type']) ?></div>
                    <div class="text-sm text-gray-600 break-words"><span class="text-gray-500"><?= __('Property') ?>:</span> <?= h($lease['property_name']) ?></div>
                    <div class="text-sm text-gray-600"><span class="text-gray-500"><?= __('Documents') ?>:</span> <?= count($lease['documents']) ?></div>
                    <div class="flex flex-wrap gap-3 pt-1">
                        <?php if (!$lease['archived_at'] && can('leases.archive')): ?>
                            <form method="POST" action="/leases/<?= $lease['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will archive this lease and is not reversible. Continue?') ?>">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" data-tooltip="<?= __('Archive this item') ?>" class="text-orange-700 dark:text-orange-400 hover:underline text-sm"><?= __('Archive') ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if ($lease['archived_at'] && can('leases.restore')): ?>
                            <form method="POST" action="/leases/<?= $lease['id'] ?>/restore" class="inline">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" data-tooltip="<?= __('Restore this item') ?>" class="text-green-700 dark:text-green-400 hover:underline text-sm"><?= __('Restore') ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if (can('leases.delete')): ?>
                            <form method="POST" action="/leases/<?= $lease['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this lease and all associated documents. This action cannot be undone. Continue?') ?>">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-700 dark:text-red-400 hover:underline text-sm"><?= __('Delete') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="hidden md:block overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Title') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Type') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Property') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Documents') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Uploaded') ?></th>
                    <?php if ($showActions): ?><th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Actions') ?></th><?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($leases as $lease): ?>
                    <tr class="hover:bg-gray-50 <?= $lease['archived_at'] ? 'opacity-60' : '' ?>">
                        <td class="px-6 py-4">
                            <a href="/leases/<?= $lease['id'] ?>" class="text-blue-600 hover:underline font-medium"><?= h($lease['title']) ?></a>
                            <?php if ($lease['archived_at']): ?>
                                <span class="text-xs bg-red-100 text-red-800 px-2 py-0.5 rounded ml-1"><?= __('Archived') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-600"><?= $docTypeLabels[$lease['document_type']] ?? h($lease['document_type']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600"><?= h($lease['property_name']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600"><?= count($lease['documents']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-500"><?= display_time($lease['created_at'], 'M j, Y') ?></td>
<?php if ($showActions): ?>                        <td class="px-6 py-4 space-x-2">
                            <?php if (!$lease['archived_at'] && can('leases.archive')): ?>
                                <form method="POST" action="/leases/<?= $lease['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will archive this lease and is not reversible. Continue?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Archive this item') ?>" class="text-orange-700 dark:text-orange-400 hover:underline text-sm"><?= __('Archive') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($lease['archived_at'] && can('leases.restore')): ?>
                                <form method="POST" action="/leases/<?= $lease['id'] ?>/restore" class="inline">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Restore this item') ?>" class="text-green-700 dark:text-green-400 hover:underline text-sm"><?= __('Restore') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if (can('leases.delete')): ?>
                                <form method="POST" action="/leases/<?= $lease['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this lease and all associated documents. This action cannot be undone. Continue?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-700 dark:text-red-400 hover:underline text-sm"><?= __('Delete') ?></button>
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
