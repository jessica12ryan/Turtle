<div class="mb-6">
    <h2 class="text-lg font-semibold text-gray-800"><?= __('Software Updates') ?></h2>
    <p class="text-sm text-gray-500 mt-1"><?= __('Manage application updates and version information.') ?></p>
</div>

<!-- Automatic Updates -->
<div class="bg-white rounded-lg shadow p-6 mb-6">
    <div class="flex items-start justify-between gap-4 mb-4">
        <div>
            <h3 class="text-sm font-medium text-gray-700"><?= __('Automatic Updates') ?></h3>
            <p class="text-xs text-gray-500 mt-1"><?= __('Automatically install updates in the background using the selected update channel.') ?></p>
        </div>
    </div>
    <?php if (!empty($isHomeAssistantAddon)): ?>
        <div class="p-3 bg-blue-50 border border-blue-200 rounded-lg text-sm text-blue-800">
            <?= __('Updates are managed by Home Assistant. Use the Home Assistant add-on update UI to install updates.') ?>
        </div>
    <?php else: ?>
    <form method="POST" action="/settings/auto-updates" id="auto-updates-form" class="space-y-4">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <label class="flex items-center space-x-3">
            <input type="checkbox" name="auto_update_enabled" value="1" id="auto_update_enabled" <?= !empty($autoUpdateEnabled) ? 'checked' : '' ?> class="h-4 w-4 rounded border-gray-300 text-blue-600">
            <span class="text-sm text-gray-700"><?= __('Enable automatic updates') ?></span>
        </label>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="auto_update_frequency" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Update schedule') ?></label>
                <select name="auto_update_frequency" id="auto_update_frequency" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                    <option value="immediately" <?= ($autoUpdateFrequency ?? 'weekly') === 'immediately' ? 'selected' : '' ?>><?= __('Immediately') ?></option>
                    <option value="weekly" <?= ($autoUpdateFrequency ?? 'weekly') === 'weekly' ? 'selected' : '' ?>><?= __('Weekly') ?></option>
                    <option value="biweekly" <?= ($autoUpdateFrequency ?? 'weekly') === 'biweekly' ? 'selected' : '' ?>><?= __('Every 2 weeks') ?></option>
                    <option value="monthly" <?= ($autoUpdateFrequency ?? 'weekly') === 'monthly' ? 'selected' : '' ?>><?= __('Monthly') ?></option>
                </select>
            </div>
            <div id="auto-update-day-wrap">
                <label for="auto_update_day" class="block text-sm font-medium text-gray-700 mb-1"><?= __('Day of week') ?></label>
                <select name="auto_update_day" id="auto_update_day" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                    <?php $days = ['monday' => __('Monday'), 'tuesday' => __('Tuesday'), 'wednesday' => __('Wednesday'), 'thursday' => __('Thursday'), 'friday' => __('Friday'), 'saturday' => __('Saturday'), 'sunday' => __('Sunday')]; ?>
                    <?php foreach ($days as $value => $label): ?>
                        <option value="<?= $value ?>" <?= ($autoUpdateDay ?? 'sunday') === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <p class="text-xs text-gray-500"><?= __('Scheduled updates run on the selected day in the app timezone. “Immediately” installs an available update on the next automatic check.') ?></p>

        <div class="text-xs text-gray-500">
            <span class="font-medium text-gray-600"><?= __('Last automatic update attempt:') ?></span>
            <?= !empty($autoUpdateLastAttemptAt ?? '') ? h(display_time((string)$autoUpdateLastAttemptAt)) : __('Never') ?>
            <?php if (!empty($autoUpdateLastResult ?? '')): ?>
                <span class="text-gray-400">&bull;</span>
                <span><?= h((string)$autoUpdateLastResult) ?></span>
            <?php endif; ?>
        </div>

        <div>
            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm font-medium"><?= __('Save Automatic Updates') ?></button>
        </div>
    </form>
    <?php endif; ?>
</div>

