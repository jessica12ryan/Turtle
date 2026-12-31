<div class="mb-8">
    <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= __('Home') ?></h1>
    <p class="text-gray-500 dark:text-gray-400 mt-1"><?= __('Welcome back') ?>, <?= h(\App\Core\Auth::instance()->user()['name']) ?></p>
</div>

<?php if (!empty($autoUpdatesDisabled)): ?>
    <div class="p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg mb-6 flex items-start space-x-3">
        <svg class="w-5 h-5 text-red-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>
        <div class="flex-1">
            <p class="text-sm font-medium text-red-800 dark:text-red-200"><?= __('Automatic updates are disabled.') ?></p>
            <a href="/settings?tab=updates" class="text-sm text-blue-600 dark:text-blue-400 hover:underline mt-1 inline-block" data-tooltip="<?= __('View this item') ?>"><?= __('Take action →') ?></a>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($rebuildRequired) || !empty($rebuildRequested)): ?>
    <div class="p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg mb-6">
        <div class="flex items-start space-x-3">
            <svg class="w-5 h-5 text-red-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>
            <div class="flex-1">
                <p class="text-sm font-semibold text-red-800 dark:text-red-200"><?= __('Docker image rebuild required') ?></p>
                <p class="text-sm text-red-700 dark:text-red-300 mt-1"><?= __('A recent update includes Docker image changes. The app code was updated, but the container image must be rebuilt.') ?></p>
                <?php if (!empty($rebuildRequested)): ?>
                    <p class="text-sm text-red-700 dark:text-red-300 mt-2"><?= __('A rebuild was requested automatically. If a host rebuild watcher is installed, it will run shortly.') ?></p>
                <?php endif; ?>
                <p class="text-sm text-red-700 dark:text-red-300 mt-2"><?= __('Manual command (run on the host, in the Turtle directory):') ?></p>
                <pre class="mt-1 text-xs bg-red-100 dark:bg-red-950/40 text-red-900 dark:text-red-100 rounded px-3 py-2 overflow-x-auto">docker compose up -d --build app</pre>
                <p class="text-sm text-red-700 dark:text-red-300 mt-2"><?= __('Optional one-time setup for automatic rebuilds (run on the host):') ?></p>
                <pre class="mt-1 text-xs bg-red-100 dark:bg-red-950/40 text-red-900 dark:text-red-100 rounded px-3 py-2 overflow-x-auto">./scripts/install-rebuild-watcher.sh</pre>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($alerts['critical'])): ?>
        <div class="space-y-3 mb-6">
            <?php foreach ($alerts['critical'] as $a): ?>
                <div class="p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg flex items-start space-x-3">
                    <svg class="w-5 h-5 text-red-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>
                    <div class="flex-1">
                        <p class="text-sm font-medium text-red-800 dark:text-red-200"><?= h($a['msg']) ?></p>
                        <?php if (isset($a['links'])): ?>
                            <div class="mt-1 space-y-1">
                                <?php foreach ($a['links'] as $link): ?>
                                    <a href="<?= h($link['href']) ?>" class="block text-sm text-blue-600 dark:text-blue-400 hover:underline" data-tooltip="<?= h($link['label']) ?>"><?= h($link['label']) ?> →</a>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif (isset($a['link'])): ?>
                            <a href="<?= h($a['link']) ?>" class="text-sm text-blue-600 dark:text-blue-400 hover:underline mt-1 inline-block" data-tooltip="<?= __('View this item') ?>"><?= __('Take action →') ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($alerts['warning'])): ?>
        <div class="space-y-3 mb-6">
            <?php foreach ($alerts['warning'] as $a): ?>
                <div class="p-4 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 rounded-lg flex items-start space-x-3">
                    <svg class="w-5 h-5 text-yellow-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/></svg>
                    <div class="flex-1">
                        <p class="text-sm font-medium text-yellow-800 dark:text-yellow-200"><?= h($a['msg']) ?></p>
                        <?php if (isset($a['links'])): ?>
                            <div class="mt-1 space-y-1">
                                <?php foreach ($a['links'] as $link): ?>
                                    <a href="<?= h($link['href']) ?>" class="block text-sm text-blue-600 dark:text-blue-400 hover:underline" data-tooltip="<?= h($link['label']) ?>"><?= h($link['label']) ?> →</a>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif (isset($a['link'])): ?>
                            <a href="<?= h($a['link']) ?>" class="text-sm text-blue-600 dark:text-blue-400 hover:underline mt-1 inline-block" data-tooltip="<?= __('View this item') ?>"><?= __('Take action →') ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
    <?php if (isset($stats['properties'])): ?>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-blue-600"><?= $stats['properties'] ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Properties') ?></p>
        </div>
    <?php endif; ?>
    <?php if (isset($stats['occupied']) && isset($stats['total_units'])): ?>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-teal-600"><?= $stats['occupied'] ?>/<?= $stats['total_units'] ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Occupancy') ?></p>
        </div>
    <?php endif; ?>
    <?php if (isset($stats['tenants'])): ?>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-green-600"><?= $stats['tenants'] ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Tenants') ?></p>
        </div>
    <?php endif; ?>
    <?php if (isset($stats['leases'])): ?>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-purple-600"><?= $stats['leases'] ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Documents') ?></p>
        </div>
    <?php endif; ?>
    <?php if (isset($stats['open_tickets'])): ?>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-orange-600"><?= $stats['open_tickets'] ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Open Tickets') ?></p>
        </div>
    <?php endif; ?>
    <?php if (isset($stats['applications'])): ?>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-indigo-600"><?= $stats['applications'] ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Applications') ?></p>
        </div>
    <?php endif; ?>
    <?php if (isset($stats['guest_chats'])): ?>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow p-4 text-center">
            <p class="text-2xl font-bold text-sky-600"><?= $stats['guest_chats'] ?></p>
            <p class="text-sm text-gray-500 dark:text-gray-400"><?= __('Guest Chats') ?></p>
        </div>
    <?php endif; ?>
