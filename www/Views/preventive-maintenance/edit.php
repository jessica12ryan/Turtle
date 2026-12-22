<?php
$defaultMode = old('next_mode', !empty($item['service_interval']) ? 'interval' : 'date');
?>
<h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6"><?= __('Edit Preventive Maintenance Item') ?></h1>
<div class="bg-white dark:bg-slate-900 rounded-lg shadow p-6 max-w-2xl">
    <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/update" x-data="{ mode: '<?= h($defaultMode) ?>', initialDate: '<?= h(old('initial_service_date', $item['initial_service_date'])) ?>' }">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Property') ?> <span class="text-red-500">*</span></label>
            <select name="property_id" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required>
                <option value=""><?= __('Select Property') ?></option>
                <?php foreach ($properties as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= (string)old('property_id', $item['property_id']) === (string)$p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Item Name') ?> <span class="text-red-500">*</span></label>
            <input type="text" name="title" value="<?= old('title', $item['title']) ?>" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required>
        </div>

        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Details') ?></label>
            <textarea name="description" rows="4" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500"><?= old('description', $item['description'] ?? '') ?></textarea>
        </div>

        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Initial Service Date') ?> <span class="text-red-500">*</span></label>
            <input type="date" name="initial_service_date" value="<?= old('initial_service_date', $item['initial_service_date']) ?>" x-model="initialDate" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required>
        </div>

        <div class="mb-6 border border-gray-200 dark:border-slate-700 rounded-lg p-4">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2"><?= __('Next Scheduled Service') ?> <span class="text-red-500">*</span></label>
            <div class="flex gap-4 mb-3 text-sm">
                <label class="inline-flex items-center gap-2">
                    <input type="radio" name="next_mode" value="date" x-model="mode" class="text-blue-600">
                    <span><?= __('Set by date') ?></span>
                </label>
                <label class="inline-flex items-center gap-2">
                    <input type="radio" name="next_mode" value="interval" x-model="mode" class="text-blue-600">
                    <span><?= __('Set by interval') ?></span>
                </label>
            </div>

            <div x-show="mode === 'date'">
                <input type="date" name="next_service_date" value="<?= old('next_service_date', $item['next_service_date']) ?>" :min="initialDate" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" :required="mode === 'date'">
            </div>

            <div x-show="mode === 'interval'" x-cloak>
                <select name="service_interval" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" :required="mode === 'interval'">
                    <option value=""><?= __('Select interval') ?></option>
                    <?php foreach (preventiveMaintenanceIntervalOptions() as $value => $label): ?>
                        <option value="<?= h($value) ?>" <?= old('service_interval', $item['service_interval'] ?? '') === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-gray-500 mt-1"><?= __('The next date will be calculated from the initial service date when saving.') ?></p>
            </div>
        </div>

        <div class="flex space-x-3">
            <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700"><?= __('Save Changes') ?></button>
            <a href="/preventive-maintenance/<?= (int)$item['id'] ?>" class="text-gray-600 dark:text-gray-300 px-6 py-2 rounded-lg border hover:bg-gray-50 dark:hover:bg-slate-800"><?= __('Cancel') ?></a>
        </div>
    </form>
</div>