<!-- Channel Toggle -->
<div class="bg-white rounded-lg shadow p-6 mb-6">
    <div class="flex items-center justify-between">
        <div>
            <h3 class="text-sm font-medium text-gray-700"><?= __('Update Channel') ?></h3>
            <p class="text-xs text-gray-500 mt-1"><?= __('Stable: latest tagged release') ?> &bull; <?= __('Development: latest master branch') ?></p>
        </div>
        <div class="flex items-center space-x-3">
            <span class="text-sm font-medium <?= $channel === 'stable' ? 'text-blue-700' : 'text-gray-500' ?>"><?= __('Stable') ?></span>
            <button type="button" id="channel-toggle" data-action="toggleChannel" class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors duration-200 <?= $channel === 'development' ? 'bg-yellow-500' : 'bg-blue-600' ?>">
                <span class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform duration-200 <?= $channel === 'development' ? 'translate-x-6' : 'translate-x-1' ?>"></span>
            </button>
            <span class="text-sm font-medium <?= $channel === 'development' ? 'text-yellow-700' : 'text-gray-500' ?>"><?= __('Development') ?></span>
        </div>
    </div>
</div>

<!-- Version Cards -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-lg shadow p-6">
        <p class="text-sm text-gray-500 mb-1"><?= __('Current Version') ?></p>
        <p class="text-2xl font-bold text-gray-800 dark:text-gray-100" id="current-version"><?= h($currentVersion) ?></p>
    </div>
    <div class="bg-white rounded-lg shadow p-6">
        <p class="text-sm text-gray-500 mb-1"><?= __('Latest Available') ?></p>
        <p class="text-2xl font-bold text-gray-800 dark:text-gray-100" id="latest-version"><?= h($latestVersion ?: '—') ?></p>
    </div>
    <div class="bg-white rounded-lg shadow p-6">
        <p class="text-sm text-gray-500 mb-1"><?= __('Last Checked') ?></p>
        <p class="text-sm font-medium text-gray-800" id="last-check"><?= h($lastCheck ? display_time($lastCheck) : __('Never')) ?></p>
    </div>
</div>

<!-- Loading -->
<div id="checking-section" class="bg-white rounded-lg shadow p-6 mb-6">
    <div class="flex items-center justify-center space-x-3 py-4">
        <svg class="w-5 h-5 animate-spin text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
        <span class="text-gray-600 text-sm"><?= __('Checking for updates...') ?></span>
    </div>
</div>

<!-- Error -->
<div id="check-result" class="hidden mb-6"></div>

<!-- Update Available -->
<div id="update-section" class="hidden">
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <div class="flex items-start space-x-4">
            <div class="flex-shrink-0">
                <svg class="w-6 h-6 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div class="flex-1">
                <h2 class="text-lg font-semibold text-gray-800"><?= __('Update Available') ?></h2>
                <p class="text-sm text-gray-600 mt-1"><?= __('Version') ?> <span id="update-latest-version"></span> <?= __('is available.') ?></p>
                <div id="release-notes" class="mt-3 p-3 bg-gray-50 rounded-lg text-sm text-gray-700 max-h-64 overflow-y-auto prose prose-sm max-w-none"></div>
                <?php if (!empty($isHomeAssistantAddon)): ?>
                    <p class="mt-4 text-sm text-blue-800 bg-blue-50 border border-blue-200 rounded-lg p-3"><?= __('Updates are managed by Home Assistant. Use the Home Assistant add-on update UI to install updates.') ?></p>
                <?php else: ?>
                    <button id="apply-btn" data-action="applyUpdate" class="mt-4 bg-green-600 text-white px-6 py-2 rounded-lg hover:bg-green-700 font-medium">
                        <?= __('Apply Update') ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Progress -->
