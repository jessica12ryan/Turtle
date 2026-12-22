<div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
    <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= __('Staff') ?></h1>
    <div class="flex flex-wrap items-center gap-3">
        <?php if (can('staff.archive') || can('staff.restore')): ?>
            <a href="/staff?show_archived=<?= $showArchived ? '0' : '1' ?>" data-tooltip="<?= __('Show or hide archived') ?>" class="text-sm <?= $showArchived ? 'bg-blue-100 text-blue-700' : 'text-gray-600 hover:text-gray-700' ?> px-3 py-1.5 rounded-lg border transition">
                <?= $showArchived ? __('Showing archived') : __('Show archived') ?>
            </a>
        <?php endif; ?>
        <?php if (can('staff.create')): ?>
            <a href="/staff/create" data-tooltip="<?= __('Add new') ?>" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium"><?= __('Add Staff') ?></a>
        <?php endif; ?>
    </div>
</div>
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (empty($staff)): ?>
        <div class="p-6 text-center text-gray-500"><?= __('No staff found.') ?></div>
    <?php else: ?>
        <?php
        $showActions = false;
        $viewer = \App\Core\Auth::instance()->user();
        foreach ($staff as $member) {
            $isTenantAccount = (bool)($member['is_tenancy_linked'] ?? false) || (($member['role'] ?? '') === 'tenant');
            $canManageRow = $isTenantAccount
                ? \App\Core\Access::tenant((int)$member['id'], $viewer)
                : \App\Core\Access::canManageUser($member, $viewer);
            $rowHasAction = false;
            if ($isTenantAccount) {
                if ($canManageRow && can('tenants.edit')) $rowHasAction = true;
            } elseif (!$member['archived_at']) {
                if ($canManageRow && can('staff.edit')) $rowHasAction = true;
                if ($canManageRow && can('staff.archive')) $rowHasAction = true;
                if ($canManageRow && can('staff.delete')) $rowHasAction = true;
            } else {
                if ($canManageRow && can('staff.restore')) $rowHasAction = true;
                if ($canManageRow && can('staff.delete')) $rowHasAction = true;
            }
            if ($rowHasAction) { $showActions = true; break; }
        }
        ?>
        <div class="md:hidden divide-y divide-gray-200">
            <?php foreach ($staff as $s): ?>
                <?php $isTenantAccount = ($s['role'] ?? '') === 'tenant'; ?>
                <div class="p-4 space-y-2 <?= $s['archived_at'] ? 'opacity-60' : '' ?>">
                    <div class="min-w-0">
                        <a href="<?= $isTenantAccount ? '/tenants/' . (int)$s['id'] : '/staff/' . (int)$s['id'] ?>" class="text-blue-600 hover:underline font-medium break-words"><?= h($s['name']) ?></a>
                        <div class="mt-1 flex flex-wrap gap-1">
                            <?php if ($isTenantAccount): ?>
                                <span class="text-xs bg-purple-100 text-purple-800 px-2 py-0.5 rounded"><?= __('Tenant account') ?></span>
                            <?php endif; ?>
                            <?php if ($s['archived_at']): ?>
                                <span class="text-xs bg-red-100 text-red-800 px-2 py-0.5 rounded"><?= __('Archived') ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="text-sm text-gray-600 break-words"><span class="text-gray-500"><?= __('Email') ?>:</span> <?= h($s['email']) ?></div>
                    <div class="text-sm text-gray-600">
                        <span class="text-gray-500"><?= __('Role') ?>:</span>
                        <span class="text-xs bg-gray-100 px-2 py-1 rounded ml-1"><?= ucwords(str_replace('_', ' ', $s['role'])) ?></span>
                        <?php if (!empty($s['secondary_roles'])): ?>
                            <?php foreach (explode(',', $s['secondary_roles']) as $sr): ?>
                                <span class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded ml-1"><?= ucfirst(str_replace('_', ' ', $sr)) ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="flex flex-wrap gap-3 pt-1">
                        <?php $canManageRow = $isTenantAccount
                            ? \App\Core\Access::tenant((int)$s['id'], $viewer)
                            : \App\Core\Access::canManageUser($s, $viewer); ?>
                        <?php if ($isTenantAccount): ?>
                            <?php if ($canManageRow && can('tenants.edit')): ?>
                                <a href="/tenants/<?= (int)$s['id'] ?>/edit" data-tooltip="<?= __('Edit this tenant') ?>" class="text-blue-600 hover:underline text-sm"><?= __('Edit') ?></a>
                            <?php endif; ?>
                        <?php elseif (!$s['archived_at']): ?>
                            <?php if ($canManageRow && can('staff.edit')): ?>
                                <a href="/staff/<?= $s['id'] ?>/edit" data-tooltip="<?= __('Edit this item') ?>" class="text-blue-600 hover:underline text-sm"><?= __('Edit') ?></a>
                            <?php endif; ?>
                            <?php if ($canManageRow && can('staff.archive')): ?>
                                <form method="POST" action="/staff/<?= $s['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will archive this staff member and is not reversible. They will no longer be able to log in. Continue?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Archive this item') ?>" class="text-orange-700 dark:text-orange-400 hover:underline text-sm"><?= __('Archive') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($canManageRow && can('staff.delete')): ?>
                                <form method="POST" action="/staff/<?= $s['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this staff member. This action cannot be undone. Continue?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-700 dark:text-red-400 hover:underline text-sm"><?= __('Delete') ?></button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if ($canManageRow && can('staff.restore')): ?>
                                <form method="POST" action="/staff/<?= $s['id'] ?>/restore" class="inline">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" data-tooltip="<?= __('Restore this item') ?>" class="text-green-700 dark:text-green-400 hover:underline text-sm"><?= __('Restore') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($canManageRow && can('staff.delete')): ?>
                                <form method="POST" action="/staff/<?= $s['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this staff member. This action cannot be undone. Continue?') ?>">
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
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Name') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Email') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Role') ?></th>
                    <?php if ($showActions): ?><th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Actions') ?></th><?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($staff as $s): ?>
                    <?php $isTenantAccount = ($s['role'] ?? '') === 'tenant'; ?>
                    <tr class="hover:bg-gray-50 <?= $s['archived_at'] ? 'opacity-60' : '' ?>">
                        <td class="px-6 py-4">
                            <a href="<?= $isTenantAccount ? '/tenants/' . (int)$s['id'] : '/staff/' . (int)$s['id'] ?>" class="text-blue-600 hover:underline font-medium"><?= h($s['name']) ?></a>
                            <?php if ($isTenantAccount): ?>
                                <span class="text-xs bg-purple-100 text-purple-800 px-2 py-0.5 rounded ml-1"><?= __('Tenant account') ?></span>
                            <?php endif; ?>
                            <?php if ($s['archived_at']): ?>
                                <span class="text-xs bg-red-100 text-red-800 px-2 py-0.5 rounded ml-1"><?= __('Archived') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-600"><?= h($s['email']) ?></td>
                        <td class="px-6 py-4 text-sm">
                            <span class="text-xs bg-gray-100 px-2 py-1 rounded"><?= ucwords(str_replace('_', ' ', $s['role'])) ?></span>
                            <?php if (!empty($s['secondary_roles'])): ?>
                                <?php foreach (explode(',', $s['secondary_roles']) as $sr): ?>
                                    <span class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded ml-1"><?= ucfirst(str_replace('_', ' ', $sr)) ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
