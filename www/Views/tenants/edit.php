<?php
$editor = \App\Core\Auth::instance()->user();
$canEditEmail = $editor !== null && (is_admin_user($editor) || has_role($editor, 'landlord'));
?>
<h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6"><?= __('Edit Tenant') ?></h1>
<div class="bg-white rounded-lg shadow p-6 max-w-2xl">
    <form method="POST" action="/tenants/<?= $tenant['id'] ?>/update">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Full Name') ?> <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="<?= h($tenant['name']) ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required>
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Email') ?> <?php if ($canEditEmail): ?><span class="text-red-500">*</span><?php endif; ?></label>
            <?php if ($canEditEmail): ?>
                <input type="email" name="email" value="<?= h($tenant['email']) ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required>
            <?php else: ?>
                <input type="email" value="<?= h($tenant['email']) ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-100" disabled>
                <p class="text-xs text-gray-500 mt-1"><?= __('Email cannot be changed.') ?></p>
            <?php endif; ?>
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Phone Number') ?> <span class="text-red-500">*</span></label>
            <input type="text" name="phone" data-phone-input="required" value="<?= h($tenant['phone'] ?? '') ?>" maxlength="20" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required placeholder="(555) 555-5555" x-data x-init="$el.addEventListener('input', function() { let x = this.value.replace(/[^\d]/g, '').match(/(\d{0,3})(\d{0,3})(\d{0,4})/); this.value = !x[2] ? x[1] : '(' + x[1] + ') ' + x[2] + (x[3] ? '-' + x[3] : ''); })">
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Property') ?> <span class="text-red-500">*</span></label>
            <select name="property_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required>
                <?php foreach ($properties as $p): ?>
                    <option value="<?= $p['id'] ?>" <?= $p['id'] == ($tenant['property_id'] ?? '') ? 'selected' : '' ?>><?= h($p['name']) ?> (<?= h($p['landlord_name']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Lease Start') ?> <span class="text-red-500">*</span></label>
                <?php if ($tenant['is_main_tenant']): ?>
                    <input type="date" name="lease_start" id="lease-start" value="<?= h($tenant['lease_start']) ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required>
                <?php else: ?>
                    <input type="text" value="<?= h($mainTenant['lease_start'] ?? '') ?>" placeholder="YYYY-MM-DD" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-100" disabled>
                    <p class="text-xs text-gray-400 mt-1"><?= __('Lease dates must be changed on main tenant.') ?></p>
                <?php endif; ?>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Lease End') ?></label>
                <?php if ($tenant['is_main_tenant']): ?>
                    <input type="date" name="lease_end" id="lease-end" value="<?= h($tenant['lease_end']) ?>" min="<?= h($tenant['lease_start']) ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <?php else: ?>
                    <input type="text" value="<?= h($mainTenant['lease_end'] ?? '') ?>" placeholder="YYYY-MM-DD" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-100" disabled>
                <?php endif; ?>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Scheduled Move Out') ?></label>
                <?php if ($tenant['is_main_tenant']): ?>
                    <input type="date" name="move_out_date" id="move-out-date" value="<?= h($tenant['move_out_date']) ?>" min="<?= h($tenant['lease_start']) ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <?php else: ?>
                    <input type="text" value="<?= h($mainTenant['move_out_date'] ?? '') ?>" placeholder="YYYY-MM-DD" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-100" disabled>
                <?php endif; ?>
                <p class="text-xs text-gray-400 mt-1"><?= __('Optional — tenant auto-archives on this date.') ?></p>
            </div>
        </div>
        <div class="mb-4 <?= $tenant['is_main_tenant'] ? '' : 'hidden' ?>" id="lease-type-row">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Lease Type') ?> <span class="text-red-500">*</span></label>
            <?php if ($tenant['is_main_tenant']): ?>
                <select name="lease_type" id="lease-type" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                    <option value=""><?= __('— Select —') ?></option>
                    <option value="fixed_term" <?= ($tenant['lease_type'] ?? '') === 'fixed_term' ? 'selected' : '' ?>><?= __('Fixed Term') ?></option>
                    <option value="year_to_year" <?= ($tenant['lease_type'] ?? '') === 'year_to_year' ? 'selected' : '' ?>><?= __('Year to Year') ?></option>
                    <option value="month_to_month" <?= ($tenant['lease_type'] ?? '') === 'month_to_month' ? 'selected' : '' ?>><?= __('Month to Month') ?></option>
                    <option value="week_to_week" <?= ($tenant['lease_type'] ?? '') === 'week_to_week' ? 'selected' : '' ?>><?= __('Week to Week') ?></option>
                    <option value="other" <?= ($tenant['lease_type'] ?? '') === 'other' ? 'selected' : '' ?>><?= __('Other') ?></option>
                </select>
            <?php else: ?>
                <select disabled class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-100">
                    <option value=""><?= h($tenant['lease_type'] ? ucwords(str_replace('_', ' ', $tenant['lease_type'])) : '—') ?></option>
                </select>
            <?php endif; ?>
        </div>
        <?php if ($tenant['is_main_tenant']): ?>
        <div id="emergency-contact-row" class="mb-4 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Emergency Contact Name') ?></label>
                <input type="text" name="emergency_contact_name" value="<?= h($tenant['emergency_contact_name'] ?? '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Emergency Contact Phone') ?></label>
                <input type="text" name="emergency_contact_phone" data-phone-input="optional" value="<?= h($tenant['emergency_contact_phone'] ?? '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" placeholder="(555) 555-5555" x-data x-init="$el.addEventListener('input', function() { let x = this.value.replace(/[^\d]/g, '').match(/(\d{0,3})(\d{0,3})(\d{0,4})/); this.value = !x[2] ? x[1] : '(' + x[1] + ') ' + x[2] + (x[3] ? '-' + x[3] : ''); })">
            </div>
        </div>
        <?php endif; ?>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Language') ?></label>
            <select name="language" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <option value=""><?= __('Use default language') ?></option>
                <?php foreach (languages() as $code => $name): ?>
                    <option value="<?= $code ?>" <?= ($tenant['language'] ?? '') === $code ? 'selected' : '' ?>><?= $name ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mb-4">
            <?php $currentTimezone = $tenant['timezone'] ?? ''; require base_path('www/Views/partials/timezone.php'); ?>
        </div>
        <?php if (!empty($canAssignSecondaryRoles)): ?>
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Additional staff access') ?></label>
                <p class="text-xs text-gray-500 mb-2"><?= __('This tenant can also use staff features granted by these roles.') ?></p>
                <div class="space-y-2">
                    <?php foreach (tenant_secondary_roles() as $role): ?>
                        <label class="flex items-center">
                            <input type="checkbox" name="secondary_roles[]" value="<?= h($role) ?>" <?= in_array($role, $tenantSecondaryRoles, true) ? 'checked' : '' ?> class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-2 text-sm text-gray-700"><?= ucwords(str_replace('_', ' ', $role)) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
        <hr class="my-6">
        <h3 class="text-lg font-medium text-gray-800 mb-4"><?= __('Change Password (optional)') ?></h3>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('New Password') ?></label>
            <input type="password" name="password" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" minlength="8">
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Confirm New Password') ?></label>
            <input type="password" name="password_confirmation" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
        </div>
        <div class="mb-6">
            <label class="flex items-start space-x-3">
                <input type="checkbox" name="must_change_password" value="1" class="mt-0.5 h-4 w-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                <span class="text-sm text-gray-600"><?= __('Require changing password on next login') ?></span>
            </label>
        </div>
        <div class="flex space-x-3">
            <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700"><?= __('Update') ?></button>
            <a href="/tenants/<?= $tenant['id'] ?>" class="text-gray-600 px-6 py-2 rounded-lg border hover:bg-gray-50"><?= __('Cancel') ?></a>
        </div>
    </form>
    <?php if (can('tenants.delete')): ?>
        <div class="mt-8 pt-6 border-t">
            <h3 class="text-lg font-medium text-red-600 mb-2"><?= __('Danger Zone') ?></h3>
            <form method="POST" action="/tenants/<?= $tenant['id'] ?>/delete" data-confirm="<?= __('WARNING: This will permanently delete this tenant and all associated records. This is NOT reversible. Continue?') ?>">
                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                <button type="submit" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700 text-sm"><?= __('Delete Tenant') ?></button>
            </form>
        </div>
    <?php endif; ?>
</div>
<?php if ($tenant['is_main_tenant']): ?>
<script nonce="<?= h(csp_nonce()) ?>">
(function () {
    const start = document.getElementById('lease-start');
    const end = document.getElementById('lease-end');
    const moveOut = document.getElementById('move-out-date');
    if (!start) return;
    function sync() {
        const min = start.value || '';
        if (end) end.min = min;
        if (moveOut) moveOut.min = min;
    }
    start.addEventListener('change', sync);
    start.addEventListener('input', sync);
    sync();
})();
</script>
<?php endif; ?>