<div id="progress-section" class="hidden">
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4"><?= __('Applying Update...') ?></h2>
        <div class="mb-4">
            <div class="w-full bg-gray-200 rounded-full h-3">
                <div id="progress-bar" class="bg-blue-600 h-3 w-0 rounded-full transition-all duration-500"></div>
            </div>
            <p id="progress-text" class="text-sm text-gray-600 mt-2"><?= __('Starting...') ?></p>
        </div>
        <div id="step-list" class="space-y-2">
            <div class="step-item" data-step="0">
                <div class="flex items-center space-x-2">
                    <span class="step-icon w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center flex-shrink-0">
                        <svg class="w-3 h-3 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <span class="step-label text-sm text-gray-600"><?= __('Preparing working directory...') ?></span>
                </div>
            </div>
            <div class="step-item" data-step="1">
                <div class="flex items-center space-x-2">
                    <span class="step-icon w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center flex-shrink-0">
                        <svg class="w-3 h-3 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <span class="step-label text-sm text-gray-600"><?= __('Ensuring storage directories...') ?></span>
                </div>
            </div>
            <div class="step-item" data-step="2">
                <div class="flex items-center space-x-2">
                    <span class="step-icon w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center flex-shrink-0">
                        <svg class="w-3 h-3 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <span class="step-label text-sm text-gray-600"><?= __('Fetching latest code...') ?></span>
                </div>
            </div>
            <div class="step-item" data-step="3">
                <div class="flex items-center space-x-2">
                    <span class="step-icon w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center flex-shrink-0">
                        <svg class="w-3 h-3 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <span class="step-label text-sm text-gray-600"><?= __('Checking for changes...') ?></span>
                </div>
            </div>
            <div class="step-item" data-step="4">
                <div class="flex items-center space-x-2">
                    <span class="step-icon w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center flex-shrink-0">
                        <svg class="w-3 h-3 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <span class="step-label text-sm text-gray-600"><?= __('Pulling updates...') ?></span>
                </div>
            </div>
            <div class="step-item" data-step="5">
                <div class="flex items-center space-x-2">
                    <span class="step-icon w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center flex-shrink-0">
                        <svg class="w-3 h-3 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <span class="step-label text-sm text-gray-600"><?= __('Running migrations...') ?></span>
                </div>
            </div>
            <div class="step-item" data-step="6">
                <div class="flex items-center space-x-2">
                    <span class="step-icon w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center flex-shrink-0">
                        <svg class="w-3 h-3 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <span class="step-label text-sm text-gray-600"><?= __('Restarting services...') ?></span>
                </div>
            </div>
        </div>
        <div id="error-output" class="mt-4 p-3 bg-red-50 border border-red-200 rounded-lg hidden">
            <p class="text-sm font-medium text-red-800"><?= __('Errors encountered:') ?></p>
            <pre id="error-text" class="text-xs text-red-700 mt-1 whitespace-pre-wrap"></pre>
        </div>
    </div>
    <div id="complete-section" class="hidden">
        <div class="bg-white rounded-lg shadow p-6 text-center">
            <svg class="w-16 h-16 text-green-500 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <h2 class="text-xl font-bold text-gray-800 mb-2"><?= __('Update Complete!') ?></h2>
            <p class="text-gray-600 mb-4"><?= __('The application has been updated successfully.') ?></p>
            <button data-navigate="/settings?tab=updates" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 font-medium"><?= __('Reload') ?></button>
        </div>
    </div>
</div>

<!-- Up to Date -->
<div id="up-to-date-section" class="hidden">
    <div class="bg-white rounded-lg shadow p-6 text-center">
        <svg class="w-16 h-16 text-blue-500 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <h2 class="text-xl font-bold text-gray-800 mb-2"><?= __("You're Up to Date!") ?></h2>
        <p class="text-gray-600"><?= __('Running the latest version.') ?></p>
    </div>
</div>

