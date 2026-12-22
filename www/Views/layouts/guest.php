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
    <link rel="stylesheet" href="/assets/vendor/flatpickr.min.css">
    <style nonce="<?= h(csp_nonce()) ?>">
      .flatpickr-calendar { background:#f1f5f9; border:1px solid #94a3b8; box-shadow:0 10px 24px rgba(15,23,42,.14); font-size:13px; transform:scale(0.92); transform-origin:top left; }
      .flatpickr-calendar.arrowTop:before, .flatpickr-calendar.arrowTop:after,
      .flatpickr-calendar.arrowBottom:before, .flatpickr-calendar.arrowBottom:after { border-top-color:#94a3b8; border-bottom-color:#94a3b8; }
      .flatpickr-calendar.arrowTop:after { border-bottom-color:#f1f5f9; }
      .flatpickr-calendar.arrowBottom:after { border-top-color:#f1f5f9; }
      .flatpickr-months .flatpickr-month, .flatpickr-current-month .flatpickr-monthDropdown-months, .flatpickr-current-month input.cur-year,
      .flatpickr-weekday, span.flatpickr-day { color:#334155; }
      .flatpickr-current-month .flatpickr-monthDropdown-months { margin-right: 10px; }
      .flatpickr-current-month input.cur-year { padding-left: 4px; }
      span.flatpickr-day:hover, span.flatpickr-day:focus { background:#e2e8f0; border-color:#e2e8f0; }
      .flatpickr-day.selected, .flatpickr-day.selected:hover { background:#2563eb; border-color:#2563eb; color:#fff; }
      .flatpickr-day.today { border-color:#64748b; }
      .flatpickr-day.today:not(.selected):hover { background:#e2e8f0; color:#334155; }
      .flatpickr-day.flatpickr-disabled, .flatpickr-day.flatpickr-disabled:hover,
      .flatpickr-day.prevMonthDay.flatpickr-disabled, .flatpickr-day.nextMonthDay.flatpickr-disabled { color:#b6c2d1 !important; background:transparent !important; border-color:transparent !important; cursor:not-allowed; }
      .dark .flatpickr-calendar { background:#243244; border:1px solid #64748b; box-shadow:0 10px 24px rgba(0,0,0,.35); }
      .dark .flatpickr-calendar.arrowTop:after { border-bottom-color:#243244; }
      .dark .flatpickr-calendar.arrowBottom:after { border-top-color:#243244; }
      .dark .flatpickr-months .flatpickr-month, .dark .flatpickr-current-month .flatpickr-monthDropdown-months, .dark .flatpickr-current-month input.cur-year,
      .dark .flatpickr-weekday, .dark span.flatpickr-day, .dark .flatpickr-time input, .dark .flatpickr-time .flatpickr-am-pm { color:#e2e8f0; }
      .dark span.flatpickr-day.prevMonthDay, .dark span.flatpickr-day.nextMonthDay { color:#64748b; }
      .dark span.flatpickr-day:hover, .dark .flatpickr-day.selected:hover, .dark .flatpickr-day:focus { background:#334155; border-color:#334155; }
      .dark .flatpickr-day.selected, .dark .flatpickr-day.selected:hover { background:#2563eb; border-color:#2563eb; color:#fff; }
      .dark .flatpickr-day.today { border-color:#94a3b8; }
      .dark .flatpickr-day.today:not(.selected):hover, .dark .flatpickr-day.today:not(.selected):focus { background:#334155; border-color:#94a3b8; color:#e2e8f0; }
      .dark .flatpickr-day.flatpickr-disabled, .dark .flatpickr-day.flatpickr-disabled:hover,
      .dark .flatpickr-day.prevMonthDay.flatpickr-disabled, .dark .flatpickr-day.nextMonthDay.flatpickr-disabled { color:#475569 !important; background:transparent !important; border-color:transparent !important; cursor:not-allowed; }
      .dark .flatpickr-months .flatpickr-prev-month, .dark .flatpickr-months .flatpickr-next-month { fill:#e2e8f0; color:#e2e8f0; }
      .dark .flatpickr-current-month .flatpickr-monthDropdown-months { background:#243244; }
      .dark .numInputWrapper span { border-color:#64748b; }
      .dark .numInputWrapper span:hover { background:#334155; }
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

<script nonce="<?= h(csp_nonce()) ?>">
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
<script src="/assets/vendor/flatpickr.min.js" nonce="<?= h(csp_nonce()) ?>"></script>
<script nonce="<?= h(csp_nonce()) ?>">
(function () {
    function pad(n){ return String(n).padStart(2,'0'); }
    function ymd(d){ return d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate()); }
    function initDatepickers(root) {
        (root || document).querySelectorAll('input[type="date"]:not([data-fp-init])').forEach(function (el) {
            if (el.disabled || el.readOnly) return;
            el.setAttribute('data-fp-init', '1');
            // Prevent native picker from competing on mobile/desktop.
            el.setAttribute('type', 'text');
            el.setAttribute('inputmode', 'numeric');
            if (!el.placeholder) el.placeholder = 'YYYY-MM-DD';
            var opts = {
                dateFormat: 'Y-m-d',
                allowInput: true,
                disableMobile: true,
                monthSelectorType: 'dropdown',
                onChange: function(_, __, fp) {
                    el.value = fp.input.value;
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                }
            };
            if (el.min) opts.minDate = el.min;
            if (el.max) opts.maxDate = el.max;
            // For birth-date style fields (max is <= today-18y) open at max when empty.
            var max = el.max || '';
            var today = ymd(new Date());
            if (!el.value && max && max < today) {
                opts.onOpen = [function(_, __, fp) {
                    if (!fp.input.value && fp.config.maxDate) {
                        fp.jumpToDate(fp.config.maxDate);
                    }
                }];
            }
            var fp = flatpickr(el, opts);
            // Keep min/max/value in sync when attributes or frameworks change them.
            var obs = new MutationObserver(function () {
                if (el.min) fp.set('minDate', el.min); else fp.set('minDate', null);
                if (el.max) fp.set('maxDate', el.max); else fp.set('maxDate', null);
            });
            obs.observe(el, { attributes: true, attributeFilter: ['min', 'max'] });
            el.addEventListener('change', function () {
                if (el.value !== fp.input.value) fp.setDate(el.value, false);
            });
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initDatepickers(document); });
    } else {
        initDatepickers(document);
    }
    new MutationObserver(function (mutations) {
        mutations.forEach(function (m) {
            m.addedNodes.forEach(function (node) {
                if (node.nodeType !== 1) return;
                if (node.matches && node.matches('input[type="date"]')) initDatepickers(node.parentNode || document);
                else if (node.querySelectorAll) initDatepickers(node);
            });
        });
    }).observe(document.body, { childList: true, subtree: true });
})();
</script>
</body>
</html>
