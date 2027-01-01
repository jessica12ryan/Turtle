<?php $hasMainPhoto = false;
$mainPhotoId = null;
foreach ($photos as $ph) { if ($ph['is_main']) { $hasMainPhoto = true; $mainPhotoId = $ph['id']; break; } } ?>

<div class="flex justify-between items-center mb-6">
    <div class="flex items-center space-x-4">
        <?php if ($hasMainPhoto): ?>
            <img src="/properties/<?= $property['id'] ?>/photos/<?= $mainPhotoId ?>" alt="Main photo" class="w-16 h-16 rounded-lg object-cover flex-shrink-0">
        <?php endif; ?>
        <div>
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= h($property['name']) ?></h1>
            <p class="text-gray-500"><?= h($property['address']) ?><?= !empty($property['apt_suite']) ? ', ' . h($property['apt_suite']) : '' ?>, <?= h($property['city']) ?>, <?= h($property['province']) ?><?= !empty($property['postal_code']) ? ', ' . h($property['postal_code']) : '' ?><?= ($property['country'] ?? 'CA') !== 'CA' ? ', ' . h($property['country']) : '' ?></p>
        </div>
    </div>
    <div class="flex space-x-3">
        <?php if ($canManageProperty && can('properties.edit')): ?>
            <a href="/properties/<?= $property['id'] ?>/edit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm" data-tooltip="<?= __('Edit this item') ?>"><?= __('Edit') ?></a>
        <?php endif; ?>
        <?php if ($canManageProperty && can('properties.edit')): ?>
            <form method="POST" action="/properties/<?= $property['id'] ?>/listed" class="inline">
                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                <button type="submit" class="<?= $property['listed'] ? 'bg-gray-500' : 'bg-green-600' ?> text-white px-4 py-2 rounded-lg hover:opacity-90 text-sm" data-tooltip="<?= $property['listed'] ? __('Unlist Property') : __('List Property') ?>"><?= $property['listed'] ? __('Unlist Property') : __('List Property') ?></button>
            </form>
        <?php endif; ?>
        <?php if ($canManageProperty && can('leases.create')): ?>
            <a href="/leases/create?property_id=<?= $property['id'] ?>" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm" data-tooltip="<?= __('Upload and manage documents') ?>"><?= __('Upload Document') ?></a>
        <?php endif; ?>
        <?php if (can('tickets.create')): ?>
            <a href="/tickets/create?property_id=<?= $property['id'] ?>" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm" data-tooltip="<?= __('View maintenance tickets') ?>"><?= __('New Ticket') ?></a>
        <?php endif; ?>
        <?php if ($canManageProperty && can('properties.archive')): ?>
            <form method="POST" action="/properties/<?= $property['id'] ?>/delete" class="inline" data-confirm="<?= __('WARNING: This will archive this property and all its associated tenants, leases, and tickets. This is not reversible. Continue?') ?>">
                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                <button type="submit" class="bg-orange-600 text-white px-4 py-2 rounded-lg hover:bg-orange-700 text-sm" data-tooltip="<?= __('Archive this item') ?>"><?= __('Archive') ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>
<div class="bg-white dark:bg-slate-800 rounded-lg shadow mb-6">
    <div class="px-6 py-4 border-b dark:border-slate-700">
        <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('Property Details') ?></h2>
    </div>
    <div class="p-6">
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <dt class="text-sm font-medium text-gray-500 dark:text-gray-400"><?= __('Landlord') ?></dt>
                <dd class="text-sm text-gray-900 dark:text-gray-100"><?= h($property['landlord_name']) ?></dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500 dark:text-gray-400"><?= __('Property Manager') ?></dt>
                <dd class="text-sm text-gray-900 dark:text-gray-100"><?= $property['property_manager_name'] ? h($property['property_manager_name']) : '<span class="text-gray-400 dark:text-gray-500">—</span>' ?></dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500 dark:text-gray-400"><?= __('Heating Type') ?></dt>
                <dd class="text-sm text-gray-900 dark:text-gray-100"><?= $property['heating_type'] ? h($property['heating_type']) : '<span class="text-gray-400 dark:text-gray-500">—</span>' ?></dd>
            </div>
            <?php if (empty($isMaintenanceOnly)): ?>
            <div>
                <dt class="text-sm font-medium text-gray-500 dark:text-gray-400"><?= __('Security Deposit') ?></dt>
                <dd class="text-sm text-gray-900 dark:text-gray-100"><?= ($property['security_deposit'] ?? 0) > 0 ? '$' . number_format($property['security_deposit'], 2) : '<span class="text-gray-400 dark:text-gray-500">—</span>' ?></dd>
            </div>
            <?php if ($mainTenantLeaseType): ?>
            <div>
                <dt class="text-sm font-medium text-gray-500 dark:text-gray-400"><?= __('Lease Type') ?></dt>
                <dd class="text-sm text-gray-900 dark:text-gray-100"><?= h(__(ucwords(str_replace('_', ' ', $mainTenantLeaseType)))) ?></dd>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </dl>
    </div>
