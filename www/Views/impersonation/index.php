<div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
    <div class="min-w-0">
        <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?= __('View As') ?></h1>
        <p class="text-gray-500 dark:text-gray-400 mt-1"><?= __('Choose an active staff or tenant account to view the app as. Only administrators can use this tool.') ?></p>
    </div>
</div>

<div class="bg-white rounded-lg shadow mb-6 dark:bg-slate-900 overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-200 dark:border-slate-700">
        <h2 class="text-lg font-semibold text-gray-800 dark:text-white"><?= __('Staff') ?></h2>
    </div>
    <?php if (empty($staff)): ?>
        <div class="p-6 text-center text-gray-500 dark:text-gray-400"><?= __('No staff accounts found.') ?></div>
    <?php else: ?>
        <div class="md:hidden divide-y divide-gray-200 dark:divide-slate-700">
            <?php foreach ($staff as $member): ?>
                <div class="p-4 space-y-2">
                    <div class="text-sm font-medium text-gray-800 dark:text-gray-200 break-words"><?= h($member['name']) ?></div>
                    <div class="text-sm text-gray-600 dark:text-gray-400 break-words"><span class="text-gray-500 dark:text-gray-400"><?= __('Email') ?>:</span> <?= h($member['email']) ?></div>
                    <div class="text-sm">
                        <span class="text-gray-500 dark:text-gray-400"><?= __('Role') ?>:</span>
                        <span class="text-xs bg-gray-100 px-2 py-1 rounded dark:bg-slate-800 dark:text-gray-300 ml-1"><?= h(ucwords(str_replace('_', ' ', $member['role']))) ?></span>
                        <?php if (!empty($member['secondary_roles'])): ?>
                            <?php foreach (explode(',', $member['secondary_roles']) as $secondaryRole): ?>
                                <span class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded ml-1"><?= h(ucwords(str_replace('_', ' ', trim($secondaryRole)))) ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="pt-1">
                        <form method="POST" action="/view-as/start/<?= (int) $member['id'] ?>" class="inline">
                            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium" data-tooltip="<?= __('View the app as this account') ?>"><?= __('View As') ?></button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="hidden md:block overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50 dark:bg-slate-800">
                <tr>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Name') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Email') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Role') ?></th>
                    <th class="text-right px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-slate-700">
                <?php foreach ($staff as $member): ?>
                    <tr class="hover:bg-gray-50 dark:hover:bg-slate-800">
                        <td class="px-6 py-4 text-sm font-medium text-gray-800 dark:text-gray-200"><?= h($member['name']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400"><?= h($member['email']) ?></td>
                        <td class="px-6 py-4 text-sm">
                            <span class="text-xs bg-gray-100 px-2 py-1 rounded dark:bg-slate-800 dark:text-gray-300"><?= h(ucwords(str_replace('_', ' ', $member['role']))) ?></span>
                            <?php if (!empty($member['secondary_roles'])): ?>
                                <?php foreach (explode(',', $member['secondary_roles']) as $secondaryRole): ?>
                                    <span class="text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded ml-1"><?= h(ucwords(str_replace('_', ' ', trim($secondaryRole)))) ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <form method="POST" action="/view-as/start/<?= (int) $member['id'] ?>" class="inline">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium" data-tooltip="<?= __('View the app as this account') ?>"><?= __('View As') ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>

<div class="bg-white rounded-lg shadow dark:bg-slate-900 overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-200 dark:border-slate-700">
        <h2 class="text-lg font-semibold text-gray-800 dark:text-white"><?= __('Tenants') ?></h2>
    </div>
    <?php if (empty($tenants)): ?>
        <div class="p-6 text-center text-gray-500 dark:text-gray-400"><?= __('No tenant accounts found.') ?></div>
    <?php else: ?>
        <div class="md:hidden divide-y divide-gray-200 dark:divide-slate-700">
            <?php foreach ($tenants as $tenant): ?>
                <div class="p-4 space-y-2">
                    <div class="text-sm font-medium text-gray-800 dark:text-gray-200 break-words"><?= h($tenant['name']) ?></div>
                    <div class="text-sm text-gray-600 dark:text-gray-400 break-words"><span class="text-gray-500 dark:text-gray-400"><?= __('Email') ?>:</span> <?= h($tenant['email']) ?></div>
                    <div class="text-sm text-gray-600 dark:text-gray-400 break-words"><span class="text-gray-500 dark:text-gray-400"><?= __('Property') ?>:</span> <?= h($tenant['property_name'] ?: __('N/A')) ?></div>
                    <div class="pt-1">
                        <form method="POST" action="/view-as/start/<?= (int) $tenant['id'] ?>" class="inline">
                            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium" data-tooltip="<?= __('View the app as this account') ?>"><?= __('View As') ?></button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="hidden md:block overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50 dark:bg-slate-800">
                <tr>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Name') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Email') ?></th>
                    <th class="text-left px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Property') ?></th>
                    <th class="text-right px-6 py-3 text-xs font-medium text-gray-500 uppercase"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-slate-700">
                <?php foreach ($tenants as $tenant): ?>
                    <tr class="hover:bg-gray-50 dark:hover:bg-slate-800">
                        <td class="px-6 py-4 text-sm font-medium text-gray-800 dark:text-gray-200"><?= h($tenant['name']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400"><?= h($tenant['email']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-400"><?= h($tenant['property_name'] ?: __('N/A')) ?></td>
                        <td class="px-6 py-4 text-right">
                            <form method="POST" action="/view-as/start/<?= (int) $tenant['id'] ?>" class="inline">
                                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium" data-tooltip="<?= __('View the app as this account') ?>"><?= __('View As') ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>
