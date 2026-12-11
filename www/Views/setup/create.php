<style nonce="<?= h(csp_nonce()) ?>">
.setup-wide { max-width: 48rem !important; }
.step-indicator { display: flex; align-items: center; justify-content: center; margin-bottom: 2rem; gap: 0; flex-wrap: nowrap; overflow-x: auto; padding: 0 0.5rem; }
.step-dot { display: flex; align-items: center; justify-content: center; min-width: 2rem; width: 2rem; height: 2rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; flex-shrink: 0; transition: all 0.2s; }
.step-dot.active { background: #2563eb; color: #fff; }
.step-dot.completed { background: #16a34a; color: #fff; }
.step-dot.pending { background: #e5e7eb; color: #9ca3af; }
.step-line { width: 2.5rem; height: 2px; flex-shrink: 0; transition: background 0.2s; }
.step-line.active { background: #2563eb; }
.step-line.completed { background: #16a34a; }
.step-line.pending { background: #e5e7eb; }
.step-label { font-size: 0.75rem; color: #9ca3af; text-align: center; margin-top: 0.5rem; }
.step-label.active { color: #2563eb; font-weight: 600; }
.step-label.completed { color: #16a34a; font-weight: 600; }
.step-content { display: none; }
.step-content.active { display: block; }
</style>

<div class="setup-wide mx-auto">
    <h1 class="text-2xl font-bold text-gray-800 mb-1 text-center"><?= __('Welcome to Turtle') ?></h1>
    <p class="text-gray-500 mb-6 text-center"><?= __("Let's get your portal set up.") ?></p>

    <form method="POST" action="/setup" enctype="multipart/form-data" id="setup-form">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

    <!-- New Installation vs Restore Backup -->
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <div class="flex items-center space-x-6 mb-2">
            <label class="flex items-center space-x-2 cursor-pointer">
                <input type="radio" name="setup_mode" value="new" checked data-action="toggleSetupMode" class="text-blue-600 focus:ring-blue-500">
                <span class="text-sm font-medium text-gray-700"><?= __('New Installation') ?></span>
            </label>
            <label class="flex items-center space-x-2 cursor-pointer">
                <input type="radio" name="setup_mode" value="restore" data-action="toggleSetupMode" class="text-blue-600 focus:ring-blue-500">
                <span class="text-sm font-medium text-gray-700"><?= __('Restore Backup') ?></span>
            </label>
        </div>
    </div>

    <!-- Restore Backup section (hidden by default) -->
    <div id="setup-restore-section" class="hidden bg-white rounded-lg shadow p-6 mb-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4"><?= __('Restore from Backup') ?></h2>
        <p class="text-sm text-gray-600 mb-4"><?= __('Upload a .turtle backup file to restore the application. No other configuration is needed.') ?></p>
        <div class="mb-4">
            <input type="file" name="backup_file" accept=".turtle" class="block w-full text-sm text-gray-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
        </div>
        <div class="mb-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
            <p class="text-sm text-yellow-800"><?= __('Warning: Restoring a backup will replace all current data. This cannot be undone.') ?></p>
        </div>
        <div class="flex justify-end mt-6">
            <button type="submit" id="restore-btn" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg hover:bg-blue-700 font-medium inline-flex items-center">
                <span id="restore-text"><?= __('Restore Backup') ?></span>
                <svg id="restore-spinner" class="hidden animate-spin -ml-1 mr-2 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
            </button>
        </div>
    </div>

    <!-- Step Indicator (hidden during restore mode) -->
    <div id="setup-steps-indicator">
        <div class="step-indicator">
            <div class="flex flex-col items-center">
                <div class="step-dot active" id="dot-1">1</div>
                <span class="step-label active" id="label-1"><?= __('Site Info') ?></span>
            </div>
            <div class="step-line active" id="line-1"></div>
            <div class="flex flex-col items-center">
                <div class="step-dot pending" id="dot-2">2</div>
                <span class="step-label pending" id="label-2"><?= __('Localization') ?></span>
            </div>
            <div class="step-line pending" id="line-2"></div>
            <div class="flex flex-col items-center">
                <div class="step-dot pending" id="dot-3">3</div>
                <span class="step-label pending" id="label-3"><?= __('Account') ?></span>
            </div>
            <div class="step-line pending" id="line-3"></div>
            <div class="flex flex-col items-center">
                <div class="step-dot pending" id="dot-4">4</div>
                <span class="step-label pending" id="label-4"><?= __('Email (SMTP)') ?></span>
            </div>
            <div class="step-line pending" id="line-4"></div>
            <div class="flex flex-col items-center">
                <div class="step-dot pending" id="dot-5">5</div>
                <span class="step-label pending" id="label-5"><?= __('Optional') ?></span>
            </div>
        </div>
    </div>

    <?php if ($msg = flash('error')): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4"><?= h($msg) ?></div>
    <?php endif; ?>
    <?php $errs = $_SESSION['_errors'] ?? []; unset($_SESSION['_errors']); ?>
    <?php if (!empty($errs)): ?>
        <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4">
            <ul class="list-disc list-inside text-sm">
                <?php foreach ($errs as $field => $msgs): ?>
                    <?php foreach ((array)$msgs as $m): ?>
                        <li><?= h($m) ?></li>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

        <!-- Step 1: Site Information -->
        <div class="step-content active" data-step="1">
            <h2 class="text-lg font-semibold text-gray-800 mb-4"><?= __('Site Information') ?></h2>

            <div class="mb-4">
                <label for="site_name" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Site Name') ?></label>
                <input type="text" name="site_name" id="site_name" value="<?= old('site_name', 'Turtle') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                <p class="text-xs text-gray-400 mt-1"><?= __('Used in page titles and branding. Default: Turtle') ?></p>
            </div>

            <div class="mb-4">
                <label for="site_url" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Site URL') ?></label>
                <input type="text" name="site_url" id="site_url" value="<?= old('site_url', 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                <p class="text-xs text-gray-400 mt-1"><?= __('Used in email links. Default: auto-detected internal address') ?></p>
            </div>

            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1"><?= __('Logo') ?></label>
                <div class="flex items-center space-x-2 mb-2">
                    <input type="radio" name="logo_default" value="1" <?= old('logo_default', '1') === '1' ? 'checked' : '' ?> class="text-blue-600 focus:ring-blue-500">
                    <span class="text-sm text-gray-700"><?= __('Use default logo') ?></span>
                </div>
                <div class="flex items-center space-x-2 mb-2">
                    <input type="radio" name="logo_default" value="0" <?= old('logo_default', '1') === '0' ? 'checked' : '' ?> class="text-blue-600 focus:ring-blue-500">
                    <span class="text-sm text-gray-700"><?= __('Upload custom logo') ?></span>
                </div>
                <input type="file" name="logo" accept="image/png,image/jpeg,image/gif" class="block text-sm text-gray-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                <p class="text-xs text-gray-400 mt-1"><?= __('Recommended: 200x50px PNG, JPEG, or GIF.') ?></p>
            </div>

            <div class="flex justify-end mt-6">
                <button type="button" data-action="nextStep" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg hover:bg-blue-700 font-medium"><?= __('Next →') ?></button>
            </div>
        </div>

        <!-- Step 2: Localization -->
        <div class="step-content" data-step="2">
            <h2 class="text-lg font-semibold text-gray-800 mb-4"><?= __('Localization') ?></h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div>
                    <label for="default_country" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Default Country') ?> <span class="text-red-500">*</span></label>
                    <select name="default_country" id="default_country" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                        <option value="US" <?= old('default_country', 'US') === 'US' ? 'selected' : '' ?>>United States</option>
                        <option value="CA" <?= old('default_country', 'US') === 'CA' ? 'selected' : '' ?>>Canada</option>
                    </select>
                </div>
                <div>
                    <label for="default_language" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Default Language') ?> <span class="text-red-500">*</span></label>
                    <select name="default_language" id="default_language" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                        <?php foreach (languages() as $code => $name): ?>
                            <option value="<?= $code ?>" <?= old('default_language', 'en') === $code ? 'selected' : '' ?>><?= $name ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mb-4">
                <label for="timezone" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Default Timezone') ?> <span class="text-red-500">*</span></label>
                <select name="timezone" id="timezone" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                    <?php foreach ($timezones as $tz): ?>
                        <option value="<?= $tz ?>" <?= $tz === (old('timezone', $selectedTz)) ? 'selected' : '' ?>><?= $tz ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-4">
                <label for="ntp_server" class="block text-sm font-medium text-gray-700 mb-1"><?= __('NTP Server') ?></label>
                <input type="text" name="ntp_server" id="ntp_server" value="<?= old('ntp_server', 'time.gov') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-400 mt-1"><?= __('Used for time sync. Default: time.gov') ?></p>
            </div>

            <div class="flex justify-between mt-6">
                <button type="button" data-action="prevStep" class="px-6 py-2.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium"><?= __('← Back') ?></button>
                <button type="button" data-action="nextStep" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg hover:bg-blue-700 font-medium"><?= __('Next →') ?></button>
            </div>
        </div>

        <!-- Step 3: Create Account -->
        <div class="step-content" data-step="3">
            <h2 class="text-lg font-semibold text-gray-800 mb-4"><?= __('Create Administrator Account') ?></h2>

            <div class="mb-4">
                <label for="name" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Your Name') ?></label>
                <input type="text" name="name" id="name" value="<?= old('name', '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500" required>
            </div>
            <div class="mb-4">
                <label for="email" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Email Address') ?></label>
                <input type="email" name="email" id="email" value="<?= old('email', '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500" required>
            </div>
            <div class="mb-4">
                <label for="password" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Password') ?></label>
                <input type="password" name="password" id="password" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required minlength="8">
            </div>
            <div class="mb-4">
                <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Confirm Password') ?></label>
                <input type="password" name="password_confirmation" id="password_confirmation" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" required minlength="8">
            </div>

            <div class="mb-4 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                <p class="text-sm text-blue-800">
                    <strong><?= __('Administrator Account') ?></strong> — <?= __('This account will have full system access, including the ability to manage all properties, tenants, leases, tickets, and staff. You can invite additional landlords, property managers, and staff after setup.') ?>
                </p>
            </div>

            <div class="flex justify-between mt-6">
                <button type="button" data-action="prevStep" class="px-6 py-2.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium"><?= __('← Back') ?></button>
                <button type="button" data-action="nextStep" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg hover:bg-blue-700 font-medium"><?= __('Next →') ?></button>
            </div>
        </div>

        <!-- Step 4: Email (SMTP) -->
        <div class="step-content" data-step="4">
            <h2 class="text-lg font-semibold text-gray-800 mb-4"><?= __('Email (SMTP)') ?> <span class="text-sm font-normal text-gray-500"><?= __('— optional, can configure later') ?></span></h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div>
                    <label for="mail_host" class="block text-sm font-medium text-gray-700 mb-1"><?= __('SMTP Host') ?></label>
                    <input type="text" name="mail_host" id="mail_host" value="<?= old('mail_host', 'mailpit') ?>" placeholder="mailpit" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label for="mail_port" class="block text-sm font-medium text-gray-700 mb-1"><?= __('SMTP Port') ?></label>
                    <input type="number" name="mail_port" id="mail_port" value="<?= old('mail_port', '1025') ?>" placeholder="1025" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="mb-4">
                <label for="mail_auth_mode" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Authentication Method') ?></label>
                <select id="mail_auth_mode" name="mail_auth_mode" data-action="toggleMailAuth" class="w-full max-w-xs border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                    <option value="password" <?= old('mail_auth_mode', $mailOauth['mail_auth_mode'] ?? 'password') === 'password' ? 'selected' : '' ?>><?= __('Password') ?></option>
                    <option value="oauth2" <?= old('mail_auth_mode', $mailOauth['mail_auth_mode'] ?? '') === 'oauth2' ? 'selected' : '' ?>><?= __('OAuth2 (Google)') ?></option>
                </select>
            </div>

            <div id="mail-password-fields" class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div>
                    <label for="mail_username" class="block text-sm font-medium text-gray-700 mb-1"><?= __('SMTP Username') ?></label>
                    <input type="text" name="mail_username" id="mail_username" value="<?= old('mail_username', '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" autocomplete="off">
                </div>
                <div>
                    <label for="mail_password" class="block text-sm font-medium text-gray-700 mb-1"><?= __('SMTP Password') ?></label>
                    <input type="password" name="mail_password" id="mail_password" value="<?= old('mail_password', '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" autocomplete="off">
                </div>
            </div>

            <div id="mail-oauth-fields" class="mb-4 hidden">
                <p class="text-xs text-gray-500 mb-3"><?= __('Create a Google Cloud OAuth client with the Gmail API scope, then add the redirect URI below to it.') ?></p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="mail_oauth_client_id" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Google Client ID') ?></label>
                        <input type="text" name="mail_oauth_client_id" id="mail_oauth_client_id" value="<?= old('mail_oauth_client_id', $mailOauth['mail_oauth_client_id'] ?? '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" autocomplete="off">
                    </div>
                    <div>
                        <label for="mail_oauth_client_secret" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Google Client Secret') ?></label>
                        <input type="password" name="mail_oauth_client_secret" id="mail_oauth_client_secret" value="<?= old('mail_oauth_client_secret', $mailOauth['mail_oauth_client_secret'] ?? '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" autocomplete="off">
                    </div>
                    <div>
                        <label for="mail_oauth_email" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Gmail Address') ?></label>
                        <input type="email" name="mail_oauth_email" id="mail_oauth_email" value="<?= old('mail_oauth_email', $mailOauth['mail_oauth_email'] ?? '') ?>" placeholder="you@gmail.com" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" autocomplete="off">
                    </div>
                    <div>
                        <label for="mail_oauth_refresh_token" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Refresh Token (optional)') ?></label>
                        <input type="password" name="mail_oauth_refresh_token" id="mail_oauth_refresh_token" value="<?= old('mail_oauth_refresh_token', $mailOauth['mail_oauth_refresh_token'] ?? '') ?>" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500" autocomplete="off">
                        <p class="text-xs text-gray-400 mt-1"><?= __('Paste a token generated outside Turtle instead of using the Connect button.') ?></p>
                    </div>
                </div>
                <div class="mt-3 p-3 bg-gray-50 rounded-lg">
                    <p class="text-xs font-medium text-gray-500 mb-1"><?= __('Redirect URI') ?></p>
                    <code class="text-xs text-gray-700 break-all"><?= h($mailOauthRedirectUri ?? '') ?></code>
                </div>
                <div class="flex flex-wrap items-center gap-3 mt-3">
                    <button type="submit" formaction="/setup/google/connect" formmethod="POST" formnovalidate class="bg-indigo-600 text-white px-4 py-2 rounded-lg hover:bg-indigo-700 font-medium text-sm"><?= __('Connect with Google') ?></button>
                    <?php if (!empty($mailOauthConnected)): ?>
                        <span class="text-sm text-green-700 font-medium"><?= __('Gmail OAuth2 is connected.') ?></span>
                        <button type="submit" formaction="/setup/google/disconnect" formmethod="POST" formnovalidate class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700 font-medium text-sm"><?= __('Disconnect Google') ?></button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="mail_from_address" class="block text-sm font-medium text-gray-700 mb-1"><?= __('From Address') ?></label>
                    <input type="email" name="mail_from_address" id="mail_from_address" value="<?= old('mail_from_address', 'noreply@turtleapp.com') ?>" placeholder="noreply@turtleapp.com" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label for="mail_from_name" class="block text-sm font-medium text-gray-700 mb-1"><?= __('From Name') ?></label>
                    <input type="text" name="mail_from_name" id="mail_from_name" value="<?= old('mail_from_name', 'Turtle') ?>" placeholder="Turtle" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="flex justify-between mt-6">
                <button type="button" data-action="prevStep" class="px-6 py-2.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium"><?= __('← Back') ?></button>
                <button type="button" data-action="nextStep" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg hover:bg-blue-700 font-medium"><?= __('Next →') ?></button>
            </div>
        </div>

        <!-- Step 5: Optional -->
        <div class="step-content" data-step="5">
            <h2 class="text-lg font-semibold text-gray-800 mb-4"><?= __('Optional Setup') ?></h2>

            <div class="mb-6">
                <label class="flex items-start space-x-3">
                    <input type="checkbox" name="load_sample_data" value="1" class="mt-1 h-4 w-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                    <span class="text-sm text-gray-600">
                        <strong class="text-gray-800"><?= __('Load sample data') ?></strong><br>
                        <?= __('Creates demo companies, properties, tenants, maintenance tickets, and resources so you can explore the portal immediately.') ?>
                    </span>
                </label>
            </div>

            <div class="mb-6">
                <label class="flex items-start space-x-3">
                    <input type="checkbox" name="telemetry_enabled" value="1" <?= old('telemetry_enabled', '1') === '1' ? 'checked' : '' ?> class="mt-1 h-4 w-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                    <span class="text-sm text-gray-600">
                        <strong class="text-gray-800"><?= __('Share telemetry data') ?></strong><br>
                        <?= __('Sends anonymous system stats (version, update channel, PHP, OS, architecture, Docker vs Home Assistant) at most once per day. No users, tenants, properties, names, emails, or addresses are ever sent. You can change this later in Settings.') ?>
                    </span>
                </label>
            </div>

            <div class="mb-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                <p class="text-sm text-yellow-800">
                    <strong><?= __('After setup') ?></strong> — <?= __('You can configure email, permissions, and branding settings at any time from') ?> <strong><?= __('Settings → General') ?></strong>. <?= __('Additional staff, tenants, and properties can be added through their respective pages.') ?>
                </p>
            </div>

            <div class="flex justify-between mt-6">
                <button type="button" data-action="prevStep" class="px-6 py-2.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium"><?= __('← Back') ?></button>
                <button type="submit" id="finish-btn" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg hover:bg-blue-700 font-medium inline-flex items-center">
                    <span id="finish-text"><?= __('Finish Setup') ?></span>
                    <svg id="finish-spinner" class="hidden animate-spin -ml-1 mr-2 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                </button>
            </div>
        </div>
    </form>
</div>

<script nonce="<?= h(csp_nonce()) ?>">
var currentStep = 1;
var totalSteps = 5;

function showStep(n) {
    document.querySelectorAll('.step-content').forEach(function(el) {
        el.classList.remove('active');
    });
    document.querySelector('.step-content[data-step="' + n + '"]').classList.add('active');

    for (var i = 1; i <= totalSteps; i++) {
        var dot = document.getElementById('dot-' + i);
        var label = document.getElementById('label-' + i);
        var line = document.getElementById('line-' + i);

        dot.classList.remove('active', 'completed', 'pending');
        label.classList.remove('active', 'completed', 'pending');

        if (line) {
            line.classList.remove('active', 'completed', 'pending');
        }

        if (i < n) {
            dot.classList.add('completed');
            dot.textContent = '✓';
            label.classList.add('completed');
            if (line) line.classList.add('completed');
        } else if (i === n) {
            dot.classList.add('active');
            dot.textContent = i;
            label.classList.add('active');
            if (line && i < totalSteps) line.classList.add('active');
        } else {
            dot.classList.add('pending');
            dot.textContent = i;
            label.classList.add('pending');
            if (line) line.classList.add('pending');
        }
    }

    currentStep = n;
}

function validateStep(n) {
    var container = document.querySelector('.step-content[data-step="' + n + '"]');
    var required = container.querySelectorAll('[required]');
    var problems = [];
    var labels = {name: 'Name', email: 'Email address', password: 'Password', password_confirmation: 'Password confirmation'};
    function labelFor(el) {
        return labels[el.id] || labels[el.name] || 'This field';
    }
    function markBad(el) {
        el.classList.add('border-red-500');
        el.classList.remove('border-gray-300');
    }
    function markOk(el) {
        el.classList.remove('border-red-500');
        el.classList.add('border-gray-300');
    }
    for (var i = 0; i < required.length; i++) {
        if (!required[i].value.trim()) {
            markBad(required[i]);
            problems.push(labelFor(required[i]) + ' is required.');
        } else {
            markOk(required[i]);
        }
    }

    if (n === 3) {
        var pw = document.getElementById('password');
        var confirm = document.getElementById('password_confirmation');
        if (pw.value && confirm.value && pw.value !== confirm.value) {
            markBad(confirm);
            problems.push('Password confirmation does not match.');
        }
        // Mirror server rules (email format, min:8): without this, Next lets
        // bad values through, then native validation silently blocks Finish
        // on the now-hidden fields ("click does nothing", no bubble).
        var email = document.getElementById('email');
        if (email.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
            markBad(email);
            problems.push('Email address must be a valid email.');
        }
        if (pw.value && pw.value.length < 8) {
            markBad(pw);
            problems.push('Password must be at least 8 characters.');
        }
    }

    if (n === 4) {
        // Optional fields, but a non-empty From Address must still be an email
        // or native validation will silently block Finish later.
        var fromAddr = document.getElementById('mail_from_address');
        if (fromAddr.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(fromAddr.value.trim())) {
            markBad(fromAddr);
            problems.push('From Address must be a valid email.');
        } else {
            markOk(fromAddr);
        }
    }

    if (problems.length) {
        alert(problems.join('\n'));
    }
    return problems.length === 0;
}

function nextStep() {
    if (currentStep < totalSteps) {
        if (!validateStep(currentStep)) return;
        showStep(currentStep + 1);
    }
}

function prevStep() {
    if (currentStep > 1) {
        showStep(currentStep - 1);
    }
}

function toggleSetupMode() {
    var mode = document.querySelector('input[name="setup_mode"]:checked').value;
    var restoreSection = document.getElementById('setup-restore-section');
    var stepsIndicator = document.getElementById('setup-steps-indicator');
    var stepContents = document.querySelectorAll('.step-content');

    if (mode === 'restore') {
        restoreSection.classList.remove('hidden');
        stepsIndicator.classList.add('hidden');
        stepContents.forEach(function(el) { el.classList.remove('active'); });
        document.getElementById('setup-form').action = '/setup/restore';
    } else {
        restoreSection.classList.add('hidden');
        stepsIndicator.classList.remove('hidden');
        document.querySelector('.step-content[data-step="1"]').classList.add('active');
        document.getElementById('setup-form').action = '/setup';
    }
}

// Restore form submission
document.getElementById('restore-btn').addEventListener('click', function(e) {
    var fileInput = document.querySelector('input[name="backup_file"]');
    if (!fileInput.files.length) {
        alert('<?= __('Please select a backup file to restore.') ?>');
        e.preventDefault();
        return false;
    }
    // Prevent native submit so we control the single submission
    e.preventDefault();
    var btn = document.getElementById('restore-btn');
    btn.disabled = true;
    document.getElementById('restore-text').classList.add('hidden');
    document.getElementById('restore-spinner').classList.remove('hidden');
    document.getElementById('setup-form').submit();
});

// Prevent double-click on finish button
document.getElementById('setup-form').addEventListener('submit', function(e) {
    var mode = document.querySelector('input[name="setup_mode"]:checked').value;
    if (mode === 'restore') return; // handled above
    var submitter = e.submitter;
    if (submitter && submitter.id !== 'finish-btn') {
        return;
    }
    var btn = document.getElementById('finish-btn');
    if (btn.disabled) return false;
    btn.disabled = true;
    document.getElementById('finish-text').classList.add('hidden');
    document.getElementById('finish-spinner').classList.remove('hidden');
});

function toggleMailAuth() {
    var modeEl = document.getElementById('mail_auth_mode');
    if (!modeEl) return;
    var mode = modeEl.value;
    var pw = document.getElementById('mail-password-fields');
    var oauth = document.getElementById('mail-oauth-fields');
    if (pw) pw.classList.toggle('hidden', mode !== 'password');
    if (oauth) oauth.classList.toggle('hidden', mode !== 'oauth2');
}
toggleMailAuth();

// Handle validation error redirect — show step 3 so errors are visible
(function() {
    var hasErrors = <?= !empty($_SESSION['_errors']) ? 'true' : 'false' ?>;
    var startStep = <?= (int)($startStep ?? 1) ?>;
    if (hasErrors) {
        showStep(3);
    } else if (startStep > 1 && startStep <= totalSteps) {
        showStep(startStep);
    }
})();

// Timezone filtering by country
var tzByCountry = <?= json_encode($tzByCountry, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
var tzSelect = document.getElementById('timezone');
var countrySelect = document.getElementById('default_country');

function filterTimezones(country) {
    var selected = tzSelect.value;
    var tzs = tzByCountry[country] || [];
    var generic = tzByCountry['generic'] || [];
    var all = tzs.concat(generic.filter(function(t) { return tzs.indexOf(t) === -1; }));
    tzSelect.innerHTML = '';
    all.forEach(function(tz) {
        var opt = document.createElement('option');
        opt.value = tz;
        opt.textContent = tz;
        tzSelect.appendChild(opt);
    });
    if (all.indexOf(selected) !== -1) {
        tzSelect.value = selected;
    } else {
        tzSelect.value = all[0] || '';
    }
}

if (countrySelect) {
    filterTimezones(countrySelect.value);
    countrySelect.addEventListener('change', function() {
        filterTimezones(this.value);
    });
}
</script>
