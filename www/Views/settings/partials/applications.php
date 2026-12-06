<?php
$enabledRow = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'applications_enabled'");
$notesRow = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'applications_notes'");
$dnrMatchRow = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'applications_dnr_match_mode'");
$enabledVal = is_array($enabledRow) ? ($enabledRow['value'] ?? '0') : '0';
$notesVal = is_array($notesRow) ? ($notesRow['value'] ?? '') : '';
$dnrMatchVal = is_array($dnrMatchRow) ? (string)($dnrMatchRow['value'] ?? 'exact_partial') : 'exact_partial';
if (!in_array($dnrMatchVal, ['off', 'exact', 'exact_partial'], true)) {
    $dnrMatchVal = 'exact_partial';
}
?>
<div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-lg font-semibold text-gray-800 mb-4"><?= __('Tenancy Applications') ?></h2>
    <p class="text-sm text-gray-500 mb-6"><?= __('Configure the public tenancy application form. When enabled, a link to apply will appear on the login page.') ?></p>

    <form method="POST" action="/settings/applications">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

        <div class="mb-6">
            <label class="flex items-center p-4 border rounded-lg cursor-pointer hover:bg-gray-50">
                <input type="checkbox" name="applications_enabled" value="1" <?= $enabledVal === '1' ? 'checked' : '' ?> class="h-5 w-5 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                <span class="ml-3">
                    <span class="font-medium text-gray-800"><?= __('Enable Tenancy Applications') ?></span>
                    <span class="block text-sm text-gray-500"><?= __('Allow prospective tenants to submit applications through a public form.') ?></span>
                </span>
            </label>
        </div>

        <div class="mb-6">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Notes to Applicant') ?></label>
            <textarea name="applications_notes" rows="5" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" placeholder="<?= __('Optional: add a note or instructions that will be displayed at the top of the application form.') ?>"><?= h($notesVal) ?></textarea>
            <p class="text-xs text-gray-500 mt-1"><?= __('These notes will be shown at the top of the application form for applicants to read.') ?></p>
        </div>

        <div class="mb-6">
            <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Do Not Rent name matching') ?></label>
            <p class="text-sm text-gray-500 mb-3"><?= __('Show a warning flag on applications when applicant names match names on the Do Not Rent list. Partial matches are conservative to reduce false positives.') ?></p>
            <div class="space-y-2">
                <label class="flex items-start gap-3 p-3 border rounded-lg cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="applications_dnr_match_mode" value="exact_partial" <?= $dnrMatchVal === 'exact_partial' ? 'checked' : '' ?> class="mt-1 h-4 w-4 text-blue-600 border-gray-300 focus:ring-blue-500">
                    <span>
                        <span class="block text-sm font-medium text-gray-800"><?= __('Exact and partial matches (recommended)') ?></span>
                        <span class="block text-xs text-gray-500"><?= __('Show a red flag for exact matches and a yellow flag for possible partial matches.') ?></span>
                    </span>
                </label>
                <label class="flex items-start gap-3 p-3 border rounded-lg cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="applications_dnr_match_mode" value="exact" <?= $dnrMatchVal === 'exact' ? 'checked' : '' ?> class="mt-1 h-4 w-4 text-blue-600 border-gray-300 focus:ring-blue-500">
                    <span>
                        <span class="block text-sm font-medium text-gray-800"><?= __('Exact matches only') ?></span>
                        <span class="block text-xs text-gray-500"><?= __('Show a red flag only when names are an exact match.') ?></span>
                    </span>
                </label>
                <label class="flex items-start gap-3 p-3 border rounded-lg cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="applications_dnr_match_mode" value="off" <?= $dnrMatchVal === 'off' ? 'checked' : '' ?> class="mt-1 h-4 w-4 text-blue-600 border-gray-300 focus:ring-blue-500">
                    <span>
                        <span class="block text-sm font-medium text-gray-800"><?= __('Off') ?></span>
                        <span class="block text-xs text-gray-500"><?= __('Do not show Do Not Rent name match flags on applications.') ?></span>
                    </span>
                </label>
            </div>
        </div>

        <div class="flex space-x-3">
            <button type="submit" class="bg-yellow-800 text-white px-6 py-2 rounded-lg hover:bg-yellow-900 font-medium"><?= __('Save Settings') ?></button>
        </div>
    </form>
</div>
