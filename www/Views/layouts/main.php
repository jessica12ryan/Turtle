<!DOCTYPE html>
<?php
$themeUser = \App\Core\Auth::instance()->user();
$themePref = $themeUser['theme'] ?? 'system';
?>
<html lang="<?= h(current_language()) ?>" data-theme="<?= h($themePref) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="/">
    <link rel="icon" type="image/svg+xml" href="/assets/logo-icon.svg">
    <link rel="icon" type="image/x-icon" href="/assets/favicon.ico" sizes="any">
    <script nonce="<?= h(csp_nonce()) ?>">window.baseUrl = '<?= h(base_url()) ?>';</script>
    <link rel="stylesheet" href="/assets/css/turtle.css?v=<?= h((string) @filemtime(base_path('www/assets/css/turtle.css'))) ?>">
    <title><?= h($title ?? 'Home') ?> - <?= h(site_name()) ?></title>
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
    <script nonce="<?= h(csp_nonce()) ?>">
        // Restore the sidebar state before first paint so it doesn't flash open.
        (function() {
            try {
                if (localStorage.getItem('turtle.sidebarCollapsed') === '1') {
                    document.documentElement.classList.add('sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>
    <script defer src="/assets/vendor/alpine.min.js"></script>
    <script defer src="/assets/js/actions.js"></script>
    <script defer src="/assets/js/auto-grow.js" nonce="<?= h(csp_nonce()) ?>"></script>
    <script src="/assets/vendor/marked.min.js"></script>
    <script src="/assets/vendor/purify.min.js"></script>
    <style nonce="<?= h(csp_nonce()) ?>">
        :root { color-scheme: light; }
        html[data-theme="dark"] { color-scheme: dark; }
        html[data-theme="light"] { color-scheme: light; }
        html:not(.dark) body { background-color: #f9fafb; color: #1f2937; }
        html:not(.dark) h1, html:not(.dark) h2, html:not(.dark) h3 { color: #111827; }
        html[data-theme="light"] .bg-white { background-color: #ffffff !important; }

        .dark,
        .dark body { background-color: #0f172a; color: #e2e8f0; }

        .dark .bg-white { background-color: #1e293b !important; }
        .dark .bg-gray-50 { background-color: #0f172a !important; }
        .dark .bg-gray-100 { background-color: #1e293b !important; }
        .dark .bg-gray-200 { background-color: #334155 !important; }

        .dark .text-gray-800 { color: #f1f5f9 !important; }
        .dark .text-gray-700 { color: #e2e8f0 !important; }
        .dark .text-gray-600 { color: #cbd5e1 !important; }
        .dark .text-gray-500 { color: #94a3b8 !important; }

        .dark .border-gray-300 { border-color: #475569 !important; }
        .dark .border-gray-200 { border-color: #334155 !important; }

        .dark .divide-gray-200 > * { border-color: #334155 !important; }
        .dark .border-t-2 { border-color: #334155 !important; }

        .dark .shadow { box-shadow: 0 1px 3px 0 rgba(0,0,0,0.5) !important; }
        .dark .shadow-md { box-shadow: 0 4px 6px -1px rgba(0,0,0,0.5) !important; }
        .dark .shadow-lg { box-shadow: 0 10px 15px -3px rgba(0,0,0,0.5) !important; }
        .dark .shadow-sm { box-shadow: 0 1px 2px 0 rgba(0,0,0,0.4) !important; }

        .dark .bg-red-100 { background-color: #450a0a !important; border-color: #991b1b !important; color: #fecaca !important; }
        .dark .bg-green-100 { background-color: #052e16 !important; border-color: #15803d !important; color: #bbf7d0 !important; }

        .dark a.text-blue-600,
        .dark .text-blue-600 { color: #60a5fa !important; }
        .dark a.text-blue-600:hover { color: #93c5fd !important; }

        .dark .hover\:bg-gray-50:hover { background-color: #334155 !important; }
        .dark .hover\:bg-gray-100:hover { background-color: #334155 !important; }

        .dark .bg-blue-600 { background-color: #2563eb !important; }
        .dark .bg-blue-600:hover { background-color: #1d4ed8 !important; }
        .dark .bg-blue-100 { background-color: #1e3a5f !important; color: #93c5fd !important; }
        .dark .text-blue-700 { color: #93c5fd !important; }

        .dark input,
        .dark select,
        .dark textarea { background-color: #0f172a !important; color: #e2e8f0 !important; border-color: #475569 !important; }
        .dark input:disabled,
        .dark select:disabled,
        .dark textarea:disabled,
        .dark input.bg-gray-100 { background-color: #1e293b !important; color: #64748b !important; }

        .dark hr { border-color: #334155 !important; }

        .dark .bg-orange-600 { background-color: #ea580c !important; }
        .dark .bg-red-600 { background-color: #dc2626 !important; }
        .dark .bg-green-600 { background-color: #16a34a !important; }

        .dark nav.bg-white { background-color: #1e293b !important; }
        .dark nav .text-gray-600 { color: #cbd5e1 !important; }
        .dark nav .hover\:text-gray-900:hover { color: #f1f5f9 !important; }
        .dark nav a.text-gray-600 { color: #cbd5e1 !important; }
        .dark nav a:hover.text-gray-900 { color: #f1f5f9 !important; }

        .dark .bg-white.rounded-lg.shadow { background-color: #1e293b !important; }

        .dark table.bg-white { background-color: #1e293b !important; }

        .dark th.bg-gray-50 { background-color: #1e293b !important; }

        .dark .logo-default { filter: brightness(0) invert(0.85); }

        [x-cloak] { display: none !important; }
        .dark input[type="checkbox"] { accent-color: #60a5fa; }
        input[type="checkbox"] { accent-color: #2563eb; }

        /* Sidebar layout. The collapsed class is applied before first paint so the
           sidebar renders at its persisted width instead of flashing open. */
        @media (min-width: 768px) {
            #sidebar { width: 14rem; }
            html.sidebar-collapsed #sidebar { width: 4rem; }
            #page-content { padding-left: 14rem; }
            html.sidebar-collapsed #page-content { padding-left: 4rem; }
            html.sidebar-collapsed .nav-label { display: none; }
            html.sidebar-collapsed #sidebar .sidebar-logo { display: none; }
            html.sidebar-collapsed #sidebar .sidebar-header { justify-content: center; }
            #sidebar .collapse-icon { transition: transform 0.2s; }
            html.sidebar-collapsed #sidebar .collapse-icon { transform: rotate(180deg); }
        }

        /* Tooltip system */
        [data-tooltip] { position: relative; }
        #tooltip-el {
            position: fixed; z-index: 9999; pointer-events: none;
            background: #1f2937; color: #fff;
            padding: 4px 10px; border-radius: 6px;
            font-size: 12px; line-height: 1.4;
            opacity: 0; transition: opacity 0.12s ease;
            max-width: 300px; white-space: pre-line;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.3);
        }
        #tooltip-el.show { opacity: 1; }
        #tooltip-el.hiding { opacity: 0; }
        #tooltip-el .tooltip-arrow {
            position: absolute; width: 0; height: 0;
            border: 5px solid transparent;
        }
        #tooltip-el.tooltip-top .tooltip-arrow {
            top: 100%; left: 50%; margin-left: -5px;
            border-top-color: #1f2937;
        }
        #tooltip-el.tooltip-bottom .tooltip-arrow {
            bottom: 100%; left: 50%; margin-left: -5px;
            border-bottom-color: #1f2937;
        }
        .dark #tooltip-el { background: #e2e8f0; color: #0f172a; }
        .dark #tooltip-el.tooltip-top .tooltip-arrow { border-top-color: #e2e8f0; }
        .dark #tooltip-el.tooltip-bottom .tooltip-arrow { border-bottom-color: #e2e8f0; }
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
<body class="bg-gray-50 min-h-screen"
      x-data="{
          sidebarOpen: false,
          sidebarCollapsed: document.documentElement.classList.contains('sidebar-collapsed'),
          onPageClick(event) {
              const target = event.target instanceof Element ? event.target : null;
              if (!window.matchMedia('(min-width: 768px)').matches) return;

              if (!(target && target.closest('.sidebar-toggle'))) this.sidebarCollapsed = true;
              // Toggle buttons open the panels via their own event handlers.
              if (target && target.closest('.panel-toggle')) return;

              ['messenger-panel', 'notifications-panel'].forEach(id => {
                  const panel = document.getElementById(id);
                  if (!panel || (target && panel.contains(target))) return;
                  const data = Alpine.$data(panel);
                  if (data) data.open = false;
              });
          }
      }"
      @click="onPageClick($event)"
      x-init="$watch('sidebarCollapsed', value => { document.documentElement.classList.toggle('sidebar-collapsed', value); try { localStorage.setItem('turtle.sidebarCollapsed', value ? '1' : '0'); } catch (e) {} })">
    <?php require base_path('www/Views/partials/sidebar.php'); ?>
    <div id="page-content" class="min-h-screen transition-all duration-200 overflow-x-clip">
    <?php require base_path('www/Views/partials/nav.php'); ?>
    <main class="max-w-7xl mx-auto px-4 py-8 overflow-x-hidden">
        <?php
        $impersonationAuth = \App\Core\Auth::instance();
        if ($impersonationAuth->isImpersonating()):
            $viewingUser = $impersonationAuth->user();
        ?>
            <div class="bg-yellow-100 border border-yellow-300 text-yellow-800 px-4 py-3 rounded mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 dark:bg-yellow-900/30 dark:border-yellow-800 dark:text-yellow-200">
                <div>
                    <strong><?= __('Viewing as') ?></strong>
                    <?= h($viewingUser['name'] ?? __('Unknown user')) ?>
                    <?php if (!empty($viewingUser['role'])): ?>
                        (<?= h(ucwords(str_replace('_', ' ', $viewingUser['role']))) ?>)
                    <?php endif; ?>
                </div>
                <form method="POST" action="/view-as/stop">
                    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                    <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium" data-tooltip="<?= __('Return to your admin account') ?>"><?= __('Return to Admin') ?></button>
                </form>
            </div>
        <?php endif; ?>
        <?php if ($msg = flash('error')): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6"><?= h($msg) ?></div>
        <?php endif; ?>
        <?php if ($msg = flash('success')): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6"><?= h($msg) ?></div>
        <?php endif; ?>
        <?php if (!empty($_SESSION['_errors'])): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6">
                <ul class="list-disc list-inside">
                    <?php foreach ($_SESSION['_errors'] as $field => $errors): ?>
                        <?php foreach ((array)$errors as $error): ?>
                            <li><?= h($error) ?></li>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php unset($_SESSION['_errors']); ?>
        <?php endif; ?>
        <?= $content ?>
        <?php
        $footerClass = 'mt-16 pt-6 pb-4 text-center text-xs text-gray-500 dark:text-slate-400';
        $linkClass = 'text-blue-600 hover:underline dark:text-blue-400';
        $sepClass = 'mx-2 text-gray-400 dark:text-slate-500';
        require base_path('www/Views/partials/site_footer.php');
        ?>
    </main>
    </div>
<div id="tooltip-el" role="tooltip" aria-hidden="true"><span class="tooltip-arrow"></span><span id="tooltip-text"></span></div>
<?php if (messaging_enabled()): ?>
<?php require base_path('www/Views/partials/messenger.php'); ?>
<?php endif; ?>
<?php require base_path('www/Views/partials/notifications_panel.php'); ?>
<script nonce="<?= h(csp_nonce()) ?>">
(function(){
    var ttp = document.getElementById('tooltip-el');
    var ttpText = document.getElementById('tooltip-text');
    var activeEl = null;
    var showTimer = null;
    var hideTimer = null;

    function scheduleShow(el) {
        if (showTimer) clearTimeout(showTimer);
        if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
        if (activeEl === el && ttp.classList.contains('show')) return;
        activeEl = el;
        ttpText.textContent = el.getAttribute('data-tooltip');
        position(el);
        showTimer = setTimeout(function() {
            ttp.classList.remove('hiding');
            ttp.classList.add('show');
            ttp.setAttribute('aria-hidden', 'false');
            showTimer = null;
        }, 1500);
    }

    function scheduleHide() {
        if (showTimer) { clearTimeout(showTimer); showTimer = null; }
        if (!ttp.classList.contains('show')) { activeEl = null; return; }
        ttp.classList.add('hiding');
        hideTimer = setTimeout(function() {
            ttp.classList.remove('show', 'hiding');
            ttp.setAttribute('aria-hidden', 'true');
            activeEl = null;
            hideTimer = null;
        }, 120);
    }

    function show(e) {
        var el = e.target.closest('[data-tooltip]');
        if (!el) { scheduleHide(); return; }
        var text = el.getAttribute('data-tooltip');
        if (!text) { scheduleHide(); return; }
        scheduleShow(el);
    }

    function hide() {
        scheduleHide();
    }

    function position(el) {
        var rect = el.getBoundingClientRect();
        var tipRect = ttp.getBoundingClientRect();
        var spaceAbove = rect.top;
        var spaceBelow = window.innerHeight - rect.bottom;
        var tipW = tipRect.width || 200;
        var tipH = tipRect.height || 30;
        var inSidebar = !!el.closest('#sidebar');
        var placeAbove = inSidebar ? (spaceAbove >= tipH + 8 || spaceAbove > spaceBelow) : (spaceAbove > spaceBelow);

        var top, left;
        if (placeAbove) {
            top = rect.top - 6 - tipH;
            ttp.className = 'tooltip-top';
        } else {
            top = rect.bottom + 6;
            ttp.className = 'tooltip-bottom';
        }

        left = rect.left + rect.width / 2 - tipW / 2;
        if (left < 4) left = 4;
        if (left + tipW > window.innerWidth - 4) left = window.innerWidth - 4 - tipW;

        ttp.style.top = top + 'px';
        ttp.style.left = left + 'px';
    }

    document.addEventListener('mouseover', show);
    document.addEventListener('mouseout', function(e) {
        var el = e.target.closest('[data-tooltip]');
        if (!el) scheduleHide();
    });
    document.addEventListener('focusin', function(e) {
        var el = e.target.closest('[data-tooltip]');
        if (el) show({ target: el });
    });
    document.addEventListener('focusout', function() { hide(); });

    var ro = new ResizeObserver(function() { if (activeEl) position(activeEl); });
    ro.observe(document.body);
})();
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
