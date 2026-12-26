<div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-lg font-semibold mb-4">Permissions</h2>
    <p class="text-sm text-gray-600 mb-2">Grant or revoke individual permissions for each role. The admin role always has full access.</p>
    <p class="text-xs text-gray-500 mb-6"><?= __('For tenant accounts, rent and tenant details are shown on Home and Property pages. The Tenants and Rent menu pages are staff pages.') ?></p>

    <form method="POST" action="/settings/permissions">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="intent" value="matrix">

        <div class="mb-6 p-4 bg-gray-50 rounded-lg border">
            <label class="flex items-center space-x-3">
                <input type="radio" name="permissions_mode" value="default" <?= ($permissionsMode ?? 'default') === 'default' ? 'checked' : '' ?> data-auto-submit class="text-blue-600 focus:ring-blue-500">
                <span class="text-sm font-medium text-gray-700">Use default permissions</span>
            </label>
            <p class="text-xs text-gray-500 ml-7 mt-1"><?= __('Use the default permissions designed for Turtle.') ?></p>
            <label class="flex items-center space-x-3 mt-2">
                <input type="radio" name="permissions_mode" value="custom" <?= ($permissionsMode ?? 'default') === 'custom' ? 'checked' : '' ?> data-auto-submit class="text-blue-600 focus:ring-blue-500">
                <span class="text-sm font-medium text-gray-700">Custom permissions</span>
            </label>
            <p class="text-xs text-gray-500 ml-7 mt-1"><?= __('Use a custom set of permissions. This is for advanced users and could have adverse effects.') ?></p>
        </div>

        <?php
        $permissionLabels = \App\Core\Permissions::labels();
        $groupOverrides = \App\Core\Permissions::groupOverrides();
        $groupLabels = \App\Core\Permissions::groupLabels();
        $hiddenTenantPerms = \App\Core\Permissions::hiddenForRole('tenant');
        $hiddenMaintenancePerms = \App\Core\Permissions::hiddenForRole('maintenance');

        $scopeProperty = __('Property managers only see properties they manage. Landlords only see their own properties. Maintenance sees all properties. Tenants only see properties they currently rent.');
        $scopePropertyStaff = __('Property managers are limited to properties they manage. Landlords are limited to their own properties. Maintenance can access all properties.');
        $scopeTenantRecord = __('Property managers only see tenants on properties they manage. Landlords only see tenants on their own properties. Maintenance sees tenants across all properties. Tenants only see their own record.');
        $scopeTenantRecordStaff = __('Property managers are limited to tenants on properties they manage. Landlords are limited to tenants on their own properties. Maintenance can access tenants across all properties.');
        $scopeTicket = __('Property managers are limited to tickets for properties they manage. Landlords are limited to tickets for their own properties. Maintenance can access tickets across all properties. Tenants are limited to their own tickets for properties they rent.');
        $scopeLease = __('Property managers are limited to documents for properties they manage. Landlords are limited to documents for their own properties. Maintenance can access documents across all properties. Tenants are limited to documents for their own rented properties.');
        $scopeRent = __('Property managers are limited to rent records for properties they manage. Landlords are limited to rent records for their own properties. Maintenance can access rent records across all properties. Tenants are limited to their own rented properties.');
        $scopeStaff = __('Staff management is limited by role hierarchy and shared company. Users can only manage lower-level staff within their company.');
        $scopeApplication = __('Property managers are limited to applications for properties they manage. Landlords are limited to applications for their own properties. Maintenance can access applications across all properties.');
        $scopeGuestChat = __('Property managers are limited to guest chats for properties they manage. Landlords are limited to guest chats for their own properties. Maintenance can access guest chats across all properties.');
        $scopePm = __('Property managers are limited to preventive maintenance for properties they manage. Landlords are limited to preventive maintenance for their own properties. Maintenance can access preventive maintenance across all properties.');
        $scopeCalendar = __('Property managers only see calendars for properties they manage. Landlords only see calendars for their own properties. Maintenance sees calendars across all properties.');
        $scopeDnr = __('Staff only. Tenants never have access to the Do Not Rent list.');

        $permissionCriteria = [
            'properties.access' => $scopeProperty,
            'properties.create' => __('Landlords can only create properties for themselves. Property managers are limited to properties they manage. Maintenance can access all properties.'),
            'properties.edit' => $scopePropertyStaff,
            'properties.archive' => $scopePropertyStaff,
            'properties.restore' => $scopePropertyStaff,
            'properties.delete' => $scopePropertyStaff,
            'photos.create' => $scopePropertyStaff,
            'photos.edit' => $scopePropertyStaff,
            'photos.download' => $scopeProperty,
            'photos.delete' => $scopePropertyStaff,
            'tenants.access' => $scopeTenantRecord,
            'tenants.create' => $scopeTenantRecordStaff,
            'tenants.edit' => $scopeTenantRecordStaff,
            'tenants.archive' => $scopeTenantRecordStaff,
            'tenants.restore' => $scopeTenantRecordStaff,
            'tenants.delete' => $scopeTenantRecordStaff,
            'leases.access' => $scopeLease,
            'leases.create' => $scopeLease,
            'leases.archive' => $scopeLease,
            'leases.restore' => $scopeLease,
            'leases.delete' => $scopeLease,
            'documents.download' => $scopeLease,
            'tickets.access' => $scopeTicket,
            'tickets.create' => $scopeTicket,
            'tickets.assign' => $scopeTicket,
            'tickets.update_status' => $scopeTicket,
            'tickets.archive' => $scopeTicket,
            'tickets.restore' => $scopeTicket,
            'tickets.delete' => $scopeTicket,
            'tickets.comment' => $scopeTicket,
            'tickets.internal_comment' => __('Limited to tickets for properties in the user\'s scope. Internal comments are only visible to staff.'),
            'tickets.upload_photos' => $scopeTicket,
            'tickets.download_photos' => $scopeTicket,
            'staff.access' => $scopeStaff,
            'staff.create' => $scopeStaff,
            'staff.edit' => $scopeStaff,
            'staff.archive' => $scopeStaff,
            'staff.restore' => $scopeStaff,
            'staff.delete' => $scopeStaff,
            'calendar.access' => $scopeCalendar,
            'preventive_maintenance.access' => $scopePm,
            'preventive_maintenance.create' => $scopePm,
            'preventive_maintenance.edit' => $scopePm,
            'preventive_maintenance.service_update' => $scopePm,
            'preventive_maintenance.archive' => $scopePm,
            'preventive_maintenance.restore' => $scopePm,
            'preventive_maintenance.delete' => $scopePm,
            'rents.access' => $scopeRent,
            'rents.payments.create' => $scopeRent,
            'rents.payments.edit' => $scopeRent,
            'rents.payments.archive' => $scopeRent,
            'rents.payments.restore' => $scopeRent,
            'applications.view' => $scopeApplication,
            'applications.edit' => $scopeApplication,
            'applications.archive' => $scopeApplication,
            'applications.restore' => $scopeApplication,
            'applications.delete' => $scopeApplication,
            'guest_chats.access' => $scopeGuestChat,
            'guest_chats.archive' => $scopeGuestChat,
            'guest_chats.restore' => $scopeGuestChat,
            'guest_chats.delete' => $scopeGuestChat,
            'dnr.access' => $scopeDnr,
            'dnr.create' => $scopeDnr,
            'dnr.edit' => __('Allows editing any Do Not Rent entry when granted. Staff only; tenants never have access.'),
            'dnr.delete' => __('Allows deleting any Do Not Rent entry when granted. Staff only; tenants never have access.'),
            'dnr.view_id' => __('Controls visibility and download access for uploaded ID files on Do Not Rent entries. Staff only; tenants never have access.'),
            'dnr.view_comments' => __('Controls visibility of comments on Do Not Rent entries. Staff only; tenants never have access.'),
        ];

        $groups = \App\Core\Permissions::groups();

        function permColor(string $perm): string
        {
            $parts = explode('.', $perm);
            $action = end($parts);
            $map = [
                'delete' => 'text-red-600',
                'archive' => 'text-orange-600',
                'access' => 'text-green-600',
                'view' => 'text-green-600',
                'edit' => 'text-blue-600',
                'service_update' => 'text-blue-600',
                'create' => 'text-yellow-600',
                'assign' => 'text-cyan-600',
                'comment' => 'text-cyan-600',
                'internal_comment' => 'text-cyan-600',
                'update_status' => 'text-cyan-600',
                'restore' => 'text-orange-600',
                'download' => 'text-purple-600',
                'upload_photos' => 'text-cyan-600',
                'download_photos' => 'text-cyan-600',
                'use' => 'text-indigo-600',
            ];
            return $map[$action] ?? 'text-gray-600';
        }

        function permCheckboxColor(string $perm): string
        {
            $parts = explode('.', $perm);
            $action = end($parts);
            $map = [
                'delete' => 'text-red-600 focus:ring-red-500',
                'archive' => 'text-orange-600 focus:ring-orange-500',
                'access' => 'text-green-600 focus:ring-green-500',
                'view' => 'text-green-600 focus:ring-green-500',
                'edit' => 'text-blue-600 focus:ring-blue-500',
                'service_update' => 'text-blue-600 focus:ring-blue-500',
                'create' => 'text-yellow-600 focus:ring-yellow-500',
                'assign' => 'text-cyan-600 focus:ring-cyan-500',
                'comment' => 'text-cyan-600 focus:ring-cyan-500',
                'internal_comment' => 'text-cyan-600 focus:ring-cyan-500',
                'update_status' => 'text-cyan-600 focus:ring-cyan-500',
                'restore' => 'text-orange-600 focus:ring-orange-500',
                'download' => 'text-purple-600 focus:ring-purple-500',
                'upload_photos' => 'text-cyan-600 focus:ring-cyan-500',
                'download_photos' => 'text-cyan-600 focus:ring-cyan-500',
                'use' => 'text-indigo-600 focus:ring-indigo-500',
            ];
            return $map[$action] ?? 'text-gray-600 focus:ring-gray-500';
        }
        ?>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="sticky top-0 z-10 bg-white">
                    <tr class="border-b">
                        <th class="text-left py-2 pr-4 font-medium text-gray-500 bg-white"><?= __('Permission') ?></th>
                        <?php foreach ($roles as $role): ?>
                            <th class="text-center py-2 px-3 font-medium text-gray-500 bg-white"><?= h(ucwords(str_replace('_', ' ', $role))) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($groups as $group => $perms): ?>
                        <tr class="border-t border-gray-100">
                            <td colspan="5" class="py-2 font-semibold text-gray-700 capitalize"><?= h($groupLabels[$group] ?? ($group === 'leases' ? 'Documents' : $group)) ?></td>
                        </tr>
                        <?php foreach ($perms as $perm): ?>
                            <?php $label = $permissionLabels[$perm] ?? $perm; ?>
                            <?php $isDefault = ($permissionsMode ?? 'default') === 'default'; ?>
                            <tr class="hover:bg-gray-50 <?= $isDefault ? 'opacity-60' : '' ?>">
                                <td class="py-1.5 pr-4 <?= permColor($perm) ?>">
                                    <span class="inline-flex items-center gap-1">
                                        <span><?= h(__($label)) ?></span>
                                        <?php if (!empty($permissionCriteria[$perm])): ?>
                                            <span class="inline-flex text-gray-400 hover:text-gray-600 dark:text-slate-500 dark:hover:text-slate-300 cursor-help shrink-0" tabindex="0" data-tooltip="<?= h($permissionCriteria[$perm]) ?>" aria-label="<?= h(__('More info')) ?>">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                    <circle cx="12" cy="12" r="10" stroke-width="1.8"></circle>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16v-4m0-4h.01"></path>
                                                </svg>
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                </td>
                                <?php foreach ($roles as $role): ?>
                                    <?php $defaultGranted = in_array($perm, $defaults[$role] ?? []); ?>
                                    <?php $overridden = isset($overrides[$role]) && in_array($perm, $overrides[$role]); ?>
                                    <?php $checked = $isDefault ? $defaultGranted : $overridden; ?>
                                    <?php $isTenantHidden = $role === 'tenant' && in_array($perm, $hiddenTenantPerms); ?>
                                    <?php $isMaintenanceHidden = $role === 'maintenance' && in_array($perm, $hiddenMaintenancePerms); ?>
                                    <td class="text-center py-1.5 px-3">
                                        <?php if ($isTenantHidden || $isMaintenanceHidden): ?>
                                            <?php
                                            $hiddenTitle = ($role === 'tenant' && $perm === 'properties.access')
                                                ? __('Always granted to tenants so they can view their properties.')
                                                : __('Not configurable for this role.');
                                            ?>
                                            <span class="text-gray-300" title="<?= h($hiddenTitle) ?>" aria-label="<?= h($hiddenTitle) ?>">—</span>
                                        <?php else: ?>
                                        <input type="checkbox"
                                               name="perms[<?= h($role) ?>][]"
                                               value="<?= h($perm) ?>"
                                               <?= $checked ? 'checked' : '' ?>
                                               <?= $isDefault ? 'disabled' : '' ?>
                                               data-auto-submit
                                               class="rounded border-gray-300 <?= permCheckboxColor($perm) ?> <?= $isDefault ? 'opacity-50 cursor-not-allowed' : '' ?>">
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
</div>