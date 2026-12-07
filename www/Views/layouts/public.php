<?php $publicUser = \App\Core\Auth::instance()->user(); ?>
<!DOCTYPE html>
<html lang="<?= h(current_language()) ?>" data-theme="system">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Visitor chat URLs carry a bearer token: never leak them via Referer. -->
    <meta name="referrer" content="no-referrer">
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
    <script defer src="/assets/js/auto-grow.js" nonce="<?= h(csp_nonce()) ?>"></script>
    <style nonce="<?= h(csp_nonce()) ?>">
        [x-cloak] { display: none !important; }
        .dark,
        .dark body { background-color: #0f172a; color: #e2e8f0; }
        .dark input,
        .dark textarea { background-color: #0f172a !important; color: #e2e8f0 !important; border-color: #475569 !important; }
        .dark .logo-default { filter: brightness(0) invert(0.85); }
        .listing-clamp { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
        .listing-clamp-expanded { display: block; overflow: visible; }
        .listing-photo { -webkit-user-drag: none; user-select: none; -webkit-touch-callout: none; }
    </style>
</head>
<body class="bg-gray-100 min-h-screen flex flex-col">
    <header class="bg-white shadow-sm dark:bg-slate-900 dark:border-b dark:border-slate-700">
        <div class="max-w-6xl mx-auto px-4 py-4 flex items-center justify-between gap-4">
            <a href="/listings" class="flex items-center space-x-3 min-w-0">
                <img src="<?= h(site_logo()) ?>" alt="<?= h(site_name()) ?>" class="h-10 flex-shrink-0<?= site_logo() === '/assets/logo.svg' ? ' logo-default' : '' ?>">
            </a>
            <nav class="flex items-center gap-3 sm:gap-5 text-sm">
                <?php if ($publicUser): ?>
                    <a href="/home" data-testid="dashboard-link" class="bg-blue-600 text-white px-4 py-2 rounded-lg font-medium hover:bg-blue-700"><?= __('Dashboard') ?></a>
                    <form method="POST" action="/logout" class="inline">
                        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                        <button type="submit" data-testid="logout-button"
                                aria-label="<?= __('Logout') ?>: <?= h($publicUser['name']) ?>"
                                title="<?= __('Logout') ?>: <?= h($publicUser['name']) ?>"
                                class="flex items-center gap-1.5 max-w-[11rem] border border-gray-300 text-gray-700 px-3 py-2 rounded-lg font-medium hover:bg-gray-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            <span class="truncate"><?= h($publicUser['name']) ?></span>
                        </button>
                    </form>
                <?php else: ?>
                    <?php if (($hasListedProperties ?? false) && ($applicationsEnabled ?? false)): ?>
                        <a href="/applications/create" class="text-gray-600 hover:text-gray-900 dark:text-slate-300 dark:hover:text-white"><?= __('Application for Tenancy') ?></a>
                    <?php endif; ?>
                    <a href="/login" data-testid="login-link" class="bg-blue-600 text-white px-4 py-2 rounded-lg font-medium hover:bg-blue-700"><?= __('Sign In') ?></a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="flex-1 w-full max-w-6xl mx-auto px-4 py-10">
        <?php if ($msg = flash('error')): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6"><?= h($msg) ?></div>
        <?php endif; ?>
        <?php if ($msg = flash('success')): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6"><?= h($msg) ?></div>
        <?php endif; ?>
        <?= $content ?>
    </main>

    <?php
    $footerClass = 'text-center text-xs text-gray-600 py-6';
    $linkClass = 'text-blue-600 hover:underline';
    $sepClass = 'mx-2 text-gray-400';
    require base_path('www/Views/partials/site_footer.php');
    ?>
</body>
</html>
