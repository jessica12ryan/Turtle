<?php
$canEdit = can('preventive_maintenance.edit');
$canLogService = can('preventive_maintenance.service_update');
$canArchive = can('preventive_maintenance.archive');
$canRestore = can('preventive_maintenance.restore');
$isArchived = !empty($item['archived_at']);
$next = (string)($item['next_service_date'] ?? '');
$isOverdue = !$isArchived && $next !== '' && $next < date('Y-m-d');
?>
<div class="flex justify-between items-start mb-6 gap-4">
    <div>
        <div class="flex items-center gap-3">
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= h($item['title']) ?></h1>
            <?php if ($isArchived): ?>
                <span class="inline-flex px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700"><?= __('Archived') ?></span>
            <?php elseif ($isOverdue): ?>
                <span class="inline-flex px-2 py-1 text-xs rounded-full bg-red-100 text-red-700"><?= __('Overdue') ?></span>
            <?php else: ?>
                <span class="inline-flex px-2 py-1 text-xs rounded-full bg-green-100 text-green-700"><?= __('Active') ?></span>
            <?php endif; ?>
        </div>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1"><?= h($item['property_name']) ?></p>
    </div>
    <div class="flex items-center gap-2">
        <?php if ($canEdit && !$isArchived): ?>
            <a href="/preventive-maintenance/<?= (int)$item['id'] ?>/edit" class="px-4 py-2 rounded-lg border text-sm hover:bg-gray-50 dark:hover:bg-slate-800"><?= __('Edit') ?></a>
        <?php endif; ?>
        <?php if ($canArchive && !$isArchived): ?>
            <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/delete" onsubmit="return confirm('<?= h(__('Archive this item?')) ?>')">
                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                <button type="submit" class="px-4 py-2 rounded-lg border border-orange-200 text-orange-700 text-sm hover:bg-orange-50"><?= __('Archive') ?></button>
            </form>
        <?php endif; ?>
        <?php if ($canRestore && $isArchived): ?>
            <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/restore">
                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                <button type="submit" class="px-4 py-2 rounded-lg border border-green-200 text-green-700 text-sm hover:bg-green-50"><?= __('Restore') ?></button>
            </form>
        <?php endif; ?>
        <a href="/preventive-maintenance" class="px-4 py-2 rounded-lg border text-sm hover:bg-gray-50 dark:hover:bg-slate-800"><?= __('Back') ?></a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-1 space-y-6">
        <div class="bg-white dark:bg-slate-900 rounded-lg shadow p-6">
            <h2 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-100"><?= __('Details') ?></h2>
            <dl class="space-y-3 text-sm">
                <div>
                    <dt class="text-gray-500 dark:text-gray-400"><?= __('Property') ?></dt>
                    <dd class="font-medium text-gray-800 dark:text-gray-100"><?= h($item['property_name']) ?></dd>
                </div>
                <div>
                    <dt class="text-gray-500 dark:text-gray-400"><?= __('Initial Service Date') ?></dt>
                    <dd class="font-medium text-gray-800 dark:text-gray-100"><?= h($item['initial_service_date']) ?></dd>
                </div>
                <div>
                    <dt class="text-gray-500 dark:text-gray-400"><?= __('Next Scheduled Service') ?></dt>
                    <dd class="font-medium <?= $isOverdue ? 'text-red-600' : 'text-gray-800 dark:text-gray-100' ?>"><?= h($item['next_service_date']) ?></dd>
                </div>
                <?php if (!empty($item['service_interval'])): ?>
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400"><?= __('Interval') ?></dt>
                        <dd class="font-medium text-gray-800 dark:text-gray-100"><?= h(preventiveMaintenanceIntervalOptions()[$item['service_interval']] ?? $item['service_interval']) ?></dd>
                    </div>
                <?php endif; ?>
                <div>
                    <dt class="text-gray-500 dark:text-gray-400"><?= __('Created By') ?></dt>
                    <dd class="text-gray-800 dark:text-gray-100"><?= h($item['created_by_name'] ?? '') ?></dd>
                </div>
                <div>
                    <dt class="text-gray-500 dark:text-gray-400"><?= __('Last Updated') ?></dt>
                    <dd class="text-gray-800 dark:text-gray-100"><?= h(display_time($item['updated_at'] ?? $item['created_at'])) ?></dd>
                </div>
            </dl>
            <?php if (!empty($item['description'])): ?>
                <div class="mt-4 pt-4 border-t border-gray-200 dark:border-slate-700">
                    <dt class="text-sm text-gray-500 dark:text-gray-400 mb-1"><?= __('Description') ?></dt>
                    <dd class="text-sm text-gray-800 dark:text-gray-100 whitespace-pre-line"><?= h($item['description']) ?></dd>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="lg:col-span-2 space-y-6">
        <?php if ($canLogService && !$isArchived): ?>
            <div class="bg-white dark:bg-slate-900 rounded-lg shadow p-6">
                <h2 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-100"><?= __('Log Service / Update') ?></h2>
                <form method="POST" action="/preventive-maintenance/<?= (int)$item['id'] ?>/log-service" x-data="{ mode: '<?= h(old('next_mode', !empty($item['service_interval']) ? 'interval' : 'date')) ?>' }">
                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Service Date') ?> <span class="text-red-500">*</span></label>
                        <input type="date" name="service_date" id="pm-service-date" value="<?= old('service_date', date('Y-m-d')) ?>" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required>
                    </div>

                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Comments') ?></label>
                        <textarea name="notes" rows="3" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" placeholder="<?= h(__('What was done, what was found, any notes...')) ?>"><?= old('notes') ?></textarea>
                    </div>

                    <div class="mb-4 border border-gray-200 dark:border-slate-700 rounded-lg p-4">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2"><?= __('Next Scheduled Service') ?> <span class="text-red-500">*</span></label>
                        <p class="text-xs text-gray-500 mb-3"><?= __('Setting a new next service date cancels the previous scheduled date.') ?></p>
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
                            <input type="date" name="next_service_date" id="pm-next-service-date" value="<?= old('next_service_date') ?>" min="<?= h(old('service_date', date('Y-m-d'))) ?>" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" :required="mode === 'date'">
                        </div>

                        <div x-show="mode === 'interval'" x-cloak>
                            <select name="service_interval" class="w-full border border-gray-300 dark:border-slate-600 dark:bg-slate-800 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" :required="mode === 'interval'">
                                <option value=""><?= __('Select interval') ?></option>
                                <?php foreach (preventiveMaintenanceIntervalOptions() as $value => $label): ?>
                                    <option value="<?= h($value) ?>" <?= old('service_interval', $item['service_interval'] ?? '') === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="text-xs text-gray-500 mt-1"><?= __('Calculated from the service date above.') ?></p>
                        </div>
                    </div>

                    <button type="submit" class="bg-blue-600 text-white px-5 py-2 rounded-lg hover:bg-blue-700"><?= __('Save Service Update') ?></button>
                </form>
            </div>
        <?php endif; ?>

        <div class="bg-white dark:bg-slate-900 rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 dark:border-slate-700">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100"><?= __('Service History') ?></h2>
            </div>
            <?php if (empty($logs)): ?>
                <div class="p-6 text-sm text-gray-500 dark:text-gray-400"><?= __('No service updates logged yet.') ?></div>
            <?php else: ?>
                <div class="divide-y divide-gray-200 dark:divide-slate-700">
                    <?php foreach ($logs as $log): ?>
                        <div class="p-4">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <div class="text-sm font-medium text-gray-800 dark:text-gray-100"><?= __('Service Date') ?>: <?= h($log['service_date']) ?></div>
                                    <div class="text-xs text-gray-500 mt-1">
                                        <?= h($log['created_by_name'] ?? '') ?> · <?= h(display_time($log['created_at'])) ?>
                                    </div>
                                </div>
                                <div class="text-xs text-gray-500 text-right">
                                    <?php if (!empty($log['previous_next_service_date'])): ?>
                                        <div><?= __('Previous next') ?>: <?= h($log['previous_next_service_date']) ?></div>
                                    <?php endif; ?>
                                    <div class="font-medium text-gray-700 dark:text-gray-300"><?= __('New next') ?>: <?= h($log['next_service_date']) ?></div>
                                    <?php if (!empty($log['service_interval'])): ?>
                                        <div><?= h(preventiveMaintenanceIntervalOptions()[$log['service_interval']] ?? $log['service_interval']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if (!empty($log['notes'])): ?>
                                <div class="mt-2 text-sm text-gray-700 dark:text-gray-300 whitespace-pre-line"><?= h($log['notes']) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<script nonce="<?= h(csp_nonce()) ?>">
(function () {
    const serviceDate = document.getElementById('pm-service-date');
    const nextDate = document.getElementById('pm-next-service-date');
    if (!serviceDate || !nextDate) return;
    function sync() {
        nextDate.min = serviceDate.value || '';
    }
    serviceDate.addEventListener('change', sync);
    serviceDate.addEventListener('input', sync);
    sync();
})();
</script>