</div>

<?php if (can('rents.access') && ($property['rent_amount'] ?? 0) > 0): ?>
<div class="bg-white dark:bg-slate-800 rounded-lg shadow mb-6">
    <div class="px-6 py-4 border-b dark:border-slate-700 flex justify-between items-center">
        <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('Rent') ?></h2>
        <a href="/properties/<?= $property['id'] ?>/rent" class="text-sm text-blue-600 dark:text-blue-400 hover:underline"><?= __('View Details') ?></a>
    </div>
    <div class="p-6">
        <?php
        $lastPayment = $lastRentPayment ?? null;
        $currentStart = (string)($status['start'] ?? \App\Core\RentPeriod::forDate(date('Y-m-d'), $dueDay));
        $nextDuePeriod = null;
        $foundCurrent = false;
        foreach (($periods ?? []) as $period) {
            $start = (string)($period['start'] ?? '');
            if ($start === $currentStart) {
                $foundCurrent = true;
            }
            if (!$foundCurrent) {
                continue;
            }
            if (empty($period['expected']) || !empty($period['exempt'])) {
                continue;
            }
            if (in_array(($period['status'] ?? ''), ['unpaid', 'partial'], true)) {
                $nextDuePeriod = $period;
                break;
            }
        }
        $nextDueAmount = $nextDuePeriod !== null
            ? max(0.0, (float)($property['rent_amount'] ?? 0) - (float)($nextDuePeriod['paid_amount'] ?? 0))
            : 0.0;
        $nextDueLabel = $nextDuePeriod['label'] ?? '';
        ?>
        <div class="grid grid-cols-1 sm:grid-cols-3 xl:grid-cols-5 gap-4 mb-4">
            <div class="text-center p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                <p class="text-xs text-gray-500 dark:text-gray-400 uppercase"><?= __('Monthly Rent') ?></p>
                <p class="text-xl font-bold text-gray-800 dark:text-gray-100">$<?= number_format($property['rent_amount'], 2) ?></p>
            </div>
            <div class="text-center p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                <p class="text-xs text-gray-500 dark:text-gray-400 uppercase"><?= __('Due Day') ?></p>
                <p class="text-xl font-bold text-gray-800 dark:text-gray-100"><?= h($property['rent_due_day'] ?? '—') ?></p>
            </div>
            <div class="text-center p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                <p class="text-xs text-gray-500 dark:text-gray-400 uppercase"><?= __('Last Payment') ?></p>
                <?php if ($lastPayment): ?>
                    <p class="text-xl font-bold text-gray-800 dark:text-gray-100">$<?= number_format((float)($lastPayment['amount'] ?? 0), 2) ?></p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1"><?= h($lastPayment['payment_date'] ?? '') ?></p>
                <?php else: ?>
                    <p class="text-xl font-bold text-gray-400">—</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1"><?= __('No payments') ?></p>
                <?php endif; ?>
            </div>
            <div class="text-center p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                <p class="text-xs text-gray-500 dark:text-gray-400 uppercase"><?= __('This Period') ?></p>
                <p class="text-xs text-gray-500 dark:text-gray-400"><?= h($status['label']) ?></p>
                <?php if ($status['status'] === 'paid'): ?>
                    <p class="text-xl font-bold text-green-600">$<?= number_format($status['paid_amount'], 2) ?></p>
                    <span class="text-xs bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200 px-2 py-0.5 rounded"><?= __('Paid') ?></span>
                <?php elseif ($status['status'] === 'partial'): ?>
                    <p class="text-xl font-bold text-yellow-600">$<?= number_format($status['paid_amount'], 2) ?></p>
                    <p class="text-xs text-red-600 dark:text-red-400 mt-1"><?= __('Still owing: :amount', [':amount' => '$' . number_format(max(0.0, (float)($property['rent_amount'] ?? 0) - (float)($status['paid_amount'] ?? 0)), 2)]) ?></p>
                    <span class="text-xs bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200 px-2 py-0.5 rounded"><?= __('Partial') ?></span>
                <?php elseif ($status['status'] === 'exempt'): ?>
                    <p class="text-xl font-bold text-gray-500">—</p>
                    <span class="text-xs bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-200 px-2 py-0.5 rounded"><?= __('Exempt') ?></span>
                <?php elseif ($status['status'] === 'vacant'): ?>
                    <p class="text-xl font-bold text-gray-500">—</p>
                    <span class="text-xs bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400 px-2 py-0.5 rounded"><?= __('Vacant') ?></span>
                <?php elseif ($status['status'] === 'unpaid'): ?>
                    <p class="text-xl font-bold text-red-600">$0.00</p>
                    <span class="text-xs bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200 px-2 py-0.5 rounded"><?= __('Unpaid') ?></span>
                <?php else: ?>
                    <p class="text-xl font-bold text-gray-400 dark:text-gray-500">—</p>
                <?php endif; ?>
            </div>
            <div class="text-center p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                <p class="text-xs text-gray-500 dark:text-gray-400 uppercase"><?= __('Next Payment') ?></p>
                <?php if (($property['rent_amount'] ?? 0) > 0 && $hasActiveTenant && $nextDuePeriod !== null): ?>
                    <?php $isOverdueNext = (string)($nextDuePeriod['start'] ?? '') <= $currentStart; ?>
                    <p class="text-xl font-bold <?= $isOverdueNext ? 'text-red-600 dark:text-red-400' : 'text-gray-800 dark:text-gray-100' ?>">$<?= number_format($nextDueAmount, 2) ?></p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1"><?= h($nextDueLabel) ?></p>
                <?php else: ?>
                    <p class="text-xl font-bold text-gray-400">—</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1"><?= __('No payments') ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php if (!$hasActiveTenant): ?>
            <p class="mt-4 text-sm text-gray-600 dark:text-gray-300"><?= __('No rent is expected while this property has no tenant. Payment history is kept below.') ?></p>
        <?php endif; ?>
        <?php if (!empty($payments)): ?>
            <details class="mt-4">
                <summary class="text-sm text-blue-600 hover:underline cursor-pointer"><?= __('Payment History') ?> (<?= count($payments) ?>)</summary>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b dark:border-slate-700 text-left">
                                <th class="py-2 pr-3 font-medium text-gray-500 dark:text-gray-400"><?= __('Pay Period') ?></th>
                                <th class="py-2 pr-3 font-medium text-gray-500 dark:text-gray-400"><?= __('Date') ?></th>
                                <th class="py-2 pr-3 font-medium text-gray-500 dark:text-gray-400"><?= __('Tenant') ?></th>
                                <th class="py-2 pr-3 font-medium text-gray-500 dark:text-gray-400"><?= __('Amount') ?></th>
                                <th class="py-2 pr-3 font-medium text-gray-500 dark:text-gray-400"><?= __('Method') ?></th>
                                <th class="py-2 pr-3 font-medium text-gray-500 dark:text-gray-400"><?= __('Type') ?></th>
                                <th class="py-2 pr-3 font-medium text-gray-500 dark:text-gray-400"><?= __('Recorded By') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($payments, 0, 10) as $pym): ?>
                                <tr class="border-b border-gray-100 dark:border-slate-700">
                                    <td class="py-2 pr-3 text-gray-600 dark:text-gray-300"><?= h(!empty($pym['period_start']) ? $pym['period_start'] : \App\Core\RentPeriod::forDate($pym['payment_date'], $dueDay)) ?></td>
                                    <td class="py-2 pr-3 text-gray-900 dark:text-gray-200"><?= h($pym['payment_date']) ?><?php if (!empty($pym['archived_at'])): ?> <span class="text-xs text-orange-600"><?= __('Archived') ?></span><?php endif; ?></td>
                                    <td class="py-2 pr-3 text-gray-900 dark:text-gray-200"><?= h($pym['tenant_name']) ?></td>
                                    <td class="py-2 pr-3 font-medium text-gray-900 dark:text-gray-200">$<?= number_format($pym['amount'], 2) ?></td>
                                    <td class="py-2 pr-3 capitalize text-gray-900 dark:text-gray-200"><?= h(str_replace('_', ' ', $pym['payment_method'] ?? '—')) ?></td>
                                    <td class="py-2 pr-3 text-gray-900 dark:text-gray-200"><?= !empty($pym['is_security_deposit']) ? '<span class="text-xs bg-purple-100 dark:bg-purple-900 text-purple-800 dark:text-purple-200 px-2 py-0.5 rounded font-medium">' . __('Deposit Paid') . '</span>' : '<span class="text-gray-400 dark:text-gray-500">—</span>' ?></td>
                                    <td class="py-2 pr-3 text-gray-500 dark:text-gray-400"><?= h($pym['recorded_by_name']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endif; ?>
        <?php if ($canManageProperty && can('rents.payments.create') && $hasActiveTenant): ?>
            <form method="POST" action="/properties/<?= $property['id'] ?>/rent" class="mt-4 p-4 border border-gray-200 dark:border-gray-600 rounded-lg bg-white dark:bg-slate-800">
                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                <h4 class="text-sm font-semibold text-gray-800 dark:text-gray-200 mb-3"><?= __('Record Payment') ?></h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Amount') ?> <span class="text-red-500">*</span></label>
                        <input type="number" name="amount" step="0.01" min="0.01" required class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded px-2 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="0.00">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Date') ?> <span class="text-red-500">*</span></label>
                        <input type="date" name="payment_date" value="<?= date('Y-m-d') ?>" required class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded px-2 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Method') ?></label>
                        <select name="payment_method" class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded px-2 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value=""><?= __('— Select —') ?></option>
                            <option value="cash"><?= __('Cash') ?></option>
                            <option value="e-transfer"><?= __('E-Transfer') ?></option>
                            <option value="cheque"><?= __('Cheque') ?></option>
                            <option value="credit_card"><?= __('Credit Card') ?></option>
                            <option value="debit"><?= __('Debit') ?></option>
                            <option value="other"><?= __('Other') ?></option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Pay Period') ?></label>
                        <select name="period_start" class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded px-2 py-1.5 text-sm focus:ring-2 focus:ring-blue-500">
                            <?php foreach ($periods as $period): ?>
                                <?php if (!empty($period['expected'])): ?>
                                    <option value="<?= h($period['start']) ?>" <?= $period['start'] === $defaultPeriod ? 'selected' : '' ?>><?= h($period['label']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Reference') ?></label>
                        <input type="text" name="reference" class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded px-2 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="<?= __('Cheque #, transaction ID, etc.') ?>">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1"><?= __('Notes') ?></label>
                        <input type="text" name="notes" class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 rounded px-2 py-1.5 text-sm focus:ring-2 focus:ring-blue-500" placeholder="<?= __('Optional notes') ?>">
                    </div>
                </div>
                <div class="mt-3">
                    <label class="flex items-center space-x-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="is_security_deposit" value="1" class="rounded border-gray-300 dark:border-gray-600 text-blue-600 focus:ring-blue-500">
                        <span><?= __('Security Deposit') ?></span>
                    </label>
                </div>
                <button type="submit" class="mt-3 bg-blue-600 text-white px-4 py-1.5 rounded-lg hover:bg-blue-700 text-sm font-medium"><?= __('Record Payment') ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow">
            <div class="px-6 py-4 border-b dark:border-slate-700 flex justify-between items-center">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('Tenants') ?></h2>
                <?php if ($canManageProperty && can('tenants.create')): ?>
                    <a href="/tenants/create?property_id=<?= $property['id'] ?>" class="text-sm text-blue-600 dark:text-blue-400 hover:underline"><?= __('Add Tenant') ?></a>
                <?php endif; ?>
            </div>
            <div class="p-6">
                <?php if (empty($tenants)): ?>
                    <p class="text-gray-500 dark:text-gray-400 text-sm"><?= __('No tenants assigned.') ?></p>
                <?php else: ?>
                    <ul class="divide-y dark:divide-gray-700">
                        <?php foreach ($tenants as $t): ?>
                            <li class="py-3 flex justify-between items-center">
                                <div>
                                    <?php if (can('tenants.access')): ?>
                                        <a href="/tenants/<?= $t['id'] ?>" class="text-blue-600 dark:text-blue-400 hover:underline font-medium"><?= h($t['name']) ?></a>
                                    <?php else: ?>
                                        <span class="font-medium text-gray-800 dark:text-gray-200"><?= h($t['name']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($t['is_main_tenant']): ?>
                                        <span class="text-xs bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200 px-2 py-0.5 rounded ml-2"><?= __('Main') ?></span>
                                    <?php endif; ?>
                                    <?php if (empty($isMaintenanceOnly) && !empty($t['lease_type'])): ?>
                                        <span class="text-xs text-gray-500 dark:text-gray-400 ml-2"><?= h(__(ucwords(str_replace('_', ' ', $t['lease_type'])))) ?></span>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php if (!empty($canViewDocuments)): ?>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow">
            <div class="px-6 py-4 border-b dark:border-slate-700">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('Documents') ?></h2>
            </div>
            <div class="p-6">
                <?php if (empty($leases)): ?>
                    <p class="text-gray-500 dark:text-gray-400 text-sm"><?= __('No documents uploaded.') ?></p>
                <?php else: ?>
                    <ul class="divide-y dark:divide-gray-700">
                        <?php foreach ($leases as $l): ?>
                            <li class="py-3"><a href="/leases/<?= $l['id'] ?>" class="text-blue-600 dark:text-blue-400 hover:underline"><?= h($l['title']) ?></a> <span class="text-sm text-gray-500 dark:text-gray-400">(<?= $l['documents_count'] ?> docs)</span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <div class="bg-white dark:bg-slate-800 rounded-lg shadow">
        <div class="px-6 py-4 border-b dark:border-slate-700">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('Recent Tickets') ?></h2>
        </div>
        <div class="p-6">
            <?php if (empty($tickets)): ?>
                <p class="text-gray-500 dark:text-gray-400 text-sm"><?= __('No tickets.') ?></p>
            <?php else: ?>
                <ul class="divide-y dark:divide-gray-700">
                    <?php foreach ($tickets as $t): ?>
                        <?php
                            $viewer = $user ?? (\App\Core\Auth::instance()->user() ?? []);
                            $canOpenTicket = !(is_tenant_only_user($viewer) && ($t['status'] ?? '') === 'closed');
                            $ticketStatus = (string)($t['status'] ?? 'open');
                        ?>
                        <li class="py-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <?php if ($canOpenTicket): ?>
                                        <a href="/tickets/<?= $t['id'] ?>" class="text-blue-600 dark:text-blue-400 hover:underline text-sm"><?= h($t['subject']) ?></a>
                                    <?php else: ?>
                                        <span class="text-sm text-gray-700 dark:text-gray-300"><?= h($t['subject']) ?></span>
                                    <?php endif; ?>
                                    <span class="text-xs text-gray-500 dark:text-gray-400 block"><?= h($t['tenant_name']) ?></span>
                                </div>
                                <span class="shrink-0 px-2 py-1 text-xs rounded-full <?= $ticketStatus === 'open' ? 'bg-yellow-100 text-yellow-800' : ($ticketStatus === 'in_progress' ? 'bg-blue-100 text-blue-800' : ($ticketStatus === 'awaiting_parts' ? 'bg-purple-100 text-purple-800' : ($ticketStatus === 'awaiting_contractor' ? 'bg-indigo-100 text-indigo-800' : ($ticketStatus === 'awaiting_tenant' ? 'bg-amber-100 text-amber-800' : ($ticketStatus === 'closed' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'))))) ?>"><?= ucfirst(str_replace('_', ' ', $ticketStatus)) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($canManageProperty && !empty($photos)): ?>
<div class="bg-white dark:bg-slate-800 rounded-lg shadow mb-6">
    <div class="px-6 py-4 border-b dark:border-slate-700">
        <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('Photos') ?></h2>
    </div>
    <div class="p-6">
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
            <?php foreach ($photos as $ph): ?>
                <div class="relative group border dark:border-slate-700 rounded-lg overflow-hidden <?= $ph['is_main'] ? 'ring-2 ring-blue-500' : '' ?>">
                    <img src="/properties/<?= $property['id'] ?>/photos/<?= $ph['id'] ?>" alt="<?= h($ph['original_name']) ?>" class="w-full h-32 object-cover">
                    <?php if ($ph['is_main']): ?>
                        <span class="absolute top-1 left-1 bg-blue-600 text-white text-xs px-2 py-0.5 rounded"><?= __('Main') ?></span>
                    <?php endif; ?>
                    <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition flex items-center justify-center space-x-2">
                        <a href="/properties/<?= $property['id'] ?>/photos/<?= $ph['id'] ?>/download" class="bg-white dark:bg-slate-800 text-gray-800 dark:text-gray-200 p-2 rounded-full hover:bg-gray-100 dark:hover:bg-gray-700" title="<?= __('Download') ?>">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>
