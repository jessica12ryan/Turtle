<div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-lg font-semibold text-gray-800 mb-1"><?= __('Site Policies') ?></h2>
    <p class="text-sm text-gray-500 mb-6"><?= __('Manage the privacy policy shown on your site. When enabled and configured, a Privacy Policy link appears in the site footer.') ?></p>

    <form method="POST" action="/settings/site-policies" class="space-y-5">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

        <label class="flex items-center gap-3">
            <input type="checkbox" name="privacy_policy_enabled" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                   <?= (($sitePolicies['privacy_policy_enabled'] ?? '0') === '1') ? 'checked' : '' ?>>
            <span class="text-sm font-medium text-gray-700"><?= __('Enable Privacy Policy') ?></span>
        </label>

        <div>
            <label for="privacy_policy_content" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Privacy Policy') ?></label>
            <textarea id="privacy_policy_content" name="privacy_policy_content" rows="16"
                      class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500"
                      placeholder="<?= __('Enter your privacy policy text here...') ?>"><?= h((string) ($sitePolicies['privacy_policy_content'] ?? '')) ?></textarea>
            <p class="mt-1 text-xs text-gray-500"><?= __('Plain text is supported. Line breaks will be preserved on the public page.') ?></p>
        </div>

        <div class="flex items-center gap-3">
            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700"><?= __('Save Site Policies') ?></button>
            <?php if (privacy_policy_enabled()): ?>
                <a href="/privacy-policy" target="_blank" rel="noopener" class="text-sm text-blue-600 hover:underline"><?= __('View Privacy Policy') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>
