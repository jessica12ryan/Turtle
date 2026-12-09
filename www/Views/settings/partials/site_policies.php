<?php
$quillCss = '/assets/vendor/quill/quill.snow.css?v=' . (string) @filemtime(base_path('www/assets/vendor/quill/quill.snow.css'));
$quillJs = '/assets/vendor/quill/quill.js?v=' . (string) @filemtime(base_path('www/assets/vendor/quill/quill.js'));
$policyContent = (string) ($sitePolicies['privacy_policy_content'] ?? '');
?>
<link rel="stylesheet" href="<?= h($quillCss) ?>">
<div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-lg font-semibold text-gray-800 mb-1"><?= __('Site Policies') ?></h2>
    <p class="text-sm text-gray-500 mb-6"><?= __('Manage the privacy policy shown on your site. When enabled and configured, a Privacy Policy link appears in the site footer.') ?></p>

    <form method="POST" action="/settings/site-policies" id="site-policies-form" class="space-y-6">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

        <label class="flex items-center gap-3">
            <input type="checkbox" name="privacy_policy_enabled" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                   <?= (($sitePolicies['privacy_policy_enabled'] ?? '0') === '1') ? 'checked' : '' ?>>
            <span class="text-sm font-medium text-gray-700"><?= __('Enable Privacy Policy') ?></span>
        </label>

        <div class="pt-2">
            <label for="privacy_policy_content" class="block text-sm font-medium text-gray-700 mb-2"><?= __('Privacy Policy') ?></label>
            <div class="border border-gray-300 rounded-lg overflow-hidden bg-white dark:bg-slate-900 dark:border-slate-600">
                <div id="privacy_policy_toolbar">
                    <span class="ql-formats">
                        <button type="button" class="ql-header" value="2" title="<?= __('Heading') ?> 2" aria-label="<?= __('Heading') ?> 2"></button>
                        <button type="button" class="ql-header" value="3" title="<?= __('Subheading') ?>" aria-label="<?= __('Subheading') ?>"></button>
                        <button type="button" class="ql-header" value="" title="<?= __('Paragraph') ?>" aria-label="<?= __('Paragraph') ?>">P</button>
                    </span>
                    <span class="ql-formats">
                        <button type="button" class="ql-bold" title="<?= __('Bold') ?>" aria-label="<?= __('Bold') ?>"></button>
                        <button type="button" class="ql-italic" title="<?= __('Italic') ?>" aria-label="<?= __('Italic') ?>"></button>
                        <button type="button" class="ql-underline" title="<?= __('Underline') ?>" aria-label="<?= __('Underline') ?>"></button>
                        <button type="button" class="ql-strike" title="<?= __('Strikethrough') ?>" aria-label="<?= __('Strikethrough') ?>"></button>
                    </span>
                    <span class="ql-formats">
                        <button type="button" class="ql-list" value="ordered" title="<?= __('Numbered list') ?>" aria-label="<?= __('Numbered list') ?>"></button>
                        <button type="button" class="ql-list" value="bullet" title="<?= __('Bullet list') ?>" aria-label="<?= __('Bullet list') ?>"></button>
                    </span>
                    <span class="ql-formats">
                        <button type="button" class="ql-blockquote" title="<?= __('Quote') ?>" aria-label="<?= __('Quote') ?>"></button>
                        <button type="button" class="ql-link" title="<?= __('Link') ?>" aria-label="<?= __('Link') ?>"></button>
                        <button type="button" class="ql-clean" title="<?= __('Clear formatting') ?>" aria-label="<?= __('Clear formatting') ?>"></button>
                    </span>
                </div>
                <div id="privacy_policy_editor"><?= render_privacy_policy_html($policyContent) ?></div>
            </div>
            <textarea id="privacy_policy_content" name="privacy_policy_content" class="hidden"><?= h($policyContent) ?></textarea>
            <p class="mt-1 text-xs text-gray-500"><?= __('Use the toolbar to format text. Pasting from Word or web pages keeps basic formatting.') ?></p>
        </div>

        <div class="flex items-center gap-3">
            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700"><?= __('Save Site Policies') ?></button>
            <?php if (privacy_policy_enabled()): ?>
                <a href="/privacy-policy" target="_blank" rel="noopener" class="text-sm text-blue-600 hover:underline"><?= __('View Privacy Policy') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>
<style nonce="<?= h(csp_nonce()) ?>">
    #privacy_policy_toolbar.ql-toolbar.ql-snow{border:0;border-bottom:1px solid #e5e7eb;background:#f9fafb;}
    #privacy_policy_editor.ql-container.ql-snow{border:0;font-family:inherit;font-size:0.875rem;}
    #privacy_policy_editor .ql-editor{min-height:320px;max-height:60vh;overflow-y:auto;line-height:1.6;padding:0.75rem;}
    #privacy_policy_editor .ql-editor h1{font-size:1.5rem;font-weight:700;margin:0.75rem 0;}
    #privacy_policy_editor .ql-editor h2{font-size:1.25rem;font-weight:700;margin:0.75rem 0;}
    #privacy_policy_editor .ql-editor h3{font-size:1.1rem;font-weight:600;margin:0.75rem 0;}
    #privacy_policy_editor .ql-editor p{margin:0.5rem 0;}
    #privacy_policy_editor .ql-editor blockquote{border-left:3px solid #d1d5db;padding-left:0.75rem;margin:0.5rem 0;color:#4b5563;}
    #privacy_policy_editor .ql-editor a{color:#2563eb;text-decoration:underline;}
    .dark #privacy_policy_toolbar.ql-toolbar.ql-snow{background:#1e293b;border-bottom-color:#475569;}
    .dark #privacy_policy_editor.ql-container.ql-snow{background:#0f172a;color:#e2e8f0;}
    .dark #privacy_policy_editor .ql-editor{color:#e2e8f0;}
    .dark #privacy_policy_editor .ql-editor.ql-blank::before{color:#94a3b8;}
    .dark #privacy_policy_toolbar .ql-stroke{stroke:#cbd5e1;}
    .dark #privacy_policy_toolbar .ql-fill{fill:#cbd5e1;}
    .dark #privacy_policy_toolbar .ql-picker{color:#cbd5e1;}
    .dark #privacy_policy_toolbar .ql-picker-options{background:#1e293b;border-color:#475569;}
</style>
<script src="<?= h($quillJs) ?>"></script>
<script nonce="<?= h(csp_nonce()) ?>">
(function () {
    var form = document.getElementById('site-policies-form');
    var editorEl = document.getElementById('privacy_policy_editor');
    var input = document.getElementById('privacy_policy_content');
    if (!form || !editorEl || !input || typeof window.Quill !== 'function') {
        return;
    }

    var quill = new window.Quill(editorEl, {
        theme: 'snow',
        placeholder: <?= json_encode(__('Enter your privacy policy text here...'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        modules: {
            toolbar: '#privacy_policy_toolbar'
        },
        formats: ['bold', 'italic', 'underline', 'strike', 'header', 'list', 'blockquote', 'link']
    });

    var dirty = false;
    quill.on('text-change', function (delta, oldDelta, source) {
        if (source === 'user') {
            dirty = true;
        }
    });

    form.addEventListener('submit', function () {
        if (!dirty) {
            return;
        }
        // Quill 2.0.3 emits non-breaking spaces from getSemanticHTML(); use
        // regular spaces so long policy paragraphs still word-wrap.
        input.value = quill.getSemanticHTML().replace(/&nbsp;/g, ' ');
    });
})();
</script>
