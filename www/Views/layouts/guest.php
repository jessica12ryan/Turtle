<!DOCTYPE html>
<html lang="<?= h(current_language()) ?>" data-theme="system">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="/">
    <link rel="icon" type="image/svg+xml" href="/assets/logo-icon.svg">
    <link rel="icon" type="image/x-icon" href="/assets/favicon.ico" sizes="any">
    <script nonce="<?= h(csp_nonce()) ?>">window.baseUrl = '<?= h(base_url()) ?>';</script>
    <link rel="stylesheet" href="/assets/css/turtle.css">
    <title><?= h($title ?? site_name()) ?> - <?= h(site_name()) ?></title>
    <script nonce="<?= h(csp_nonce()) ?>">
        (function() {
            var theme = document.documentElement.getAttribute('data-theme') || 'light';
            function apply() {
                if (theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
            }
            apply();
            if (theme === 'system') {
                window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', apply);
            }
        })();
    </script>
    <script defer src="/assets/vendor/alpine.min.js"></script>
    <script defer src="/assets/js/actions.js"></script>
    <style nonce="<?= h(csp_nonce()) ?>">
        .dark,
        .dark body { background-color: #0f172a; color: #e2e8f0; }

        .dark .bg-white { background-color: #1e293b !important; }
        .dark .bg-gray-50 { background-color: #0f172a !important; }
        .dark .bg-gray-100 { background-color: #0f172a !important; }

        .dark .text-gray-800 { color: #f1f5f9 !important; }
        .dark .text-gray-700 { color: #e2e8f0 !important; }
        .dark .text-gray-600 { color: #cbd5e1 !important; }
        .dark .text-gray-500 { color: #94a3b8 !important; }

        .dark .border-gray-300 { border-color: #475569 !important; }

        .dark .shadow-lg { box-shadow: 0 10px 15px -3px rgba(0,0,0,0.5) !important; }

        .dark .bg-red-100 { background-color: #450a0a !important; border-color: #991b1b !important; color: #fecaca !important; }
        .dark .bg-green-100 { background-color: #052e16 !important; border-color: #15803d !important; color: #bbf7d0 !important; }

        .dark input,
        .dark select,
        .dark textarea { background-color: #0f172a !important; color: #e2e8f0 !important; border-color: #475569 !important; }

        .dark .logo-default { filter: brightness(0) invert(0.85); }

        .dark input[type="checkbox"] { accent-color: #60a5fa; }
        input[type="checkbox"] { accent-color: #2563eb; }
    </style>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center">
    <div class="w-full max-w-md mx-4">
        <header class="text-center mb-8">
            <img src="<?= h(site_logo()) ?>" alt="<?= h(site_name()) ?>" class="h-12 mx-auto<?= site_logo() === '/assets/logo.svg' ? ' logo-default' : '' ?>">
            <p class="text-gray-600 mt-2"><?= __('Tenant Management Portal') ?></p>
        </header>
        <main class="bg-white rounded-xl shadow-lg p-8">
            <?php if ($msg = flash('error')): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?= h($msg) ?></div>
            <?php endif; ?>
            <?php if ($msg = flash('success')): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4"><?= h($msg) ?></div>
            <?php endif; ?>
            <?= $content ?>
        </main>
        <?php
        $footerClass = 'mt-6 text-center text-xs text-gray-600 pb-2';
        $linkClass = 'text-blue-600 hover:underline';
        $sepClass = 'mx-2 text-gray-400';
        require base_path('www/Views/partials/site_footer.php');
        ?>
    </div>
<script nonce="<?= h(csp_nonce()) ?>">
document.addEventListener('input', function(e) {
    if (e.target.tagName === 'INPUT' && e.target.name && e.target.name.indexOf('postal_code') !== -1) {
        var raw = e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
        var parts = raw.match(/^([A-Z])(\d)([A-Z])?(\d)?([A-Z])?(\d)?/);
        if (parts) {
            var formatted = parts[1];
            if (parts[2] !== undefined) formatted += parts[2];
            if (parts[3] !== undefined) formatted += parts[3];
            if (parts[4] !== undefined) formatted += ' ' + parts[4];
            if (parts[5] !== undefined) formatted += parts[5];
            if (parts[6] !== undefined) formatted += parts[6];
            if (formatted !== e.target.value) e.target.value = formatted;
        }
    }
});
</script>

<script>
(function () {
    function digits(value) { return (value || '').replace(/\D+/g, ''); }
    function message() { return <?= json_encode(__('Please enter a valid phone number.')) ?>; }
    function validate(el, force) {
        var d = digits(el.value);
        var required = el.dataset.phoneInput === 'required' || el.hasAttribute('required');
        // Don't block legacy prefilled values until the user edits them.
        if (!force && el.dataset.phoneTouched !== '1' && el.dataset.phonePrefilled === '1') {
            el.setCustomValidity('');
            return;
        }
        if (!d && !required) { el.setCustomValidity(''); return; }
        if (d.length !== 10) { el.setCustomValidity(message()); return; }
        el.setCustomValidity('');
    }
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-phone-input]').forEach(function (el) {
            var d = digits(el.value);
            if (d.length > 0) {
                el.dataset.phonePrefilled = '1';
                if (d.length !== 10) {
                    el.dataset.phoneLegacyInvalid = '1';
                    el.setCustomValidity('');
                    return;
                }
            }
            validate(el, false);
        });
    });
    document.addEventListener('input', function (e) {
        if (e.target && e.target.matches && e.target.matches('[data-phone-input]')) {
            e.target.dataset.phoneTouched = '1';
            validate(e.target, true);
        }
    });
    document.addEventListener('invalid', function (e) {
        if (e.target && e.target.matches && e.target.matches('[data-phone-input]')) {
            e.target.dataset.phoneTouched = '1';
            validate(e.target, true);
        }
    }, true);
    document.addEventListener('change', function (e) {
        if (e.target && e.target.matches && e.target.matches('[data-phone-input]')) {
            e.target.dataset.phoneTouched = '1';
            validate(e.target, true);
        }
    });
})();
</script>
</body>
</html>
