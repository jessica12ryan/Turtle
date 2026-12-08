<div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-lg font-semibold text-gray-800 mb-1"><?= __('Site Policies') ?></h2>
    <p class="text-sm text-gray-500 mb-6"><?= __('Manage the privacy policy shown on your site. When enabled and configured, a Privacy Policy link appears in the site footer.') ?></p>

    <form method="POST" action="/settings/site-policies" class="space-y-6">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

        <label class="flex items-center gap-3">
            <input type="checkbox" name="privacy_policy_enabled" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                   <?= (($sitePolicies['privacy_policy_enabled'] ?? '0') === '1') ? 'checked' : '' ?>>
            <span class="text-sm font-medium text-gray-700"><?= __('Enable Privacy Policy') ?></span>
        </label>

        <div class="pt-2" data-rich-text-wrap>
            <label for="privacy_policy_content" class="block text-sm font-medium text-gray-700 mb-2"><?= __('Privacy Policy') ?></label>
            <div class="border border-gray-300 rounded-lg overflow-hidden bg-white dark:bg-slate-900 dark:border-slate-600">
                <div class="flex flex-wrap gap-1 p-2 border-b border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-800">
                    <button type="button" class="px-2 py-1 text-xs font-semibold border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="bold" title="<?= __('Bold') ?>">B</button>
                    <button type="button" class="px-2 py-1 text-xs italic border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="italic" title="<?= __('Italic') ?>">I</button>
                    <button type="button" class="px-2 py-1 text-xs underline border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="underline" title="<?= __('Underline') ?>">U</button>
                    <span class="mx-1 self-stretch border-l border-gray-300 dark:border-slate-600"></span>
                    <button type="button" class="px-2 py-1 text-xs border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="formatBlock" data-rich-value="H2" title="<?= __('Heading') ?>">H2</button>
                    <button type="button" class="px-2 py-1 text-xs border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="formatBlock" data-rich-value="H3" title="<?= __('Subheading') ?>">H3</button>
                    <button type="button" class="px-2 py-1 text-xs border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="formatBlock" data-rich-value="P" title="<?= __('Paragraph') ?>">P</button>
                    <span class="mx-1 self-stretch border-l border-gray-300 dark:border-slate-600"></span>
                    <button type="button" class="px-2 py-1 text-xs border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="insertUnorderedList" title="<?= __('Bullet list') ?>">• List</button>
                    <button type="button" class="px-2 py-1 text-xs border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="insertOrderedList" title="<?= __('Numbered list') ?>">1. List</button>
                    <button type="button" class="px-2 py-1 text-xs border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="createLink" title="<?= __('Link') ?>"><?= __('Link') ?></button>
                    <button type="button" class="px-2 py-1 text-xs border rounded bg-white hover:bg-gray-100 dark:bg-slate-900 dark:border-slate-600 dark:text-gray-200" data-rich-cmd="removeFormat" title="<?= __('Clear formatting') ?>"><?= __('Clear') ?></button>
                </div>
                <style nonce="<?= h(csp_nonce()) ?>">
                    #privacy_policy_editor{line-height:1.6;}
                    #privacy_policy_editor h1{font-size:1.5rem;font-weight:700;margin:0.75rem 0;}
                    #privacy_policy_editor h2{font-size:1.25rem;font-weight:700;margin:0.75rem 0;}
                    #privacy_policy_editor h3{font-size:1.1rem;font-weight:600;margin:0.75rem 0;}
                    #privacy_policy_editor p{margin:0.5rem 0;}
                    #privacy_policy_editor ul{list-style:disc;margin:0.5rem 0 0.5rem 1.25rem;}
                    #privacy_policy_editor ol{list-style:decimal;margin:0.5rem 0 0.5rem 1.25rem;}
                    #privacy_policy_editor blockquote{border-left:3px solid #d1d5db;padding-left:0.75rem;margin:0.5rem 0;color:#4b5563;}
                    #privacy_policy_editor a{color:#2563eb;text-decoration:underline;}
                </style>
                <div id="privacy_policy_editor" data-rich-editor contenteditable="true"
                     class="min-h-[320px] max-h-[60vh] overflow-y-auto px-3 py-3 text-sm text-gray-800 dark:text-gray-100 focus:outline-none"><?php
                    $policyContent = (string) ($sitePolicies['privacy_policy_content'] ?? '');
                    if ($policyContent !== '' && !privacy_policy_looks_like_html($policyContent)) {
                        echo nl2br(h($policyContent));
                    } else {
                        echo sanitize_privacy_policy_html($policyContent);
                    }
                ?></div>
            </div>
            <textarea id="privacy_policy_content" name="privacy_policy_content" data-rich-input class="hidden"><?= h((string) ($sitePolicies['privacy_policy_content'] ?? '')) ?></textarea>
            <p class="mt-1 text-xs text-gray-500"><?= __('Use the toolbar to format text. Pasting from Word or web pages keeps basic formatting.') ?></p>
        </div>
        <script src="/assets/js/rich-text.js?v=<?= h((string) @filemtime(base_path('www/assets/js/rich-text.js'))) ?>" nonce="<?= h(csp_nonce()) ?>"></script>

        <div class="flex items-center gap-3">
            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700"><?= __('Save Site Policies') ?></button>
            <?php if (privacy_policy_enabled()): ?>
                <a href="/privacy-policy" target="_blank" rel="noopener" class="text-sm text-blue-600 hover:underline"><?= __('View Privacy Policy') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>
