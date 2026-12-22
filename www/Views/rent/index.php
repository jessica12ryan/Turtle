<h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6"><?= __('Rent Dashboard') ?></h1>

<?php if (empty($rentData)): ?>
    <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-6 text-center">
        <p class="text-gray-500 dark:text-gray-400"><?= __('No properties with rent configured. Set a rent amount on a property to get started.') ?></p>
    </div>
<?php else: ?>
    <!-- Totals -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-blue-600">$<?= number_format((float)($totalExpected ?? 0), 2) ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Total Expected') ?></p>
        </div>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-green-600">$<?= number_format((float)($totalCollected ?? 0), 2) ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Total Collected') ?></p>
        </div>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-<?= $totalCollected >= $totalExpected ? 'green' : 'orange' ?>-600"><?= count($rentData) ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Properties') ?></p>
        </div>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-purple-600"><?= count(array_filter($rentData, fn($p) => $p['rent_status'] === 'paid')) ?>/<?= count($rentData) ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Paid This Period') ?></p>
        </div>
    </div>

    <div class="bg-white dark:bg-slate-800 rounded-lg shadow overflow-hidden">
        <div class="md:hidden divide-y divide-gray-200 dark:divide-gray-700">
            <?php foreach ($rentData as $prop): ?>
                <div class="p-4 space-y-2">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="/properties/<?= $prop['id'] ?>" class="text-blue-600 dark:text-blue-400 hover:underline font-medium break-words"><?= h($prop['name']) ?></a>
                            <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5"><?= h($prop['period_label'] ?? '') ?></div>
                        </div>
                        <?php if ($prop['rent_status'] === 'paid'): ?>
                            <span class="shrink-0 text-xs bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Paid') ?></span>
                        <?php elseif ($prop['rent_status'] === 'partial'): ?>
                            <span class="shrink-0 text-xs bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Partial') ?></span>
                        <?php elseif ($prop['rent_status'] === 'vacant'): ?>
                            <span class="shrink-0 text-xs bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Vacant') ?></span>
                        <?php elseif ($prop['rent_status'] === 'exempt'): ?>
                            <span class="shrink-0 text-xs bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-200 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Exempt') ?></span>
                        <?php elseif ($prop['rent_status'] === 'not_set'): ?>
                            <span class="shrink-0 text-xs bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Not Set') ?></span>
                        <?php else: ?>
                            <span class="shrink-0 text-xs bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Unpaid') ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                        <div><span class="text-gray-500 dark:text-gray-400"><?= __('Tenants') ?>:</span> <span class="text-gray-700 dark:text-gray-300"><?= $prop['tenants_count'] ?></span></div>
                        <div><span class="text-gray-500 dark:text-gray-400"><?= __('Due Day') ?>:</span> <span class="text-gray-700 dark:text-gray-300"><?= h($prop['rent_due_day'] ?? '—') ?></span></div>
                        <div><span class="text-gray-500 dark:text-gray-400"><?= __('Monthly Rent') ?>:</span> <span class="font-medium text-gray-900 dark:text-gray-200">$<?= number_format((float)($prop['rent_amount'] ?? 0), 2) ?></span></div>
                        <div><span class="text-gray-500 dark:text-gray-400"><?= __('This Period') ?>:</span> <span class="font-medium text-gray-900 dark:text-gray-200">$<?= number_format((float)($prop['paid_amount'] ?? 0), 2) ?></span></div>
                    </div>
                    <div class="text-sm text-gray-600 dark:text-gray-400">
                        <span class="text-gray-500 dark:text-gray-400"><?= __('Last Payment') ?>:</span>
                        <?php if ($prop['last_payment_date']): ?>
                            <?= h($prop['last_payment_date']) ?>
                            <span class="text-xs text-gray-600 dark:text-gray-400">($<?= number_format($prop['last_payment_amount'], 2) ?>)</span>
                        <?php else: ?>
                            <span class="text-gray-400 dark:text-gray-500">—</span>
                        <?php endif; ?>
                    </div>
                    <div class="pt-1">
                        <a href="/properties/<?= $prop['id'] ?>/rent" class="text-blue-600 dark:text-blue-400 hover:underline text-sm" data-tooltip="<?= __('View this item') ?>"><?= __('Manage') ?></a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="hidden md:block overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Property') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Tenants') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Monthly Rent') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Due Day') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('This Period') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Status') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Last Payment') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 dark:text-gray-300 uppercase"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                <?php foreach ($rentData as $prop): ?>
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                        <td class="px-6 py-4">
                            <a href="/properties/<?= $prop['id'] ?>" class="text-blue-600 dark:text-blue-400 hover:underline font-medium"><?= h($prop['name']) ?></a>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400"><?= $prop['tenants_count'] ?></td>
                        <td class="px-6 py-4 text-sm font-medium text-gray-900 dark:text-gray-200">$<?= number_format((float)($prop['rent_amount'] ?? 0), 2) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400"><?= h($prop['rent_due_day'] ?? '—') ?></td>
                        <td class="px-6 py-4 text-sm font-medium text-gray-900 dark:text-gray-200">
                            $<?= number_format((float)($prop['paid_amount'] ?? 0), 2) ?>
                            <span class="block text-xs font-normal text-gray-500 dark:text-gray-400"><?= h($prop['period_label'] ?? '') ?></span>
                        </td>
                        <td class="px-6 py-4">
                            <?php if ($prop['rent_status'] === 'paid'): ?>
                                <span class="text-xs bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Paid') ?></span>
                            <?php elseif ($prop['rent_status'] === 'partial'): ?>
                                <span class="text-xs bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Partial') ?></span>
                            <?php elseif ($prop['rent_status'] === 'vacant'): ?>
                                <span class="text-xs bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Vacant') ?></span>
                            <?php elseif ($prop['rent_status'] === 'exempt'): ?>
                                <span class="text-xs bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-200 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Exempt') ?></span>
                            <?php elseif ($prop['rent_status'] === 'not_set'): ?>
                                <span class="text-xs bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Not Set') ?></span>
                            <?php else: ?>
                                <span class="text-xs bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200 px-2 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Unpaid') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400">
                            <?php if ($prop['last_payment_date']): ?>
                                <?= h($prop['last_payment_date']) ?><br>
                                <span class="text-xs text-gray-600 dark:text-gray-400">$<?= number_format($prop['last_payment_amount'], 2) ?></span>
                            <?php else: ?>
                                <span class="text-gray-400 dark:text-gray-500">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4">
                            <a href="/properties/<?= $prop['id'] ?>/rent" class="text-blue-600 dark:text-blue-400 hover:underline text-sm" data-tooltip="<?= __('View this item') ?>"><?= __('Manage') ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (isset($pagination)): ?>
            <?php include base_path('www/Views/partials/pagination.php'); ?>
        <?php endif; ?>
    </div>
<?php endif; ?>