<!-- Anonymous System Stats (opt-out, default ON) -->
<div class="bg-white rounded-lg shadow p-6 mt-6">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h3 class="text-sm font-medium text-gray-700"><?= __('Anonymous System Stats') ?></h3>
            <p class="text-xs text-gray-500 mt-1"><?= __('Helps development: version, update channel, PHP, OS, architecture, Docker vs Home Assistant. No users, tenants, properties, names, emails, or addresses are ever sent. Max once per day to PostHog Cloud (IP discarded).') ?></p>
            <?php if (!empty($telemetryInstallId ?? '')): ?>
                <p class="text-xs text-gray-400 mt-2"><?= __('Install ID:') ?> <code><?= h($telemetryInstallId) ?></code></p>
            <?php endif; ?>
            <p class="text-xs text-gray-400 mt-1"><?= __('Last sent:') ?> <?= !empty($telemetryLastSent ?? '') ? h(display_time($telemetryLastSent)) : __('Never') ?></p>
        </div>
        <form method="POST" action="/settings/telemetry" class="flex items-center space-x-3 flex-shrink-0">
            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
            <label class="flex items-center space-x-2 text-sm text-gray-600">
                <input type="checkbox" name="telemetry_enabled" value="1" <?= !empty($telemetryEnabled ?? true) ? 'checked' : '' ?> data-auto-submit class="h-4 w-4 rounded border-gray-300 text-blue-600">
                <span><?= __('Share stats') ?></span>
            </label>
        </form>
    </div>
</div>

<style nonce="<?= h(csp_nonce()) ?>">
#release-notes h2 { font-size: 1.1rem; font-weight: 700; margin: 0.75rem 0 0.5rem; color: #111827; }
#release-notes h3 { font-size: 1rem; font-weight: 600; margin: 0.75rem 0 0.4rem; color: #1f2937; }
#release-notes p { margin: 0.5rem 0; line-height: 1.5; }
#release-notes ul, #release-notes ol { margin: 0.5rem 0; padding-left: 1.25rem; list-style: disc; }
#release-notes ol { list-style: decimal; }
#release-notes li { margin: 0.25rem 0; line-height: 1.4; word-break: break-word; }
#release-notes a { color: #2563eb; text-decoration: underline; }
#release-notes a:hover { color: #1d4ed8; }
#release-notes code { background: #e5e7eb; padding: 0.1rem 0.3rem; border-radius: 0.25rem; font-size: 0.85em; }
#release-notes pre { background: #f3f4f6; padding: 0.5rem; border-radius: 0.375rem; overflow-x: auto; white-space: pre-wrap; word-break: break-word; }
.dark #release-notes h2, .dark #release-notes h3 { color: #f1f5f9; }
.dark #release-notes a { color: #60a5fa; }
.dark #release-notes code { background: #334155; }
.dark #release-notes pre { background: #1e293b; }
</style>
<script nonce="<?= h(csp_nonce()) ?>">
let updateId = null;
let pollTimer = null;
let currentChannel = '<?= $channel ?>';

function formatReleaseBody(body) {
    if (!body) return body;
    const normalized = body.replace(/\r\n/g, '\n');
    const lines = normalized.split('\n');
    const out = lines.map(line => {
        const trimmed = line.trim();
        // Detect raw commit lines like "2c9daf7 chore: ..." or "f601c6b fix: ..." -> turn into markdown list item
        if (/^[0-9a-f]{7,40}\s+/.test(trimmed) && !/^[-*]\s/.test(trimmed)) {
            return '- ' + trimmed;
        }
        return line;
    });
    return out.join('\n');
}

function toggleChannel() {
    const newChannel = currentChannel === 'stable' ? 'development' : 'stable';

    fetch((window.baseUrl || '') + '/settings/update-channel', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: '_csrf=<?= csrf_token() ?>&channel=' + newChannel
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            currentChannel = data.channel;
            const toggle = document.getElementById('channel-toggle');
            const stableLabel = toggle.previousElementSibling;
            const devLabel = toggle.nextElementSibling;

            if (currentChannel === 'development') {
                toggle.className = 'relative inline-flex h-6 w-11 items-center rounded-full bg-yellow-500 transition-colors duration-200';
                toggle.querySelector('span').className = 'inline-block h-4 w-4 transform rounded-full bg-white transition-transform duration-200 translate-x-6';
                stableLabel.className = 'text-sm font-medium text-gray-500';
                devLabel.className = 'text-sm font-medium text-yellow-700';
            } else {
                toggle.className = 'relative inline-flex h-6 w-11 items-center rounded-full bg-blue-600 transition-colors duration-200';
                toggle.querySelector('span').className = 'inline-block h-4 w-4 transform rounded-full bg-white transition-transform duration-200 translate-x-1';
                stableLabel.className = 'text-sm font-medium text-blue-700';
                devLabel.className = 'text-sm font-medium text-gray-500';
            }

            document.getElementById('latest-version').textContent = '—';
            document.getElementById('last-check').textContent = <?= json_encode(__('Never'), JSON_HEX_APOS|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;
            document.getElementById('update-section').classList.add('hidden');
            document.getElementById('up-to-date-section').classList.add('hidden');
            document.getElementById('checking-section').classList.remove('hidden');
            document.getElementById('check-result').classList.add('hidden');
            checkForUpdates();
        }
    })
    .catch(err => {
        document.getElementById('check-result').classList.remove('hidden');
        document.getElementById('check-result').innerHTML = '<div class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">' + escapeHtml(err.message) + '</div>';
    });
}

