<div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
    <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= __('Tenants') ?></h1>
    <div class="flex flex-wrap items-center gap-3">
        <?php if (can('tenants.archive') || can('tenants.restore')): ?>
            <a href="/tenants?show_archived=<?= $showArchived ? '0' : '1' ?>" class="text-sm <?= $showArchived ? 'bg-blue-100 text-blue-700' : 'text-gray-600 hover:text-gray-700' ?> px-3 py-1.5 rounded-lg border transition" data-tooltip="<?= __('Show or hide archived') ?>">
                <?= $showArchived ? __('Showing archived') : __('Show archived') ?>
            </a>
        <?php endif; ?>
        <?php if (can('tenants.create')): ?>
        <a href="/tenants/create" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium" data-tooltip="<?= __('Add new') ?>"><?= __('Add Tenant') ?></a>
        <?php endif; ?>
    </div>
</div>
<div class="bg-white rounded-lg shadow overflow-hidden">
    <?php if (empty($tenants)): ?>
        <div class="p-6 text-center text-gray-500"><?= __('No tenants found.') ?></div>
    <?php else: ?>
        <?php
        $showActions = false;
        foreach ($tenants as $tenant) {
            $tenantOnly = is_tenant_only_user($tenant);
            if (!$tenant['archived_at']) {
                if (can('tenants.edit') || can('tenants.archive') || (can('tenants.delete') && $tenantOnly)) {
                    $showActions = true;
                    break;
                }
            } elseif (can('tenants.restore') || can('tenants.delete')) {
                $showActions = true;
                break;
            }
        }
        ?>
        <div class="md:hidden divide-y divide-gray-200">
            <?php foreach ($tenants as $tenant): ?>
                <div class="p-4 space-y-2 <?= $tenant['archived_at'] ? 'opacity-60' : '' ?>">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="/tenants/<?= $tenant['id'] ?>" class="text-blue-600 hover:underline font-medium break-words"><?= h($tenant['name']) ?></a>
                            <div class="mt-1 flex flex-wrap gap-1">
                                <?php if ($tenant['is_main_tenant']): ?>
                                    <span class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded"><?= __('Main') ?></span>
                                <?php endif; ?>
                                <?php if ($tenant['archived_at']): ?>
                                    <span class="text-xs bg-red-100 text-red-800 px-2 py-0.5 rounded"><?= __('Archived') ?></span>
                                <?php endif; ?>
                                <?php if (!empty($tenant['secondary_roles'])): ?>
                                    <?php foreach (array_map('trim', explode(',', (string)$tenant['secondary_roles'])) as $secondaryRole): ?>
                                        <span class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded"><?= ucwords(str_replace('_', ' ', $secondaryRole)) ?></span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($tenant['moved_out_at']): ?>
                            <span class="shrink-0 text-xs bg-red-100 text-red-800 px-2 py-1 rounded"><?= __('Moved Out') ?></span>
                        <?php else: ?>
                            <span class="shrink-0 text-xs bg-green-100 text-green-800 px-2 py-1 rounded"><?= __('Active') ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (!$tenant['is_main_tenant'] && !empty($tenant['primary_tenant_name'])): ?>
                        <div class="text-xs text-gray-500"><?= __('Primary Tenant') ?>: <?= h($tenant['primary_tenant_name']) ?></div>
                    <?php endif; ?>
                    <div class="text-sm text-gray-600 break-words"><span class="text-gray-500"><?= __('Email') ?>:</span> <?= h($tenant['email']) ?></div>
                    <div class="text-sm text-gray-600 break-words"><span class="text-gray-500"><?= __('Phone') ?>:</span> <?= h($tenant['phone'] ?? '') ?: '—' ?></div>
                    <div class="text-sm text-gray-600 break-words">
                        <span class="text-gray-500"><?= __('Property') ?>:</span>
                        <?php if ($tenant['property_id']): ?>
                            <a href="/properties/<?= (int)$tenant['property_id'] ?>" class="text-blue-600 hover:underline"><?= h($tenant['property_name']) ?></a>
                        <?php else: ?>
                            <span class="text-gray-400 italic"><?= __('No linked property') ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="flex flex-wrap gap-3 pt-1">
                        <?php if (!$tenant['archived_at']): ?>
                            <?php $tenantOnly = is_tenant_only_user($tenant); ?>
                            <?php if (can('tenants.edit')): ?>
                                <a href="/tenants/<?= $tenant['id'] ?>/edit" class="text-blue-600 hover:underline text-sm" data-tooltip="<?= __('Edit this item') ?>"><?= __('Edit') ?></a>
                            <?php endif; ?>
                            <?php if (can('tenants.archive')): ?>
                                <form method="POST" action="/tenants/<?= $tenant['id'] ?>/move-out" class="inline" data-confirm="<?= $tenantOnly ? __('WARNING: This will archive this tenant and is not reversible. They will be removed from the property and their account disabled. Continue?') : __('This will remove the tenant from the property. Their staff account will remain active. Continue?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" class="text-orange-700 dark:text-orange-400 hover:underline text-sm" data-tooltip="<?= $tenantOnly ? __('Archive this item') : __('Move this tenant out of the property') ?>"><?= $tenantOnly ? __('Archive') : __('Move Out') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if (can('tenants.delete') && $tenantOnly): ?>
                                <form method="POST" action="/tenants/<?= $tenant['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this tenant and all associated data. This action cannot be undone. Continue?') ?>">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" class="text-red-700 dark:text-red-400 hover:underline text-sm" data-tooltip="<?= __('Delete this item permanently') ?>"><?= __('Delete') ?></button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if (can('tenants.restore')): ?>
                                <form method="POST" action="/tenants/<?= $tenant['id'] ?>/restore" class="inline">
                                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                    <button type="submit" class="text-green-700 dark:text-green-400 hover:underline text-sm" data-tooltip="<?= __('Restore this item') ?>"><?= __('Restore') ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if (can('tenants.delete')): ?>
                                <form method="POST" action="/tenants/<?= $tenant['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this tenant and all associated data. This action cannot be undone. Continue?') ?>">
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
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Email') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Phone') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Property') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Status') ?></th>
                    <?php if ($showActions): ?><th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Actions') ?></th><?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($tenants as $tenant): ?>
                    <tr class="hover:bg-gray-50 <?= $tenant['archived_at'] ? 'opacity-60' : '' ?>">
                        <td class="px-6 py-4">
                            <a href="/tenants/<?= $tenant['id'] ?>" class="text-blue-600 hover:underline font-medium"><?= h($tenant['name']) ?></a>
                            <?php if ($tenant['is_main_tenant']): ?>
                                <span class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded ml-1"><?= __('Main') ?></span>
                            <?php endif; ?>
                            <?php if ($tenant['archived_at']): ?>
                                <span class="text-xs bg-red-100 text-red-800 px-2 py-0.5 rounded ml-1"><?= __('Archived') ?></span>
                            <?php endif; ?>
                            <?php if (!empty($tenant['secondary_roles'])): ?>
                                <?php foreach (array_map('trim', explode(',', (string)$tenant['secondary_roles'])) as $secondaryRole): ?>
                                    <span class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded ml-1"><?= ucwords(str_replace('_', ' ', $secondaryRole)) ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php if (!$tenant['is_main_tenant'] && !empty($tenant['primary_tenant_name'])): ?>
                                <div class="text-xs text-gray-500 mt-0.5"><?= __('Primary Tenant') ?>: <?= h($tenant['primary_tenant_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-600"><?= h($tenant['email']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600"><?= h($tenant['phone'] ?? '') ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600">
                            <?php if ($tenant['property_id']): ?>
                                <a href="/properties/<?= (int)$tenant['property_id'] ?>" class="text-blue-600 hover:underline"><?= h($tenant['property_name']) ?></a>
                            <?php else: ?>
                                <span class="text-gray-400 italic"><?= __('No linked property') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4">
                            <?php if ($tenant['moved_out_at']): ?>
                                <span class="text-xs bg-red-100 text-red-800 px-2 py-1 rounded"><?= __('Moved Out') ?></span>
                            <?php else: ?>
                                <span class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded"><?= __('Active') ?></span>
                            <?php endif; ?>
                        </td>
                        <?php if ($showActions): ?>
                        <td class="px-6 py-4 space-x-2">
                            <?php if (!$tenant['archived_at']): ?>
                                <?php $tenantOnly = is_tenant_only_user($tenant); ?>
                                <?php if (can('tenants.edit')): ?>
                                    <a href="/tenants/<?= $tenant['id'] ?>/edit" class="text-blue-600 hover:underline text-sm" data-tooltip="<?= __('Edit this item') ?>"><?= __('Edit') ?></a>
                                <?php endif; ?>
                                <?php if (can('tenants.archive')): ?>
                                    <form method="POST" action="/tenants/<?= $tenant['id'] ?>/move-out" class="inline" data-confirm="<?= $tenantOnly ? __('WARNING: This will archive this tenant and is not reversible. They will be removed from the property and their account disabled. Continue?') : __('This will remove the tenant from the property. Their staff account will remain active. Continue?') ?>">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" class="text-orange-700 dark:text-orange-400 hover:underline text-sm" data-tooltip="<?= $tenantOnly ? __('Archive this item') : __('Move this tenant out of the property') ?>"><?= $tenantOnly ? __('Archive') : __('Move Out') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if (can('tenants.delete') && $tenantOnly): ?>
                                    <form method="POST" action="/tenants/<?= $tenant['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this tenant and all associated data. This action cannot be undone. Continue?') ?>">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" class="text-red-700 dark:text-red-400 hover:underline text-sm" data-tooltip="<?= __('Delete this item permanently') ?>"><?= __('Delete') ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if (can('tenants.restore')): ?>
                                    <form method="POST" action="/tenants/<?= $tenant['id'] ?>/restore" class="inline">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" class="text-green-700 dark:text-green-400 hover:underline text-sm" data-tooltip="<?= __('Restore this item') ?>"><?= __('Restore') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if (can('tenants.delete')): ?>
                                    <form method="POST" action="/tenants/<?= $tenant['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will permanently delete this tenant and all associated data. This action cannot be undone. Continue?') ?>">
                                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                        <button type="submit" class="text-red-700 dark:text-red-400 hover:underline text-sm" data-tooltip="<?= __('Delete this item permanently') ?>"><?= __('Delete') ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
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