<?php if ($showActions): ?>                        <td class="px-6 py-4 space-x-2">
                            <?php $canManageRow = $isTenantAccount
                                ? \App\Core\Access::tenant((int)$s['id'], $viewer)
                                : \App\Core\Access::canManageUser($s, $viewer); ?>
                            <?php if ($isTenantAccount): ?>
                                <?php if ($canManageRow && can('tenants.edit')): ?>
                                    <a href="/tenants/<?= (int)$s['id'] ?>/edit" data-tooltip="<?= __('Edit this tenant') ?>" class="text-blue-600 hover:underline text-sm"><?= __('Edit') ?></a>
                                <?php endif; ?>
                            <?php elseif (!$s['archived_at']): ?>
                                <?php if ($canManageRow && can('staff.edit')): ?>
                                    <a href="/staff/<?= $s['id'] ?>/edit" data-tooltip="<?= __('Edit this item') ?>" class="text-blue-600 hover:underline text-sm"><?= __('Edit') ?></a>
                                <?php endif; ?>
                                <?php if ($canManageRow && can('staff.archive')): ?>
                                    <form method="POST" action="/staff/<?= $s['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will archive this staff member and is not reversible. They will no longer be able to log in. Continue?') ?>">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" data-tooltip="<?= __('Archive this item') ?>" class="text-orange-700 dark:text-orange-400 hover:underline text-sm"><?= __('Archive') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canManageRow && can('staff.delete')): ?>
                                    <form method="POST" action="/staff/<?= $s['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this staff member. This action cannot be undone. Continue?') ?>">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" data-tooltip="<?= __('Delete this item permanently') ?>" class="text-red-700 dark:text-red-400 hover:underline text-sm"><?= __('Delete') ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if ($canManageRow && can('staff.restore')): ?>
                                    <form method="POST" action="/staff/<?= $s['id'] ?>/restore" class="inline">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" data-tooltip="<?= __('Restore this item') ?>" class="text-green-700 dark:text-green-400 hover:underline text-sm"><?= __('Restore') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canManageRow && can('staff.delete')): ?>
                                    <form method="POST" action="/staff/<?= $s['id'] ?>/hard-delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this staff member. This action cannot be undone. Continue?') ?>">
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