function checkForUpdates() {
    document.getElementById('checking-section').classList.remove('hidden');
    document.getElementById('check-result').classList.add('hidden');
    document.getElementById('update-section').classList.add('hidden');
    document.getElementById('up-to-date-section').classList.add('hidden');

    fetch((window.baseUrl || '') + '/updates/check', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: '_csrf=<?= csrf_token() ?>' })
        .then(r => r.json())
        .then(data => {
            document.getElementById('checking-section').classList.add('hidden');

            if (data.error) {
                document.getElementById('check-result').classList.remove('hidden');
                document.getElementById('check-result').innerHTML = '<div class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">' + escapeHtml(data.error) + '</div>';
                return;
            }

            document.getElementById('latest-version').textContent = data.latest_version || '—';
            document.getElementById('last-check').textContent = data.last_check || 'Never';

            if (data.update_available) {
                document.getElementById('update-section').classList.remove('hidden');
                document.getElementById('up-to-date-section').classList.add('hidden');
                document.getElementById('update-latest-version').textContent = data.latest_version;

                if (data.channel === 'development') {
                    const behindMsg = data.behind_count ? data.behind_count + ' commit(s) behind.' : '';
                    document.getElementById('release-notes').innerHTML = '<pre class="text-xs whitespace-pre-wrap break-words">' + escapeHtml(behindMsg) + '</pre>';
                } else if (data.release_body) {
                    // Sanitize release_body: marked output is not sanitized by default
                    let rawHtml = '';
                    const mdBody = formatReleaseBody(data.release_body);
                    try {
                        if (typeof marked !== 'undefined' && marked && typeof marked.parse === 'function') {
                            rawHtml = marked.parse(mdBody, { gfm: true, breaks: true });
                        } else {
                            rawHtml = '<pre class="text-xs whitespace-pre-wrap break-words">' + escapeHtml(mdBody) + '</pre>';
                        }
                    } catch (e) {
                        rawHtml = '<pre class="text-xs whitespace-pre-wrap break-words">' + escapeHtml(mdBody) + '</pre>';
                    }
                    // Minimal sanitizer: strip script/iframe/on* handlers if DOMPurify not available
                    if (window.DOMPurify && window.DOMPurify.sanitize) {
                        rawHtml = window.DOMPurify.sanitize(rawHtml);
                    } else {
                        // Fallback: remove script tags and event handlers
                        const temp = document.createElement('div');
                        temp.innerHTML = rawHtml;
                        temp.querySelectorAll('script, iframe, object, embed').forEach(el => el.remove());
                        temp.querySelectorAll('*').forEach(el => {
                            [...el.attributes].forEach(attr => {
                                if (attr.name.startsWith('on')) el.removeAttribute(attr.name);
                            });
                            if (el.getAttribute('href') && el.getAttribute('href').trim().toLowerCase().startsWith('javascript:')) {
                                el.removeAttribute('href');
                            }
                        });
                        rawHtml = temp.innerHTML;
                    }
                    document.getElementById('release-notes').innerHTML = rawHtml;
                }
            } else {
                document.getElementById('update-section').classList.add('hidden');
                document.getElementById('up-to-date-section').classList.remove('hidden');
            }

            document.getElementById('current-version').textContent = data.current_version;
        })
        .catch(err => {
            document.getElementById('checking-section').classList.add('hidden');
            document.getElementById('check-result').classList.remove('hidden');
            document.getElementById('check-result').innerHTML = '<div class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"><?= __('Failed to check for updates. Error:') ?> ' + escapeHtml(err.message) + '</div>';
        });
}