</div>

<?php if (isset($recentTickets) && !empty($recentTickets)): ?>
    <div class="bg-white dark:bg-slate-800 rounded-lg shadow">
        <div class="px-6 py-4 border-b dark:border-slate-700 flex justify-between items-center">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('Recent Tickets') ?></h2>
            <a href="/tickets" class="text-sm text-blue-600 dark:text-blue-400 hover:underline" data-tooltip="<?= __('View all') ?>"><?= __('View all') ?></a>
        </div>
        <div class="p-6">
            <div class="space-y-3">
                <?php foreach ($recentTickets as $ticket): ?>
                    <a href="/tickets/<?= $ticket['id'] ?>" class="block p-4 border dark:border-slate-700 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="font-medium text-gray-800 dark:text-gray-200"><?= h($ticket['subject']) ?></p>
                                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1"><?= h($ticket['property_name']) ?> - <?= h($ticket['tenant_name']) ?></p>
                            </div>
                            <span class="px-2 py-1 text-xs rounded-full <?= $ticket['status'] === 'open' ? 'bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200' : ($ticket['status'] === 'in_progress' ? 'bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200' : ($ticket['status'] === 'awaiting_parts' ? 'bg-purple-100 dark:bg-purple-900 text-purple-800 dark:text-purple-200' : ($ticket['status'] === 'awaiting_contractor' ? 'bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-200' : ($ticket['status'] === 'closed' ? 'bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200' : 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200')))) ?>"><?= h(ucfirst(str_replace('_', ' ', $ticket['status']))) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($rentInfo)): ?>
    <div class="bg-white dark:bg-slate-800 rounded-lg shadow mt-6">
        <div class="px-6 py-4 border-b dark:border-slate-700">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('My Rent') ?></h2>
        </div>
        <div class="p-6 space-y-3">
            <?php foreach ($rentInfo as $r): ?>
                <div class="flex items-center justify-between p-4 border dark:border-slate-700 rounded-lg">
                    <div>
                        <p class="font-medium text-gray-800 dark:text-gray-200"><?= h($r['name']) ?></p>
                        <?php if ($r['rent_amount'] > 0): ?>
                            <p class="text-sm text-gray-500 dark:text-gray-400">$<?= number_format($r['rent_amount'], 2) ?> <?= __('per month') ?> — <?= __('Due') ?>: <?php $d = (int)($r['rent_due_day'] ?? 0); if ($d) { $s = 'th'; if (!in_array($d % 100, [11,12,13])) { switch ($d % 10) { case 1: $s='st'; break; case 2: $s='nd'; break; case 3: $s='rd'; break; } } echo $d . $s; } else { echo '—'; } ?> <?= __('day of the month') ?></p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1"><?= __('Pay Period') ?>: <?= h($r['period_label'] ?? '') ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="text-right">
                        <?php if ($r['status'] === 'paid'): ?>
                            <span class="text-xs bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200 px-3 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Paid') ?></span>
                            <?php if ($r['last_payment_date']): ?>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1"><?= h($r['last_payment_date']) ?></p>
                            <?php endif; ?>
                        <?php elseif ($r['status'] === 'partial'): ?>
                            <span class="text-xs bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200 px-3 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Partial') ?></span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">$<?= number_format($r['paid_amount'], 2) ?> <?= __('paid') ?></p>
                        <?php elseif ($r['status'] === 'vacant'): ?>
                            <span class="text-xs bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400 px-3 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Vacant') ?></span>
                        <?php elseif ($r['status'] === 'exempt'): ?>
                            <span class="text-xs bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-200 px-3 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Exempt') ?></span>
                        <?php elseif ($r['status'] === 'unpaid'): ?>
                            <span class="text-xs bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200 px-3 py-1 rounded-full font-medium" data-tooltip="<?= __('Rent payment status') ?>"><?= __('Unpaid') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($properties)): ?>
    <div class="bg-white dark:bg-slate-800 rounded-lg shadow mt-6">
        <div class="px-6 py-4 border-b dark:border-slate-700">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('My Properties') ?></h2>
        </div>
        <div class="p-6 space-y-3">
            <?php foreach ($properties as $property): ?>
                <a href="/properties/<?= $property['id'] ?>" class="block p-4 border dark:border-slate-700 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700">
                    <p class="font-medium text-gray-800 dark:text-gray-200"><?= h($property['name']) ?></p>
                    <p class="text-sm text-gray-500 dark:text-gray-400"><?= h($property['landlord_name']) ?></p>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($openTickets)): ?>
    <div class="bg-white dark:bg-slate-800 rounded-lg shadow mt-6">
        <div class="px-6 py-4 border-b dark:border-slate-700 flex justify-between items-center">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200"><?= __('Open Tickets') ?></h2>
            <a href="/tickets" class="text-sm text-blue-600 dark:text-blue-400 hover:underline" data-tooltip="<?= __('View all') ?>"><?= __('View all') ?></a>
        </div>
        <div class="p-6 space-y-3">
            <?php foreach ($openTickets as $ticket): ?>
                <a href="/tickets/<?= $ticket['id'] ?>" class="block p-4 border dark:border-slate-700 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700">
                    <div class="flex justify-between items-start">
                        <div>
                            <p class="font-medium text-gray-800 dark:text-gray-200"><?= h($ticket['subject']) ?></p>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1"><?= h($ticket['property_name']) ?> - <?= h($ticket['tenant_name']) ?></p>
                        </div>
                        <span class="px-2 py-1 text-xs rounded-full <?= $ticket['status'] === 'open' ? 'bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200' : ($ticket['status'] === 'in_progress' ? 'bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200' : ($ticket['status'] === 'awaiting_parts' ? 'bg-purple-100 dark:bg-purple-900 text-purple-800 dark:text-purple-200' : ($ticket['status'] === 'awaiting_contractor' ? 'bg-indigo-100 dark:bg-indigo-900 text-indigo-800 dark:text-indigo-200' : 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200'))) ?>"><?= h(ucfirst(str_replace('_', ' ', $ticket['status']))) ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
