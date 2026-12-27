<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;

class UpdateController
{
    private static function repoPath(): string
    {
        static $path = null;
        if ($path === null) {
            $path = escapeshellarg(dirname(__DIR__, 2));
        }
        return $path;
    }

    public static function safeBranch(string $branch): string
    {
        $branch = trim($branch);
        if ($branch === '' || !preg_match('/^[A-Za-z0-9._\/-]+$/', $branch) || str_contains($branch, '..')) {
            return 'master';
        }
        return $branch;
    }

    private static function resolveDevBranch(string $branch): string
    {
        $branch = self::safeBranch($branch);
        if ($branch === 'HEAD') {
            return 'master';
        }
        return $branch;
    }

    public static function quotedOriginRef(string $branch): string
    {
        return escapeshellarg('origin/' . self::safeBranch($branch));
    }

    public static function quotedRangeToOrigin(string $branch): string
    {
        return escapeshellarg('HEAD..origin/' . self::safeBranch($branch));
    }

    public const UPDATE_CHECK_TTL = 21600; // six hours

    /** Pure staleness test so the throttle can be unit tested. */
    public static function shouldCheckUpdates(string $last, int $now, int $ttl = self::UPDATE_CHECK_TTL): bool
    {
        if (trim($last) === '') {
            return true;
        }
        $timestamp = strtotime(trim($last) . ' UTC');
        return $timestamp === false || ($now - $timestamp) >= $ttl;
    }