function applyUpdate() {
    document.getElementById('update-section').classList.add('hidden');
    document.getElementById('progress-section').classList.remove('hidden');
    const applyBtn = document.getElementById('apply-btn');
    if (applyBtn) applyBtn.disabled = true;

    fetch((window.baseUrl || '') + '/updates/apply', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: '_csrf=<?= csrf_token() ?>' })
        .then(r => r.json())
        .then(data => {
            updateId = data.update_id;
            pollProgress();
        })
        .catch(err => {
            document.getElementById('progress-text').textContent = <?= json_encode(__('Error:'), JSON_HEX_APOS|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT) ?> + ' ' + err.message;
        });
}

function pollProgress() {
    if (!updateId) return;

    fetch((window.baseUrl || '') + '/updates/progress?update_id=' + updateId)
        .then(r => r.json())
        .then(data => {
            const totalSteps = 7;
            const doneSteps = data.steps.filter(s => s.status === 'done').length;
            const pct = Math.min(Math.round((doneSteps / totalSteps) * 100), 99);

            document.getElementById('progress-bar').style.width = pct + '%';

            data.steps.forEach((step, i) => {
                const item = document.querySelector('.step-item[data-step="' + i + '"]');
                if (!item) return;

                const icon = item.querySelector('.step-icon');
                const label = item.querySelector('.step-label');

                if (step.status === 'done') {
                    icon.className = 'step-icon w-5 h-5 rounded-full bg-green-500 border-2 border-green-500 flex items-center justify-center flex-shrink-0';
                    icon.innerHTML = '<svg class="w-3 h-3 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>';
                    label.className = 'step-label text-sm text-gray-500 line-through';
                } else if (step.status === 'in_progress') {
                    icon.className = 'step-icon w-5 h-5 rounded-full bg-blue-500 border-2 border-blue-500 flex items-center justify-center flex-shrink-0';
                    icon.innerHTML = '<svg class="w-3 h-3 text-white animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>';
                    label.className = 'step-label text-sm font-medium text-blue-700';
                    document.getElementById('progress-text').textContent = step.label;
                }
            });

            if (data.done) {
                document.getElementById('progress-bar').style.width = '100%';
                document.getElementById('progress-text').textContent = <?= json_encode(__('Complete!'), JSON_HEX_APOS|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;

                if (data.error) {
                    document.getElementById('error-output').classList.remove('hidden');
                    document.getElementById('error-text').textContent = data.error;
                }

                setTimeout(() => {
                    document.getElementById('complete-section').classList.remove('hidden');
                }, 500);

                if (pendingInv) clearInterval(pendingInv);
                return;
            }

            pendingInv = setTimeout(pollProgress, 1500);
        })
        .catch(err => {
            document.getElementById('progress-text').textContent = <?= json_encode(__('Error polling progress:'), JSON_HEX_APOS|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT) ?> + ' ' + err.message;
        });
}

let pendingInv = null;

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

function syncAutoUpdateDay() {
    const freq = document.getElementById('auto_update_frequency');
    const day = document.getElementById('auto_update_day');
    const wrap = document.getElementById('auto-update-day-wrap');
    if (!freq || !day || !wrap) return;
    const immediate = freq.value === 'immediately';
    day.disabled = immediate;
    wrap.classList.toggle('opacity-60', immediate);
}

const autoUpdateFreq = document.getElementById('auto_update_frequency');
if (autoUpdateFreq) {
    autoUpdateFreq.addEventListener('change', syncAutoUpdateDay);
    syncAutoUpdateDay();
}

checkForUpdates();
</script>