    /**
     * Atomically claim the periodic update check. Only the request that moves
     * last_update_check forward performs the network call.
     */
    public static function claimUpdateCheck(int $now, int $ttl = self::UPDATE_CHECK_TTL): bool
    {
        $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_update_check'");
        $last = (string)($row['value'] ?? '');
        if (!self::shouldCheckUpdates($last, $now, $ttl)) {
            return false;
        }

        $stamp = gmdate('Y-m-d H:i:s', $now);
        $threshold = gmdate('Y-m-d H:i:s', $now - $ttl);
        $changed = Database::execute(
            "UPDATE settings SET `value` = ? WHERE `key` = 'last_update_check'
             AND (`value` = '' OR `value` < ?)",
            [$stamp, $threshold]
        );
        if ($changed > 0) {
            return true;
        }

        // Row may not exist yet on older installs.
        try {
            Database::execute(
                "INSERT IGNORE INTO settings (`key`, `value`) VALUES ('last_update_check', ?)",
                [$stamp]
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::warning('Could not claim update check: ' . $e->getMessage());
        }
        return true;
    }

    /** Persist a check result; shared by manual and periodic checks. */
    public static function persistCheckResult(array $result, ?string $checkedAt = null): void
    {
        $checked = $checkedAt ?? gmdate('Y-m-d H:i:s');
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('last_update_check', ?)
             ON DUPLICATE KEY UPDATE `value` = ?",
            [$checked, $checked]
        );
        if (isset($result['latest_version'])) {
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('latest_version', ?)
                 ON DUPLICATE KEY UPDATE `value` = ?",
                [$result['latest_version'], $result['latest_version']]
            );
        }
        if (array_key_exists('update_available', $result)) {
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('update_available', ?)
                 ON DUPLICATE KEY UPDATE `value` = ?",
                [$result['update_available'] ? '1' : '0', $result['update_available'] ? '1' : '0']
            );
        }
        if (isset($result['behind_count'])) {
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('behind_count', ?)
                 ON DUPLICATE KEY UPDATE `value` = ?",
                [(string)$result['behind_count'], (string)$result['behind_count']]
            );
        }
    }

    private static function updateRequiresRebuild(string $channel, string $devBranch = 'master', string $stableTag = ''): bool
    {
        $repo = self::repoPath();
        $git = 'git -c safe.directory=' . $repo . ' -C ' . $repo;
        $cmd = '';
        if ($channel === 'development') {
            $branch = self::resolveDevBranch($devBranch);
            $cmd = "{$git} diff --name-only HEAD.." . escapeshellarg('origin/' . $branch) . " 2>&1";
        } else {
            $tag = ltrim(trim($stableTag), "v \t\n\r\0\x0B");
            if ($tag === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $tag)) {
                return false;
            }
            // Make sure the target tag is available locally.
            exec("{$git} fetch --tags origin 2>&1", $fetchOut, $fetchCode);
            $tagArg = escapeshellarg('v' . $tag);
            exec("{$git} rev-parse --verify --quiet {$tagArg} 2>&1", $outV, $codeV);
            $ref = $codeV === 0 ? ('v' . $tag) : $tag;
            exec("{$git} rev-parse --verify --quiet " . escapeshellarg($ref) . " 2>&1", $outPlain, $codePlain);
            if ($codePlain !== 0) {
                return false;
            }
            $cmd = "{$git} diff --name-only HEAD.." . escapeshellarg($ref) . " 2>&1";
        }
        exec($cmd, $out, $code);
        if ($code !== 0) {
            return false;
        }
        foreach ($out as $line) {
            $path = trim((string)$line);
            if ($path === '') {
                continue;
            }
            if (
                $path === 'Dockerfile'
                || $path === 'docker-compose.yml'
                || preg_match('/^docker-compose\..+\.yml$/', $path)
                || str_starts_with($path, 'docker/php/')
                || str_starts_with($path, 'turtle-ha/')
                || str_starts_with($path, 'turtle-ha-dev/')
            ) {
                return true;
            }
        }
        return false;
    }

    /** Perform the actual channel check and persist the result. */
    public function refresh(): array
    {
        $channelRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_channel'");
        $channel = (string)($channelRow['value'] ?? 'stable');
        $currentVersion = current_app_version();

        $result = $channel === 'development'
            ? $this->checkDevChannel($currentVersion)
            : $this->checkStableChannel($currentVersion);

        self::persistCheckResult($result);

        $requiresRebuild = false;
        if (!empty($result['update_available'])) {
            $repo = self::repoPath();
            $git = 'git -c safe.directory=' . $repo . ' -C ' . $repo;
            if ($channel === 'development') {
                $devBranch = self::resolveDevBranch(trim((string)shell_exec("{$git} rev-parse --abbrev-ref HEAD 2>&1")) ?: 'master');
                $requiresRebuild = self::updateRequiresRebuild('development', $devBranch, '');
            } else {
                $tag = (string)($result['latest_version'] ?? '');
                $requiresRebuild = self::updateRequiresRebuild('stable', 'master', $tag);
            }
        }
        self::setSetting('update_requires_rebuild', $requiresRebuild ? '1' : '0');

        return $result;
    }

    public function check(): void
    {
        header('Content-Type: application/json');

        $csrf = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!verify_csrf($csrf)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid security token.']);
            return;
        }

        $channelRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_channel'");
        $channel = (string)($channelRow['value'] ?? 'stable');
        $currentVersion = current_app_version();

        $result = $this->refresh();

        // Opportunistic telemetry: admin is online + network is known-good.
        // Still gated to 1 ping/day and opt-out inside Telemetry::maybeSend().
        try {
            \App\Core\Telemetry::maybeSend();
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Telemetry hook (update check) failed: ' . $e->getMessage());
        }

        echo json_encode(array_merge([
            'current_version' => $currentVersion,
            'channel' => $channel,
            'last_check' => date('M j, Y g:i A'),
        ], $result));
    }

    private function checkStableChannel(string $currentVersion): array
    {
        $repo = 'jessica12ryan/Turtle';
        $url = "https://api.github.com/repos/{$repo}/releases/latest";

        $response = function_exists('httpGet') ? @httpGet($url, 10) : null;
        if ($response === null) {
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => "User-Agent: Turtle-App/1.0\r\nAccept: application/vnd.github.v3+json\r\n",
                    'timeout' => 10,
                ],
            ]);
            $response = @file_get_contents($url, false, $context);
        }

        if ($response === false) {
            \App\Core\Logger::error('checkStableChannel: GitHub API unreachable for ' . $url . ' - ' . (error_get_last()['message'] ?? 'unknown'));
            return ['error' => 'Could not reach GitHub API. Check container DNS (try docker exec turtle-app-1 getent hosts api.github.com).'];
        }

        $release = json_decode($response, true);

        if (!$release || !isset($release['tag_name'])) {
            return ['error' => 'Invalid response from GitHub.'];
        }

        $latestVersion = ltrim($release['tag_name'], 'v');
        $updateAvailable = version_compare($latestVersion, $currentVersion, '>');

        $body = $release['body'] ?? '';
        // Normalize raw commit lines (e.g. "2c9daf7 chore: ...") into markdown list items so marked renders them as <li> instead of a single collapsed paragraph
        if ($body !== '') {
            $body = self::normalizeReleaseBody($body);
        }

        return [
            'latest_version' => $latestVersion,
            'update_available' => $updateAvailable,
            'release_url' => $release['html_url'] ?? '',
            'release_body' => $body,
        ];
    }

    private static function normalizeReleaseBody(string $body): string
    {
        $body = str_replace("\r\n", "\n", $body);
        $lines = explode("\n", $body);
        foreach ($lines as &$line) {
            $trimmed = trim($line);
            if ($trimmed !== '' && preg_match('/^[0-9a-f]{7,40}\s+/', $trimmed) && !preg_match('/^[-*]\s/', $trimmed)) {
                $line = '- ' . $trimmed;
            }
        }
        unset($line);
        return implode("\n", $lines);
    }

    private function checkDevChannel(string $currentVersion): array
    {
        $repo = self::repoPath();
        $git = 'git -c safe.directory=' . $repo . ' -C ' . $repo;
        $branch = self::resolveDevBranch(trim((string)shell_exec("{$git} rev-parse --abbrev-ref HEAD 2>&1")) ?: 'master');
        $originRef = self::quotedOriginRef($branch);
        $rangeRef = self::quotedRangeToOrigin($branch);

        // Try git fetch first — works when container has outbound git access
        exec("{$git} fetch origin 2>&1", $fetchOutput, $fetchExitCode);

        if ($fetchExitCode !== 0) {
            $output = implode("\n", $fetchOutput);
            \App\Core\Logger::error("checkDevChannel: git fetch failed (exit {$fetchExitCode}): {$output}");
            // Fall back to GitHub API
            return $this->checkDevViaApi($currentVersion);
        }

        exec("{$git} rev-list --count {$rangeRef} 2>&1", $countOutput, $countExitCode);

        if ($countExitCode !== 0) {
            $countOut = implode("\n", $countOutput);
            \App\Core\Logger::error("checkDevChannel: git rev-list failed (exit {$countExitCode}): {$countOut}");
            return $this->checkDevViaApi($currentVersion);
        }

        $behindCount = (int)trim($countOutput[0] ?? '0');

        exec("{$git} rev-parse --short HEAD 2>&1", $hashOutput);
        $currentHash = trim($hashOutput[0] ?? $currentVersion);

        if ($behindCount > 0) {
            exec("{$git} rev-parse --short {$originRef} 2>&1", $remoteHashOutput);
            $remoteHash = trim($remoteHashOutput[0] ?? '');
            $originLabel = 'origin/' . $branch;
            return [
                'latest_version' => $remoteHash ?: $originLabel,
                'update_available' => true,
                'behind_count' => $behindCount,
                'release_body' => "{$behindCount} commit(s) behind {$originLabel}.",
            ];
        }

        return [
            'latest_version' => $currentHash,
            'update_available' => false,
            'behind_count' => 0,
            'release_body' => '',
        ];
    }

    private function checkDevViaApi(string $currentVersion): array
    {
        $repo = 'jessica12ryan/Turtle';

        // Get local HEAD via git (no network needed)
        exec('git -c safe.directory=' . self::repoPath() . ' -C ' . self::repoPath() . ' rev-parse --short HEAD 2>&1', $localHashOutput, $localExitCode);
        $localHash = $localExitCode === 0 ? trim($localHashOutput[0] ?? '') : '';

        // Fetch latest commit on master via GitHub API
        $url = "https://api.github.com/repos/{$repo}/commits/master";
        $response = function_exists('httpGet') ? @httpGet($url, 10) : null;
        if ($response === null) {
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => "User-Agent: Turtle-App/1.0\r\nAccept: application/vnd.github.v3+json\r\n",
                    'timeout' => 10,
                ],
            ]);
            $response = @file_get_contents($url, false, $context);
        }

        if ($response === false) {
            \App\Core\Logger::error('checkDevViaApi: GitHub API unreachable after git fetch failed for ' . $url . ' - ' . (error_get_last()['message'] ?? 'unknown'));
            return ['error' => 'Cannot reach GitHub. Check container network access (docker exec turtle-app-1 getent hosts api.github.com).', 'latest_version' => $currentVersion, 'update_available' => false];
        }

        $data = json_decode($response, true);
        if (!$data || !isset($data['sha'])) {
            \App\Core\Logger::error('checkDevViaApi: invalid GitHub API response');
            return ['error' => 'Invalid response from GitHub API.', 'latest_version' => $currentVersion, 'update_available' => false];
        }

        $remoteHash = $data['sha'];
        $remoteShort = substr($remoteHash, 0, 7);
        $commitMsg = $data['commit']['message'] ?? '';
        $commitUrl = $data['html_url'] ?? '';

        $localRef = $localHash !== '' ? $localHash : $currentVersion;
        $updateAvailable = $localRef !== $remoteShort;
        return [
            'latest_version' => $remoteShort,
            'update_available' => $updateAvailable,
            'behind_count' => $updateAvailable ? 1 : 0,
            'release_body' => $updateAvailable ? "Update available: {$commitMsg}" : '',
        ];
    }

    public static function activeUpdateMeta(): array
    {
        $keys = ['active_update_id', 'active_update_pid', 'active_update_started_at', 'active_update_source'];
        $meta = [];
        foreach ($keys as $key) {
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = ?", [$key]);
            $meta[$key] = (string)($row['value'] ?? '');
        }
        return $meta;
    }

    public static function isUpdateRunning(?array $meta = null): bool
    {
        $meta = $meta ?? self::activeUpdateMeta();
        $id = (string)($meta['active_update_id'] ?? '');
        if ($id === '' || !preg_match('/^[a-f0-9]{16}$/', $id)) {
            return false;
        }
        $logFile = sys_get_temp_dir() . "/turtle_update_{$id}.log";
        $pidFile = $logFile . '.pid';
        if (!file_exists($pidFile)) {
            // If no pid file but log exists and not marked complete, be conservative only when recent? treat as not running.
            return false;
        }
        $pid = (int)@file_get_contents($pidFile);
        if ($pid <= 0) {
            return false;
        }
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }
        return file_exists("/proc/{$pid}");
    }

    private static function setSetting(string $key, string $value): void
    {
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?",
            [$key, $value, $value]
        );
    }

    private static function clearActiveUpdate(string $updateId = ''): void
    {
        $meta = self::activeUpdateMeta();
        $activeId = (string)($meta['active_update_id'] ?? '');
        if ($updateId !== '' && $activeId !== '' && $activeId !== $updateId) {
            return;
        }
        foreach (['active_update_id', 'active_update_pid', 'active_update_started_at', 'active_update_source'] as $key) {
            self::setSetting($key, '');
        }
    }

    public static function recordAutoUpdateAttempt(string $result): void
    {
        self::setSetting('auto_update_last_attempt_at', gmdate('Y-m-d H:i:s'));
        self::setSetting('auto_update_last_result', $result);
    }

    public static function startBackgroundUpdate(string $source = 'manual'): array
    {
        if (is_home_assistant_addon()) {
            return ['error' => 'Updates are managed by Home Assistant. Use the Home Assistant add-on update UI to install updates.'];
        }

        $lockHandle = @fopen(sys_get_temp_dir() . '/turtle_update_start.lock', 'c');
        if ($lockHandle === false || !@flock($lockHandle, LOCK_EX)) {
            if (is_resource($lockHandle)) {
                @fclose($lockHandle);
            }
            return ['error' => 'Could not acquire update lock. Please try again.'];
        }

        $updateId = '';
        try {
            $meta = self::activeUpdateMeta();
            $activeId = (string)($meta['active_update_id'] ?? '');
            if (self::isUpdateRunning($meta)) {
                return ['error' => 'An update is already in progress.', 'update_id' => $activeId];
            }
            if ($activeId !== '') {
                // Finalize stale previous update before starting a new one.
                self::progressForUpdateId($activeId);
            }

            $updateId = bin2hex(random_bytes(8));
            $logFile = sys_get_temp_dir() . "/turtle_update_{$updateId}.log";
            $backupFile = sys_get_temp_dir() . "/turtle_update_{$updateId}_backup.tar.gz";

            $repo = self::repoPath();
            $git = 'git -c safe.directory=' . $repo;
            $cd = 'cd ' . $repo;

            $channelRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_channel'");
            $channel = (string)($channelRow['value'] ?? 'stable');
            if (!in_array($channel, ['stable', 'development'], true)) {
                $channel = 'stable';
            }

            $currentBranch = self::safeBranch(trim((string)shell_exec("{$git} -C {$repo} rev-parse --abbrev-ref HEAD 2>&1")) ?: 'master');
            $targetLabel = $currentBranch;
            $targetVersion = 'unknown';
            $fetchCmd = "{$cd} && {$git} fetch origin 2>&1";
            $checkCmd = "{$cd} && {$git} log " . self::quotedRangeToOrigin($currentBranch) . " --oneline 2>&1";
            $pullCmd = "{$cd} && {$git} pull --ff-only origin " . escapeshellarg($currentBranch) . " 2>&1";

            if ($channel === 'development') {
                $devBranch = self::resolveDevBranch($currentBranch);
                $targetLabel = 'origin/' . $devBranch;
                $targetVersion = $devBranch;
                $fetchCmd = "{$cd} && {$git} fetch origin " . escapeshellarg($devBranch) . " 2>&1";
                $checkCmd = "{$cd} && {$git} log " . escapeshellarg('HEAD..origin/' . $devBranch) . " --oneline 2>&1";
                $pullCmd = "{$cd} && {$git} pull --ff-only origin " . escapeshellarg($devBranch) . " 2>&1";
            } else {
                $latestRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'latest_version'");
                $targetVersion = trim((string)($latestRow['value'] ?? ''));
                if ($targetVersion === '' || $targetVersion === '0.0.0') {
                    $latest = self::getLatestVersion('stable');
                    if (is_string($latest) && trim($latest) !== '') {
                        $targetVersion = trim($latest);
                    }
                }
                $targetVersion = ltrim($targetVersion, "v \t\n\r\0\x0B");
                if ($targetVersion === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $targetVersion)) {
                    return ['error' => 'No stable update target was found. Check for updates and try again.'];
                }
                $targetLabel = 'v' . $targetVersion;
                $tagArg = escapeshellarg('v' . $targetVersion);
                $tagArgPlain = escapeshellarg($targetVersion);
                $fetchCmd = "{$cd} && {$git} fetch --tags origin 2>&1";
                $checkCmd = "{$cd} && ( {$git} log --oneline HEAD..{$tagArg} 2>&1 || {$git} log --oneline HEAD..{$tagArgPlain} 2>&1 )";
                // Stable channel: move to the latest release tag (fails safely on local changes).
                $pullCmd = "{$cd} && ( {$git} checkout {$tagArg} 2>&1 || {$git} checkout {$tagArgPlain} 2>&1 )";
            }

            $steps = [
                // Snapshot everything that is not managed by git before touching
                // the working tree. Uploads are preserved separately and excluded
                // from the archive to keep it small.
                'Backing up current files...' => "tar -czf {$backupFile} -C {$repo} --exclude='./.git' --exclude='./storage/uploads' --exclude='./www/assets/uploads/logo' . 2>&1 && echo \"Backup: {$backupFile}\"",
                'Fixing permissions...' => "chmod 755 {$repo} 2>&1 || echo 'WARNING: chmod repo failed (check ownership, continuing)' >&2; chmod -R 775 {$repo}/storage {$repo}/.git {$repo}/www/assets/uploads 2>&1 || echo 'WARNING: chmod storage/.git failed (check ownership, continuing)' >&2; if command -v sudo >/dev/null 2>&1; then sudo chmod -R 775 {$repo}/storage {$repo}/.git 2>&1 || echo 'sudo chmod failed, continuing without sudo' >&2; fi; true",
                'Ensuring storage directories...' => "{$cd} && mkdir -p storage/uploads/property_photos storage/uploads/leases storage/uploads/application_photos storage/framework storage/logs www/assets/uploads/logo 2>&1",
                'Fetching latest code...' => $fetchCmd,
                'Checking for changes...' => $checkCmd,
                // No reset/clean: untracked or locally modified files are never
                // silently deleted. A fast-forward-only pull / checkout fails safely if the
                // working tree has local changes, and the backup above can be used
                // to recover.
                'Pulling updates...' => $pullCmd,
                'Running migrations...' => "{$cd} && bash database/migrate.sh 2>&1",
                'Restarting services...' => "{$cd} && php -r 'opcache_reset();' 2>&1; apachectl graceful 2>&1 || httpd -k graceful 2>&1 || true",
            ];

            $script = '#!/bin/bash' . "\n";
            $script .= "export HOME=/tmp\n";
            foreach ($steps as $label => $cmd) {
                $script .= "echo '[TURTLE_STEP] {$label}'\n";
                $script .= "{$cmd}\n";
                $script .= "EXITCODE=\$?\n";
                $script .= "echo \"[TURTLE_EXIT: \${EXITCODE}]\"\n";
                $script .= "echo '[TURTLE_DONE]'\n";
            }
            $script .= "echo '[TURTLE_COMPLETE]'\n";

            $scriptFile = sys_get_temp_dir() . "/turtle_update_{$updateId}.sh";
            file_put_contents($scriptFile, $script);
            chmod($scriptFile, 0755);

            $escapedLogFile = escapeshellarg($logFile);
            $escapedScript = escapeshellarg($scriptFile);

            // Durable post-update telemetry: the progress-poll resend below is a
            // single-shot window, so flag the ping now. The next request after the
            // update sends once with the new version even if the tab was closed.
            // Fail-silent by contract — never blocks the update itself.
            try {
                \App\Core\Telemetry::flagPostUpdatePing();
            } catch (\Throwable $e) {
                \App\Core\Logger::error('Telemetry flag (pre-update) failed: ' . $e->getMessage());
            }

            // Claim the update before launching so concurrent requests cannot start a second updater.
            self::setSetting('active_update_id', $updateId);
            self::setSetting('active_update_pid', '0');
            self::setSetting('active_update_started_at', gmdate('Y-m-d H:i:s'));
            self::setSetting('active_update_source', $source);
            Database::execute("UPDATE settings SET `value` = '0' WHERE `key` = 'update_available'");

            exec("nohup {$escapedScript} > {$escapedLogFile} 2>&1 & echo $!", $pidOutput);

            $pid = (int)($pidOutput[0] ?? 0);
            if ($pid <= 0) {
                @unlink($logFile . '.pid');
                @unlink($scriptFile);
                @unlink($logFile);
                self::clearActiveUpdate($updateId);
                return ['error' => 'Failed to start the update process.'];
            }

            file_put_contents($logFile . '.pid', (string)$pid);
            self::setSetting('active_update_pid', (string)$pid);

            log_activity('update.applied', "Update started ({$source}, {$channel}) target {$targetLabel} (PID: {$pid})");

            return [
                'update_id' => $updateId,
                'pid' => $pid,
            ];
        } catch (\Throwable $e) {
            if ($updateId !== '') {
                self::clearActiveUpdate($updateId);
            }
            \App\Core\Logger::error('Update start failed: ' . $e->getMessage());
            return ['error' => 'Failed to start update. Check server logs for details.'];
        } finally {
            @flock($lockHandle, LOCK_UN);
            @fclose($lockHandle);
        }
    }

    public function apply(): void
    {
        header('Content-Type: application/json');

        $csrf = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!verify_csrf($csrf)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid security token. Refresh the page and try again.']);
            return;
        }

        $result = self::startBackgroundUpdate('manual');
        if (isset($result['error'])) {
            http_response_code(409);
            echo json_encode($result);
            return;
        }

        echo json_encode($result);
    }

    private static function maybeWriteRebuildTrigger(string $updateId): void
    {
        try {
            if (is_home_assistant_addon()) {
                return;
            }
            if ((string)getenv('TURTLE_E2E_NO_RATE_LIMIT') === '1') {
                return;
            }
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_requires_rebuild'");
            if (($row['value'] ?? '0') !== '1') {
                return;
            }

            $channelRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_channel'");
            $channel = (string)($channelRow['value'] ?? 'stable');
            $payload = [
                'requested_at' => gmdate('c'),
                'update_id' => $updateId,
                'channel' => $channel,
                'reason' => 'update_requires_rebuild',
            ];

            $storageDir = dirname(__DIR__, 2) . '/storage';
            if (!is_dir($storageDir)) {
                @mkdir($storageDir, 0775, true);
            }
            $target = $storageDir . '/rebuild.request';
            $tmp = $target . '.tmp';
            $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            if ($json === false) {
                return;
            }
            if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
                \App\Core\Logger::warning('Could not write rebuild trigger file: ' . $tmp);
                return;
            }
            @chmod($tmp, 0666);
            if (!@rename($tmp, $target)) {
                @unlink($tmp);
                \App\Core\Logger::warning('Could not move rebuild trigger file into place: ' . $target);
                return;
            }
            @chmod($target, 0666);
            @file_put_contents($storageDir . '/logs/update-rebuild.log', '[' . gmdate('c') . "] rebuild requested (update {$updateId}, channel {$channel})\n", FILE_APPEND | LOCK_EX);
            @chmod($storageDir . '/logs/update-rebuild.log', 0666);
            \App\Core\Logger::info('Docker rebuild trigger requested after successful update.');
        } catch (\Throwable $e) {
            \App\Core\Logger::warning('Failed to schedule rebuild trigger: ' . $e->getMessage());
        }
    }

    public static function progressForUpdateId(string $updateId): array
    {
        if (!$updateId || !preg_match('/^[a-f0-9]{16}$/', $updateId)) {
            return ['error' => 'Invalid update ID.', '_status' => 400];
        }

        $logFile = sys_get_temp_dir() . "/turtle_update_{$updateId}.log";
        $pidFile = $logFile . '.pid';
        $scriptFile = sys_get_temp_dir() . "/turtle_update_{$updateId}.sh";

        $done = false;
        if (file_exists($pidFile)) {
            $pid = (int)file_get_contents($pidFile);
            if ($pid <= 0) {
                $done = true;
            } elseif (function_exists('posix_kill')) {
                // Signal 0 checks whether the process is still alive without killing it.
                $done = !@posix_kill($pid, 0);
            } else {
                $done = !file_exists("/proc/{$pid}");
            }
        } else {
            $done = true;
        }

        if (!file_exists($logFile)) {
            if ($done) {
                self::clearActiveUpdate($updateId);
            }
            return ['steps' => [], 'done' => $done, 'current_step' => '', 'error' => 'No log file found.'];
        }

        $log = (string)file_get_contents($logFile);
        $lines = explode("\n", trim($log));

        $steps = [];
        $currentStep = '';
        $currentOutput = '';
        $error = '';
        $sawComplete = false;
        $hadError = false;

        foreach ($lines as $line) {
            if (str_starts_with($line, '[TURTLE_STEP]')) {
                $currentStep = trim(substr($line, strlen('[TURTLE_STEP]')));
                $currentOutput = '';
                $steps[] = ['label' => $currentStep, 'status' => 'in_progress'];
            } elseif (str_starts_with($line, '[TURTLE_EXIT:')) {
                $exitCode = (int)trim(substr($line, strlen('[TURTLE_EXIT:'), -1));
                if ($exitCode !== 0) {
                    $hadError = true;
                    \App\Core\Logger::error("Update step failed: {$currentStep} (exit code {$exitCode})");
                    $error = __('An update step failed. Check server logs for details.');
                }
            } elseif (str_starts_with($line, '[TURTLE_DONE]')) {
                if (!empty($steps)) {
                    $steps[count($steps) - 1]['status'] = 'done';
                }
            } elseif (str_starts_with($line, '[TURTLE_COMPLETE]')) {
                $sawComplete = true;
                $done = true;
            } else {
                $currentOutput .= $line . "\n";
            }
        }

        if ($done) {
            // Only persist version on a clean, completed run. Failed/no-op runs must not
            // make the UI look up-to-date.
            if ($sawComplete && !$hadError && trim($error) === '') {
                $version = trim((string)(shell_exec('git -c safe.directory=' . self::repoPath() . ' -C ' . self::repoPath() . ' describe --tags 2>/dev/null') ?? ''));
                if ($version !== '') {
                    $version = ltrim($version, 'v');
                    Database::execute("UPDATE settings SET `value` = ? WHERE `key` = 'app_version'", [$version]);
                }

                // Clean update completed: resend telemetry once so the new version/
                // commit is reported immediately (bypasses the 24h gate, still
                // respects opt-out; fail-silent). Files are unlinked below, so a
                // later poll/finalizer can never resend.
                if (file_exists($scriptFile) || file_exists($pidFile)) {
                    try {
                        \App\Core\Telemetry::maybeSend(true);
                    } catch (\Throwable $e) {
                        \App\Core\Logger::error('Telemetry hook (post-update) failed: ' . $e->getMessage());
                    }
                }

                self::maybeWriteRebuildTrigger($updateId);
                self::setSetting('update_requires_rebuild', '0');
            }

            @unlink($logFile);
            @unlink($pidFile);
            @unlink($scriptFile);
            self::clearActiveUpdate($updateId);
        }

        return [
            'steps' => $steps,
            'done' => $done,
            'current_step' => $currentStep,
            'error' => trim($error),
        ];
    }

    public static function finalizeActiveUpdateIfComplete(): void
    {
        $meta = self::activeUpdateMeta();
        $id = (string)($meta['active_update_id'] ?? '');
        if ($id === '' || !preg_match('/^[a-f0-9]{16}$/', $id)) {
            return;
        }
        // progressForUpdateId() performs finalization/cleanup when the process is done.
        self::progressForUpdateId($id);
    }

    public function progress(): void
    {
        header('Content-Type: application/json');

        $updateId = $_GET['update_id'] ?? '';
        $result = self::progressForUpdateId((string)$updateId);
        $status = (int)($result['_status'] ?? 0);
        unset($result['_status']);
        if ($status > 0) {
            http_response_code($status);
        }
        echo json_encode($result);
    }

    public static function getLatestVersion(?string $channel = null): ?string
    {
        if ($channel === null) {
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_channel'");
            $channel = $row['value'] ?? 'stable';
        }

        if ($channel === 'development') {
            $repo = self::repoPath();
            $git = 'git -c safe.directory=' . $repo . ' -C ' . $repo;
            $branch = self::resolveDevBranch(trim((string)shell_exec("{$git} rev-parse --abbrev-ref HEAD 2>&1")) ?: 'master');
            $originRef = self::quotedOriginRef($branch);
            $rangeRef = self::quotedRangeToOrigin($branch);
            exec("{$git} fetch origin 2>&1", $fetchOutput, $fetchExitCode);
            if ($fetchExitCode !== 0) {
                return null;
            }

            exec("{$git} rev-list --count {$rangeRef} 2>&1", $countOutput, $countExitCode);
            if ($countExitCode !== 0) {
                return null;
            }

            $behindCount = (int)trim($countOutput[0] ?? '0');
            if ($behindCount <= 0) {
                return null;
            }

            exec("{$git} rev-parse --short {$originRef} 2>&1", $hashOutput);
            return trim($hashOutput[0] ?? '');
        }

        try {
            $repo = 'jessica12ryan/Turtle';
            $url = "https://api.github.com/repos/{$repo}/releases/latest";

            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => "User-Agent: Turtle-App/1.0\r\nAccept: application/vnd.github.v3+json\r\n",
                    'timeout' => 5,
                ],
            ]);

            $response = @file_get_contents($url, false, $context);
            if ($response === false) {
                return null;
            }

            $release = json_decode($response, true);
            return isset($release['tag_name']) ? ltrim($release['tag_name'], 'v') : null;
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Update check failed: ' . $e->getMessage());
            return null;
        }
    }
}
