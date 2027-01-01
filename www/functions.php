<?php

function log_activity(string $action, string $description = ''): void
{
    try {
        $user = \App\Core\Auth::instance()->user();
        // Events triggered without a session (public forms, mail sent by cron, etc.)
        // are attributed to "System" with a null user_id.
        $userId = $user['id'] ?? null;
        $userName = $user['name'] ?? 'System';
        \App\Core\Database::execute(
            "INSERT INTO activity_logs (user_id, user_name, action, description, ip_address, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
            [$userId, $userName, $action, $description, $_SERVER['REMOTE_ADDR'] ?? '']
        );
    } catch (\Throwable $e) {
        \App\Core\Logger::error('Failed to log activity: ' . $e->getMessage());
    }
}

function __(string $text, array $replace = []): string
{
    static $translations = [];
    $lang = current_language();
    if (!isset($translations[$lang])) {
        $path = base_path("www/lang/{$lang}.php");
        $translations[$lang] = file_exists($path) ? require $path : [];
    }
    $translated = $translations[$lang][$text] ?? $text;
    return $replace ? strtr($translated, $replace) : $translated;
}

/**
 * Read a setting with a request-scoped cache only.
 *
 * Values are never stored in $_SESSION: that duplicated identical settings
 * into every anonymous visitor's session and kept them stale for up to five
 * minutes after an admin changed them. The $ttl argument is kept for callers
 * that pass it, but the cache now lives for a single request only.
 */
function getCachedSetting(string $key, int $ttl = 300): ?string
{
    if (!isset($GLOBALS['turtle_setting_cache']) || !is_array($GLOBALS['turtle_setting_cache'])) {
        $GLOBALS['turtle_setting_cache'] = [];
    }
    if (array_key_exists($key, $GLOBALS['turtle_setting_cache'])) {
        return $GLOBALS['turtle_setting_cache'][$key];
    }

    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = ?", [$key]);
        $value = ($row && array_key_exists('value', $row) && $row['value'] !== null)
            ? (string)$row['value']
            : null;
    } catch (\Throwable $e) {
        $value = null;
    }

    $GLOBALS['turtle_setting_cache'][$key] = $value;
    return $value;
}

/** Whether an active admin or landlord exists — shared by boot and setup guards. */
function setup_is_complete(): bool
{
    try {
        return (bool) \App\Core\Database::fetch(
            "SELECT id FROM users WHERE role IN ('admin','landlord') AND archived_at IS NULL LIMIT 1"
        );
    } catch (\Throwable $e) {
        return false;
    }
}

/** True when running as a Home Assistant add-on (updates are managed by HA). */
function is_home_assistant_addon(): bool
{
    if (getenv('SUPERVISOR_TOKEN') !== false || getenv('HASSIO_TOKEN') !== false) {
        return true;
    }
    return is_file('/data/options.json');
}

/** True only for a fresh install with no active accounts (safe for /setup/restore). */
function setup_is_fresh(): bool
{
    try {
        return \App\Core\Database::fetch("SELECT id FROM users WHERE archived_at IS NULL LIMIT 1") === null;
    } catch (\Throwable $e) {
        return false;
    }
}

/** Drop cached settings, optionally just one key (useful after a settings write). */
function clearSettingCache(?string $key = null): void
{
    if ($key === null) {
        unset($GLOBALS['turtle_setting_cache']);
        return;
    }
    unset($GLOBALS['turtle_setting_cache'][$key]);
}

function current_language(): string
{
    $sessionLang = $_SESSION['_language'] ?? null;
    if ($sessionLang && in_array($sessionLang, ['en', 'fr', 'es'])) {
        return $sessionLang;
    }
    try {
        $userId = $_SESSION['user_id'] ?? null;
        if ($userId) {
            $userLang = \App\Core\Database::fetch("SELECT language FROM users WHERE id = ?", [$userId]);
            if ($userLang && !empty($userLang['language']) && in_array($userLang['language'], ['en', 'fr', 'es'])) {
                $_SESSION['_language'] = $userLang['language'];
                return $userLang['language'];
            }
        }
        $langVal = getCachedSetting('default_language', 300);
        if ($langVal && in_array($langVal, ['en', 'fr', 'es'])) {
            return $langVal;
        }
    } catch (\Throwable $e) {
    }
    return 'en';
}

function languages(): array
{
    return [
        'en' => 'English',
        'fr' => 'Français',
        'es' => 'Español',
    ];
}

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Render a property's saved advertisement template for the public listings
 * page. The template and all substituted values are escaped before they are
 * combined, so manager-entered copy can never inject markup.
 */
function render_ad_description(array $property): string
{
    $template = trim((string) ($property['ad_description'] ?? ''));
    if ($template === '') {
        return '';
    }
    $values = [
        '{{name}}' => h($property['name'] ?? ''),
        '{{address}}' => h($property['address'] ?? ''),
        '{{city}}' => h($property['city'] ?? ''),
        '{{province}}' => h($property['province'] ?? ''),
        '{{rent}}' => !empty($property['rent_amount']) ? h(number_format((float) $property['rent_amount'], 2)) : '',
        '{{heating}}' => h($property['heating_type'] ?? ''),
        '{{deposit}}' => !empty($property['security_deposit']) ? h(number_format((float) $property['security_deposit'], 2)) : '',
    ];
    return nl2br(strtr(h($template), $values), false);
}

function sanitize_filename(string $name): string
{
    // Strip path traversal, null bytes, control chars, and header-unsafe quotes.
    $name = str_replace(["\r", "\n", "\0", '"', "'", '\\'], '', $name);
    $name = str_replace(['/', ':'], '', $name);
    // Remove .. sequences and control characters
    $name = str_replace('..', '', $name);
    $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name);
    // Limit length and trim
    $name = trim($name);
    if (strlen($name) > 255) {
        $name = substr($name, 0, 255);
    }
    return $name;
}

/**
 * Resolve a stored file path to a real file within an allowed base directory.
 * Returns null when the path is missing, escapes the base, or is not a file.
 */
function resolve_secure_path(string $path, string $allowedBase): ?string
{
    $fullPath = str_starts_with($path, '/') ? $path : base_path(ltrim($path, '/'));
    $realBase = realpath($allowedBase);
    $realFull = realpath($fullPath);
    if ($realBase === false || $realFull === false || !is_file($realFull)) {
        return null;
    }
    $realBase = rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($realFull, $realBase)) {
        return null;
    }
    return $realFull;
}

/**
 * Whether the last update check reported an update. Used instead of comparing
 * app_version (a tag) with latest_version (a commit hash on the dev channel).
 */
function has_available_update(array $settings): bool
{
    return (string)($settings['update_available'] ?? '0') === '1';
}

/** Per-request CSP nonce, set by the front controller. */
function csp_nonce(): string
{
    return (string)($GLOBALS['turtle_csp_nonce'] ?? '');
}

/** Backups must never carry .env: it contains APP_KEY and DB/mail secrets. */
function backup_archive_contains_env(\ZipArchive $zip): bool
{
    return $zip->locateName('.env') !== false;
}

/**
 * Preflight validation for .turtle backup archives before extraction/read.
 * Returns an error message on failure, or null when the archive looks safe.
 */
function backup_archive_validate(\ZipArchive $zip): ?string
{
    $maxEntries = 5000;
    $maxTotalUncompressed = 512 * 1024 * 1024;
    $maxSingleFile = 256 * 1024 * 1024;
    $maxDatabaseSql = 128 * 1024 * 1024;

    if ($zip->numFiles < 1) {
        return __('Invalid backup file: archive is empty.');
    }
    if ($zip->numFiles > $maxEntries) {
        return __('Invalid backup file: too many entries.');
    }

    $total = 0;
    $hasDatabaseSql = false;

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->getNameIndex($i);
        if ($entry === false) {
            return __('Invalid backup file: unreadable archive entry.');
        }

        $normalized = trim(str_replace('\\', '/', $entry));
        if ($normalized === '' || str_starts_with($normalized, '/') || preg_match('/^[A-Za-z]:\//', $normalized) === 1) {
            return __('Invalid backup file: absolute path entry detected.');
        }
        foreach (explode('/', $normalized) as $part) {
            if ($part === '..') {
                return __('Invalid backup file: path traversal entry detected.');
            }
        }

        $stat = $zip->statIndex($i);
        if ($stat === false) {
            return __('Invalid backup file: unreadable archive metadata.');
        }
        $size = (int)$stat['size'];
        if ($size < 0 || $size > $maxSingleFile) {
            return __('Invalid backup file: an entry exceeds the size limit.');
        }
        $total += $size;
        if ($total > $maxTotalUncompressed) {
            return __('Invalid backup file: archive exceeds the size limit.');
        }

        $opsys = 0;
        $attr = 0;
        if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
            $isUnix = defined('ZipArchive::OPS_UNIX') ? $opsys === \ZipArchive::OPS_UNIX : $opsys === 3;
            $mode = ($attr >> 16) & 0xF000;
            $isSymlink = $isUnix && $mode === 0xA000;
            $isSpecial = $isUnix && in_array($mode, [0x1000, 0x2000, 0x6000, 0xC000], true);
            if ($isSymlink || $isSpecial) {
                return __('Invalid backup file: links and special files are not allowed.');
            }
        }

        if ($normalized === 'database.sql') {
            $hasDatabaseSql = true;
            if ($size > $maxDatabaseSql) {
                return __('Invalid backup file: database.sql exceeds the size limit.');
            }
        }

        if ($normalized === '.env' || str_ends_with($normalized, '/.env')) {
            return __('Invalid backup file: archives must not contain .env.');
        }
    }

    if (!$hasDatabaseSql) {
        return __('Invalid backup file: database.sql not found.');
    }

    return null;
}

/** Validate a restored upload file path stays inside an expected base directory. */
function backup_restore_target_is_safe(string $baseDir, string $relativePath): bool
{
    $relativePath = str_replace('\\', '/', trim($relativePath));
    if ($relativePath === '' || str_starts_with($relativePath, '/') || preg_match('/^[A-Za-z]:\//', $relativePath) === 1) {
        return false;
    }
    $parts = [];
    foreach (explode('/', $relativePath) as $part) {
        if ($part === '' || $part === '.') {
            continue;
        }
        if ($part === '..') {
            return false;
        }
        $parts[] = $part;
    }
    if ($parts === []) {
        return false;
    }

    $baseReal = realpath($baseDir);
    if ($baseReal === false) {
        return false;
    }
    $baseReal = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    $current = $baseReal;
    $dirParts = array_slice($parts, 0, -1);
    foreach ($dirParts as $part) {
        $next = $current . $part;
        if (is_link($next)) {
            return false;
        }
        if (is_dir($next)) {
            $resolved = realpath($next);
            if ($resolved === false) {
                return false;
            }
            $current = rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if (!str_starts_with($current, $baseReal)) {
                return false;
            }
        } else {
            // Directory will be created during restore; logical path is safe because '..' was rejected.
            $current = $current . $part . DIRECTORY_SEPARATOR;
        }
    }

    $target = $current . end($parts);
    if (is_link($target)) {
        return false;
    }
    if (file_exists($target)) {
        $resolved = realpath($target);
        if ($resolved === false || !str_starts_with($resolved, $baseReal)) {
            return false;
        }
    }
    return str_starts_with($target, $baseReal);
}

function rrmdir_recursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path) && !is_link($path)) {
            rrmdir_recursive($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

/**
 * Restore uploaded files from an extracted backup directory.
 * Returns the number of skipped/failed files.
 */
function restore_backup_upload_files(string $tmpDir): int
{
    $uploadMappings = [
        'uploads/logo' => 'www/assets/uploads/logo',
        'uploads/property_photos' => 'storage/uploads/property_photos',
        'uploads/leases' => 'storage/uploads/leases',
        'uploads/application_photos' => 'storage/uploads/application_photos',
        'uploads/ticket_files' => 'storage/uploads/ticket_files',
    ];
    $uploadPolicies = [
        'www/assets/uploads/logo' => [
            'exts' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            'mimes' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        ],
        'storage/uploads/property_photos' => [
            'exts' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif'],
            'mimes' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'],
        ],
        'storage/uploads/application_photos' => [
            'exts' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'pdf'],
            'mimes' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence', 'application/pdf'],
        ],
        'storage/uploads/leases' => [
            'exts' => ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif'],
            'mimes' => ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'],
        ],
        'storage/uploads/ticket_files' => [
            'exts' => ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'txt', 'heic', 'heif'],
            'mimes' => ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain', 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'],
        ],
    ];
    $skippedUploads = 0;

    foreach ($uploadMappings as $srcRel => $destRel) {
        $srcDir = "{$tmpDir}/{$srcRel}";
        if (!is_dir($srcDir)) {
            continue;
        }

        $destBase = base_path($destRel);
        if (!is_dir($destBase)) {
            mkdir($destBase, 0755, true);
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($srcDir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if ($file->isLink() || !$file->isFile()) {
                continue;
            }
            $relativePath = substr($file->getPathname(), strlen($srcDir) + 1);
            $relativePath = str_replace('\\', '/', $relativePath);
            $basename = basename($relativePath);
            if ($basename === '' || str_starts_with($basename, '.')) {
                continue;
            }
            if (!backup_restore_target_is_safe($destBase, $relativePath)) {
                $skippedUploads++;
                \App\Core\Logger::warning('Restore skipped upload (unsafe path): ' . $destRel . '/' . $relativePath);
                continue;
            }

            $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
            $policy = $uploadPolicies[$destRel];
            if (!in_array($ext, $policy['exts'], true)) {
                $skippedUploads++;
                \App\Core\Logger::warning('Restore skipped upload (disallowed extension): ' . $destRel . '/' . $relativePath);
                continue;
            }
            $mime = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname())));
            if (!in_array($mime, $policy['mimes'], true)) {
                $skippedUploads++;
                \App\Core\Logger::warning('Restore skipped upload (disallowed MIME): ' . $destRel . '/' . $relativePath . ' [' . $mime . ']');
                continue;
            }

            $target = $destBase . '/' . $relativePath;
            $targetDir = dirname($target);
            $destBaseReal = realpath($destBase);
            $targetDirReal = realpath($targetDir);
            if ($destBaseReal === false) {
                $skippedUploads++;
                continue;
            }
            if ($targetDirReal === false) {
                if (!mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                    $skippedUploads++;
                    continue;
                }
                $targetDirReal = realpath($targetDir);
            }
            if ($targetDirReal === false) {
                $skippedUploads++;
                continue;
            }
            $destBaseReal = rtrim($destBaseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            $targetDirReal = rtrim($targetDirReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if (!str_starts_with($targetDirReal, $destBaseReal)) {
                $skippedUploads++;
                continue;
            }

            if (!copy($file->getPathname(), $targetDirReal . basename($target))) {
                $skippedUploads++;
                \App\Core\Logger::warning('Restore failed to copy upload: ' . $destRel . '/' . $relativePath);
            }
        }
    }

    return $skippedUploads;
}

/** MIME types the app accepts for image uploads. HEIC/HEIF are converted to JPEG. */
function image_upload_mimes(): array
{
    return [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
    ];
}

function is_heic_mime(string $mime): bool
{
    return in_array(strtolower($mime), ['image/heic', 'image/heif'], true);
}

/**
 * Validate an uploaded image and convert HEIC/HEIF to JPEG.
 *
 * @return array{tmp_name:string,mime:string,ext:string,converted:bool}|null
 */
function prepare_image_upload(array $file): ?array
{
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_file($tmp)) {
        return null;
    }
    $mime = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($tmp)));
    $map = image_upload_mimes();
    if (!isset($map[$mime])) {
        return null;
    }
    if (!is_heic_mime($mime)) {
        return ['tmp_name' => $tmp, 'mime' => $mime, 'ext' => $map[$mime], 'converted' => false];
    }

    $converter = trim((string)(@shell_exec('command -v heif-convert 2>/dev/null') ?? ''));
    if ($converter === '') {
        \App\Core\Logger::error('HEIC upload rejected: heif-convert is not installed.');
        return null;
    }
    $destination = tempnam(sys_get_temp_dir(), 'turtle_heic_');
    if ($destination === false) {
        return null;
    }
    unlink($destination);
    $destination .= '.jpg';
    exec(escapeshellarg($converter) . ' ' . escapeshellarg($tmp) . ' ' . escapeshellarg($destination) . ' 2>&1', $output, $exitCode);
    if ($exitCode !== 0 || !is_file($destination) || filesize($destination) === 0) {
        @unlink($destination);
        \App\Core\Logger::error('HEIC to JPEG conversion failed: ' . implode(' ', $output));
        return null;
    }
    return ['tmp_name' => $destination, 'mime' => 'image/jpeg', 'ext' => 'jpg', 'converted' => true];
}

/** Move a prepared upload to its final path. */
function store_image_upload(array $prepared, string $destination): bool
{
    if (!empty($prepared['converted'])) {
        if (@rename($prepared['tmp_name'], $destination)) {
            return true;
        }
        return @copy($prepared['tmp_name'], $destination) && @unlink($prepared['tmp_name']);
    }
    return @move_uploaded_file($prepared['tmp_name'], $destination);
}

function old(string $key, string $default = ''): string
{
    if (isset($_SESSION['_old'][$key])) {
        return h($_SESSION['_old'][$key]);
    }
    return h($default);
}

/** Original (unescaped) form input, for fields that are arrays. */
function old_raw(string $key, mixed $default = null): mixed
{
    return $_SESSION['_old'][$key] ?? $default;
}

/** Unescaped form input as a scalar string, for JSON/JS contexts. */
function old_raw_text(string $key, string $default = ''): string
{
    $value = $_SESSION['_old'][$key] ?? $default;
    return is_scalar($value) ? (string) $value : $default;
}

/** Remove sensitive fields before storing form input for repopulation. */
function safe_old_input(array $input): array
{
    foreach (['password', 'password_confirmation', 'current_password', 'new_password', 'new_password_confirmation', 'mail_password', 'smtp_password', 'api_key', 'secret'] as $key) {
        unset($input[$key]);
    }
    return $input;
}

/**
 * Sanitized reverse-proxy path prefix.
 *
 * These headers are client-controlled whenever the app is reachable directly,
 * so they must not be reflected into URLs or HTML verbatim.
 */
function ingress_prefix(): string
{
    static $prefix = null;
    if ($prefix === null) {
        $raw = $_SERVER['HTTP_X_FORWARDED_PREFIX'] ?? $_SERVER['HTTP_X_INGRESS_PATH'] ?? '';
        $raw = is_string($raw) ? trim($raw) : '';
        $prefix = ($raw !== ''
            && preg_match('#^/[A-Za-z0-9._~/-]{1,254}$#', $raw)
            && !str_contains($raw, '..')
            && !str_contains($raw, '//')) ? rtrim($raw, '/') : '';
    }
    return $prefix;
}

function base_url(): string
{
    return ingress_prefix();
}

/** Normalise a redirect target: no CRLF, no external or protocol-relative URL. */
function sanitize_redirect_url(string $url): string
{
    // Browsers normalise backslashes to forward slashes, so /\evil.com is an
    // open redirect just like //evil.com.
    $url = str_replace(["\r", "\n", "\0"], '', $url);
    $url = str_replace('\\', '/', $url);
    $url = trim($url);
    if (str_starts_with($url, '//') || preg_match('#^[a-z][a-z0-9+\-.]*:#i', $url)) {
        $url = '/';
    }
    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
        $url = base_url() . $url;
    }
    return $url;
}

function redirect(string $url): never
{
    $url = sanitize_redirect_url($url);
    if (defined('TURTLE_TESTING')) {
        throw new \Tests\RedirectException($url);
    }
    header('Location: ' . $url);
    exit;
}

/**
 * Resolve a Referer to a safe, unprefixed path. Browsers send absolute URLs,
 * and redirect() re-adds the ingress prefix, so any existing prefix is removed.
 */
function safe_referer_path(string $referer, string $host, string $basePath = ''): string
{
    $referer = str_replace(["\r", "\n", "\0"], '', $referer);
    $referer = str_replace('\\', '/', $referer);
    $referer = trim($referer);
    if ($referer === '' || str_starts_with($referer, '//')) {
        return '/';
    }

    $parsed = parse_url($referer);
    if ($parsed === false) {
        return '/';
    }
    if (isset($parsed['scheme']) && !in_array(strtolower((string) $parsed['scheme']), ['http', 'https'], true)) {
        return '/';
    }
    if (!empty($parsed['host'])) {
        $currentHost = preg_replace('/:\d+$/', '', $host) ?: $host;
        $refererHost = preg_replace('/:\d+$/', '', (string) $parsed['host']) ?: (string) $parsed['host'];
        if (strcasecmp($refererHost, $currentHost) !== 0) {
            return '/';
        }
    }

    $path = (string) ($parsed['path'] ?? '');
    if (!str_starts_with($path, '/')) {
        return '/';
    }
    if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
        $path = substr($path, strlen($basePath)) ?: '/';
    }
    if (!empty($parsed['query'])) {
        $path .= '?' . $parsed['query'];
    }
    return $path;
}

function redirectBack(): void
{
    redirect(safe_referer_path(
        (string) ($_SERVER['HTTP_REFERER'] ?? '/'),
        (string) ($_SERVER['HTTP_HOST'] ?? ''),
        base_url()
    ));
}

function error(string $key, string $default = ''): string
{
    return $_SESSION['_errors'][$key] ?? $default;
}

function flash(string $key, ?string $value = null): ?string
{
    if ($value !== null) {
        $_SESSION['_flash'][$key] = $value;
        return null;
    }
    $message = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $message;
}

/**
 * Simple fixed-window throttle for authentication endpoints.
 * Returns false when the caller has exceeded the limit.
 */
function auth_rate_limit_exceeded(string $key, int $max, int $windowSeconds): bool
{
    if (getenv('TURTLE_E2E_NO_RATE_LIMIT') === '1') {
        return false;
    }
    // The table is created by database/schema.sql and database/migrate.sh.
    try {
        $now = time();
        $row = \App\Core\Database::fetch(
            "SELECT attempts, window_start FROM auth_rate_limits WHERE cache_key = ?",
            [$key]
        );
        if ($row && (int)$row['window_start'] > $now - $windowSeconds) {
            return (int)$row['attempts'] >= $max;
        }
        return false;
    } catch (\Throwable $e) {
        // Throttling is best-effort. Log it so a missing table or insufficient
        // privileges does not silently disable rate limiting.
        \App\Core\Logger::error('auth_rate_limit unavailable: ' . $e->getMessage());
        return false;
    }
}

function auth_rate_limit_hit(string $key, int $windowSeconds): void
{
    if (getenv('TURTLE_E2E_NO_RATE_LIMIT') === '1') {
        return;
    }
    try {
        $now = time();
        $row = \App\Core\Database::fetch(
            "SELECT attempts, window_start FROM auth_rate_limits WHERE cache_key = ?",
            [$key]
        );
        if ($row && (int)$row['window_start'] > $now - $windowSeconds) {
            \App\Core\Database::execute(
                "UPDATE auth_rate_limits SET attempts = attempts + 1, last_at = NOW() WHERE cache_key = ?",
                [$key]
            );
        } else {
            \App\Core\Database::execute(
                "INSERT INTO auth_rate_limits (cache_key, attempts, window_start, last_at)
                 VALUES (?, 1, ?, NOW())
                 ON DUPLICATE KEY UPDATE attempts = 1, window_start = VALUES(window_start), last_at = NOW()",
                [$key, $now]
            );
        }
    } catch (\Throwable $e) {
        \App\Core\Logger::error('auth_rate_limit unavailable: ' . $e->getMessage());
    }
}

function auth_rate_limit(string $key, int $max, int $windowSeconds): bool
{
    if (auth_rate_limit_exceeded($key, $max, $windowSeconds)) {
        return false;
    }
    auth_rate_limit_hit($key, $windowSeconds);
    return true;
}

function auth_rate_limit_clear(string $key): void
{
    try {
        \App\Core\Database::execute("DELETE FROM auth_rate_limits WHERE cache_key = ?", [$key]);
    } catch (\Throwable $e) {
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function verify_csrf(string $token): bool
{
    $expected = $_SESSION['_csrf_token'] ?? '';
    // hash_equals('', '') succeeds — an empty token must never authenticate
    // a state-changing request on a session that has no CSRF token yet.
    return $expected !== '' && $token !== '' && hash_equals($expected, $token);
}

function loadEnvFile(string $path): void
{
    if (!file_exists($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        if (strlen($value) >= 2 && (($value[0] === '"' && $value[-1] === '"') || ($value[0] === "'" && $value[-1] === "'"))) {
            $value = substr($value, 1, -1);
        }
        $_ENV[$key] = $value;
        putenv("{$key}={$value}");
    }
}

function asset(string $path): string
{
    return base_url() . $path;
}

function base_path(string $path = ''): string
{
    return __DIR__ . '/../' . ltrim($path, '/');
}

/** Bring a restored (possibly older) database up to the current schema. */
function run_database_migrations(): bool
{
    $root = dirname(__DIR__);
    if (!is_file($root . '/database/migrate.sh')) {
        return false;
    }
    $output = [];
    $command = 'cd ' . escapeshellarg($root) . ' && bash database/migrate.sh 2>&1';
    exec($command, $output, $exitCode);
    if ($exitCode !== 0) {
        \App\Core\Logger::error('Post-restore migration failed: ' . implode("\n", $output));
        return false;
    }
    return true;
}

/** Detect the installed app version from git (same source as migrate.sh). */
function detect_app_version(): string
{
    static $detected = null;
    if ($detected !== null) {
        return $detected;
    }

    $repo = dirname(__DIR__);
    $git = 'git -c safe.directory=' . escapeshellarg($repo) . ' -C ' . escapeshellarg($repo);
    $version = trim((string)@shell_exec($git . ' describe --tags 2>/dev/null'));
    if ($version === '') {
        $version = trim((string)@shell_exec($git . ' log --oneline -1 --format=%h 2>/dev/null'));
    }
    $version = ltrim($version, 'v');
    $detected = $version !== '' ? substr($version, 0, 32) : '0.0.0';
    return $detected;
}

/**
 * Current app version from settings, falling back to git detection.
 * If settings are missing the version (e.g. after a data reset), the detected
 * version is persisted so update checks and the UI recover automatically.
 */
function current_app_version(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'app_version'");
        $value = trim((string)($row['value'] ?? ''));
        if ($value !== '' && $value !== '0.0.0') {
            return substr($value, 0, 32);
        }
    } catch (\Throwable $e) {
    }

    $detected = detect_app_version();
    if ($detected !== '0.0.0') {
        try {
            \App\Core\Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('app_version', ?)
                 ON DUPLICATE KEY UPDATE `value` = ?",
                [$detected, $detected]
            );
        } catch (\Throwable $e) {
        }
    }
    return $detected;
}

/** Reject private/reserved IPv4 ranges (SSRF protection). */
function isPrivateIpv4(string $ip): bool
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        return true;
    }
    $value = ip2long($ip);
    $ranges = [
        ['0.0.0.0', '0.255.255.255'],
        ['10.0.0.0', '10.255.255.255'],
        ['100.64.0.0', '100.127.255.255'],
        ['127.0.0.0', '127.255.255.255'],
        ['169.254.0.0', '169.254.255.255'],
        ['172.16.0.0', '172.31.255.255'],
        ['192.0.0.0', '192.0.0.255'],
        ['192.168.0.0', '192.168.255.255'],
        ['198.18.0.0', '198.19.255.255'],
        ['224.0.0.0', '255.255.255.255'],
    ];
    foreach ($ranges as [$from, $to]) {
        if ($value >= ip2long($from) && $value <= ip2long($to)) {
            return true;
        }
    }
    return false;
}

/** Only public IPv6 literals are accepted. */
function isPublicIpv6(string $ip): bool
{
    $packed = @inet_pton($ip);
    if ($packed === false || strlen($packed) !== 16) {
        return false;
    }
    if ($packed === str_repeat("\0", 15) . "\1") {
        return false; // ::1
    }
    if ((ord($packed[0]) & 0xfe) === 0xfc) {
        return false; // fc00::/7 unique local
    }
    if (ord($packed[0]) === 0xfe && (ord($packed[1]) & 0xc0) === 0x80) {
        return false; // fe80::/10 link local
    }
    if (substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
        $mapped = @inet_ntop(substr($packed, 12, 4));
        return $mapped !== false && !isPrivateIpv4($mapped);
    }
    return true;
}

/** SSRF guard: HTTPS only, no credentials, no private/loopback/link-local hosts. */
function isPublicHttpsUrl(string $url): bool
{
    $parts = parse_url($url);
    if ($parts === false || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
        return false;
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }
    $host = trim((string)$parts['host'], '[]');
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return !isPrivateIpv4($host);
    }
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        return isPublicIpv6($host);
    }
    // Fail closed if DNS cannot be verified: every address must be public.
    $addresses = gethostbynamel($host) ?: [];
    if ($addresses === []) {
        return false;
    }
    foreach ($addresses as $address) {
        if (isPrivateIpv4($address)) {
            return false;
        }
    }
    return true;
}

/** Resolve a relative Location header against the URL that produced it. */
function resolveHttpUrl(string $base, string $location): string
{
    if (preg_match('#^[a-z][a-z0-9+\-.]*:#i', $location) === 1) {
        return $location;
    }
    $parts = parse_url($base);
    if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
        return '';
    }
    $scheme = (string)$parts['scheme'];
    $authority = $scheme . '://' . (string)$parts['host'];
    if (isset($parts['port'])) {
        $authority .= ':' . $parts['port'];
    }
    if (str_starts_with($location, '//')) {
        return $scheme . ':' . $location;
    }
    if (str_starts_with($location, '/')) {
        return $authority . $location;
    }
    $path = (string)($parts['path'] ?? '');
    $slash = strrpos($path, '/');
    $dir = $slash === false ? '/' : substr($path, 0, $slash + 1);
    return $authority . $dir . $location;
}

/** Follow redirects manually so every hop is validated before it is fetched. */
function httpRedirectTarget(string $url, int $httpCode, string $location, int $redirects): ?string
{
    if ($redirects <= 0 || $httpCode < 300 || $httpCode >= 400 || $location === '') {
        return null;
    }
    $next = resolveHttpUrl($url, $location);
    return isPublicHttpsUrl($next) ? $next : null;
}

function httpGet(string $url, int $timeout = 5, int $redirects = 3): ?string
{
    if (!isPublicHttpsUrl($url)) {
        \App\Core\Logger::warning('httpGet refused a non-public URL.');
        return null;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Turtle/1.0',
            CURLOPT_HEADER => false,
        ]);
        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $curlError = curl_error($ch);

        $next = httpRedirectTarget($url, $httpCode, $location, $redirects);
        if ($next !== null) {
            return httpGet($next, $timeout, $redirects - 1);
        }
        if ($httpCode >= 200 && $httpCode < 400 && $body !== false) {
            return (string) $body;
        }
        \App\Core\Logger::error("httpGet failed for {$url}: HTTP {$httpCode} " . ($curlError ?: ''));
        return null;
    }

    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => ['timeout' => $timeout, 'user_agent' => 'Turtle/1.0', 'follow_location' => 0],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $responseHeaders = http_get_last_response_headers() ?: [];
        [$code, $location] = httpParseResponseHeaders($responseHeaders);
        $next = httpRedirectTarget($url, $code, $location, $redirects);
        if ($next !== null) {
            return httpGet($next, $timeout, $redirects - 1);
        }
        if ($body !== false) {
            return $body;
        }
    }

    return null;
}

/** Extract the status code and Location from a stream-wrapper header list. */
function httpParseResponseHeaders(array $headers): array
{
    $code = 0;
    $location = '';
    foreach ($headers as $header) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $header, $m)) {
            $code = (int) $m[1];
        }
        if (preg_match('#^Location:\s*(.+)$#i', $header, $m)) {
            $location = trim($m[1]);
        }
    }
    return [$code, $location];
}

function httpGetWithHeaders(string $url, int $timeout = 5, int $redirects = 3): ?array
{
    if (!isPublicHttpsUrl($url)) {
        \App\Core\Logger::warning('httpGetWithHeaders refused a non-public URL.');
        return null;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Turtle/1.0',
            CURLOPT_HEADER => true,
        ]);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        if ($response === false) {
            return null;
        }

        $next = httpRedirectTarget($url, $httpCode, $location, $redirects);
        if ($next !== null) {
            return httpGetWithHeaders($next, $timeout, $redirects - 1);
        }
        return [
            'http_code' => $httpCode,
            'headers' => substr($response, 0, $headerSize),
            'body' => substr($response, $headerSize),
        ];
    }

    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => ['timeout' => $timeout, 'user_agent' => 'Turtle/1.0', 'follow_location' => 0],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $responseHeaders = http_get_last_response_headers() ?: [];
        [$code, $location] = httpParseResponseHeaders($responseHeaders);
        $next = httpRedirectTarget($url, $code, $location, $redirects);
        if ($next !== null) {
            return httpGetWithHeaders($next, $timeout, $redirects - 1);
        }
        if ($body !== false) {
            return ['http_code' => $code, 'headers' => implode("\r\n", $responseHeaders), 'body' => $body];
        }
    }

    return null;
}

function parseHttpDateHeader(string $headerStr): ?int
{
    foreach (explode("\r\n", $headerStr) as $line) {
        if (stripos($line, 'Date:') === 0) {
            $dateStr = trim(substr($line, 5));
            $ts = strtotime($dateStr);
            if ($ts !== false) {
                return $ts;
            }
        }
    }
    return null;
}

/**
 * POST a raw JSON body. Returns ['http_code'=>int,'body'=>string] or null.
 * Never logs headers/body (may contain Authorization bearer token).
 */
function httpPostJson(string $url, string $jsonBody, array $headers = [], int $timeout = 5): ?array
{
    if (!isPublicHttpsUrl($url)) {
        \App\Core\Logger::warning('httpPostJson refused a non-public URL.');
        return null;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init();
        $defaultHeaders = ['Content-Type: application/json', 'Content-Length: ' . strlen($jsonBody)];
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min($timeout, 5),
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonBody,
            CURLOPT_HTTPHEADER => array_merge($defaultHeaders, $headers),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Turtle/1.0',
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($body === false) {
            return null;
        }
        return ['http_code' => $httpCode, 'body' => (string) $body];
    }

    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)),
                'content' => $jsonBody,
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return null;
        }
        $code = 0;
        $respHeaders = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : [];
        if (isset($respHeaders[0]) && preg_match('#HTTP/\S+\s+(\d+)#', $respHeaders[0], $m)) {
            $code = (int) $m[1];
        }
        return ['http_code' => $code, 'body' => (string) $body];
    }

    return null;
}

/**
 * Normalise a configured HTTP(S) endpoint to HTTPS. Returns null when the
 * value cannot be used safely (no scheme, or a non-HTTP scheme).
 */
function httpsOnlyUrl(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return null;
    }
    $parts = parse_url($url);
    if ($parts === false || empty($parts['host'])) {
        return null;
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return null;
    }
    // Upgrade plaintext URLs rather than falling back to them.
    $parts['scheme'] = 'https';
    $port = $parts['port'] ?? null;
    if ($scheme === 'http' && $port === 80) {
        unset($parts['port']);
    }

    $host = $parts['host'];
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $host = '[' . $host . ']';
    }
    $userInfo = isset($parts['user'])
        ? $parts['user'] . (isset($parts['pass']) ? ':' . $parts['pass'] : '') . '@'
        : '';
    $result = 'https://' . $userInfo . $host;
    if (isset($parts['port'])) {
        $result .= ':' . $parts['port'];
    }
    $result .= $parts['path'] ?? '';
    if (isset($parts['query'])) {
        $result .= '?' . $parts['query'];
    }
    if (isset($parts['fragment'])) {
        $result .= '#' . $parts['fragment'];
    }
    return $result;
}

function checkNtpTime(): ?array
{
    try {
        $lastCheck = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_ntp_check'");
        $lastStatus = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_ntp_status'");
    } catch (\Throwable $e) {
        $lastCheck = null;
        $lastStatus = null;
    }

    $lastTs = $lastCheck['value'] ?? '';
    $cachedDrift = $lastStatus['value'] ?? '';

    if ($lastTs && $cachedDrift !== '' && (strtotime('now') - strtotime($lastTs)) < 3600) {
        if ($cachedDrift === 'unreachable') {
            return null;
        }
        return [
            'ntp_time' => 0,
            'system_time' => time(),
            'drift' => (int)$cachedDrift,
        ];
    }

    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'ntp_server'");
        $server = trim($row['value'] ?? '');
    } catch (\Throwable $e) {
        $server = 'time.gov';
    }

    if ($server === '') {
        return ['ntp_time' => time(), 'system_time' => time(), 'drift' => 0];
    }

    $now = date('Y-m-d H:i:s');
    $ntpTs = null;

    // Try 1: time.gov XML API
    if ($server === 'time.gov') {
        // HTTPS only: a plaintext fallback lets a network attacker spoof time.
        $body = httpGet('https://time.gov/actualtime.cgi');
        if ($body !== null) {
            $xml = @simplexml_load_string($body);
            if ($xml && isset($xml['time'])) {
                $ntpTs = (int)($xml['time']) / 1000;
            }
        }
    } else {
        $secureServer = httpsOnlyUrl($server);
        if ($secureServer === null) {
            \App\Core\Logger::warning('NTP server URL is invalid or uses an unsupported scheme; ignoring.');
        } else {
            $result = httpGetWithHeaders($secureServer);
            if ($result !== null) {
                $ntpTs = parseHttpDateHeader($result['headers']);
                if ($ntpTs === null) {
                    $xml = @simplexml_load_string($result['body']);
                    if ($xml && isset($xml['time'])) {
                        $ntpTs = (int)($xml['time']) / 1000;
                    }
                }
            }
        }
    }

    // Try 2: Google Date header (HTTPS only)
    if ($ntpTs === null) {
        $result = httpGetWithHeaders('https://www.google.com/');
        if ($result !== null) {
            $ntpTs = parseHttpDateHeader($result['headers']);
        }
    }

    if ($ntpTs === null) {
        try {
            \App\Core\Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('last_ntp_check', ?) ON DUPLICATE KEY UPDATE `value` = ?", [$now, $now]);
            \App\Core\Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('last_ntp_status', ?) ON DUPLICATE KEY UPDATE `value` = ?", ['unreachable', 'unreachable']);
        } catch (\Throwable $e) {
        }
        return null;
    }

    $drift = abs(time() - (int)$ntpTs);
    try {
        \App\Core\Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('last_ntp_check', ?) ON DUPLICATE KEY UPDATE `value` = ?", [$now, $now]);
        \App\Core\Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('last_ntp_status', ?) ON DUPLICATE KEY UPDATE `value` = ?", [(string)$drift, (string)$drift]);
    } catch (\Throwable $e) {
    }
    return [
        'ntp_time' => (int)$ntpTs,
        'system_time' => time(),
        'drift' => $drift,
    ];
}

function defaultPermissions(): array
{
    return \App\Core\Permissions::defaults();
}

/**
 * Permissions the tenant role must never hold, even via custom toggles.
 * Tenant-only users are denied; a user with a secondary staff role may still
 * gain access through that secondary role's permissions.
 *
 * @return list<string>
 */
function tenantNeverPermissions(): array
{
    return \App\Core\Permissions::tenantNever();
}

/**
 * Permissions always available to the tenant role and not configurable.
 * Tenants must always be able to see their own properties.
 *
 * @return list<string>
 */
function tenantAlwaysPermissions(): array
{
    return \App\Core\Permissions::tenantAlways();
}

function permissionsMode(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'permissions_mode'");
        $mode = (string)($row['value'] ?? 'default');
        return \App\Core\Permissions::isValidMode($mode) ? $mode : 'default';
    } catch (\Throwable $e) {
        return 'default';
    }
}

function can(string $permission): bool
{
    try {
        $user = \App\Core\Auth::instance()->user();
    } catch (\Throwable $e) {
        return false;
    }
    return $user ? user_can($user, $permission) : false;
}

/**
 * Permission check for an explicit user (not necessarily the logged-in one).
 * Mirrors can() so callers can validate a target user such as a ticket assignee.
 */
function user_can(array $user, string $permission): bool
{
    static $tenantNever = null;
    if ($tenantNever === null) {
        $tenantNever = array_fill_keys(tenantNeverPermissions(), true);
    }
    static $tenantAlways = null;
    if ($tenantAlways === null) {
        $tenantAlways = array_fill_keys(tenantAlwaysPermissions(), true);
    }

    foreach (effective_roles($user) as $role) {
        if ($role === 'admin') {
            return true;
        }

        // Tenant role can never hold these permissions; a secondary staff role
        // may still grant them (checked in subsequent loop iterations).
        if ($role === 'tenant' && isset($tenantNever[$permission])) {
            continue;
        }

        // Inherent tenant capabilities are always granted, even in custom mode.
        if ($role === 'tenant' && isset($tenantAlways[$permission])) {
            return true;
        }

        // Implicit permissions (e.g. home.access) are not stored in the matrix.
        if (in_array($permission, \App\Core\Permissions::implicit(), true)) {
            $defaults = defaultPermissions();
            if (in_array($permission, $defaults[$role] ?? [], true)) {
                return true;
            }
        }

        if (permissionsMode() === 'custom') {
            try {
                $row = \App\Core\Database::fetch(
                    "SELECT 1 FROM role_permissions WHERE role = ? AND permission = ?",
                    [$role, $permission]
                );
                if ($row) {
                    return true;
                }
            } catch (\Throwable $e) {
                // On DB error in custom mode, fail closed (do not widen to defaults).
                \App\Core\Logger::warning('Permission lookup failed for role ' . $role . ':' . $permission . '; denying in custom mode: ' . $e->getMessage());
                continue;
            }
        } else {
            $defaults = defaultPermissions();
            if (in_array($permission, $defaults[$role] ?? [], true)) {
                return true;
            }
        }
    }

    return false;
}

function has_role(array $user, string $role): bool
{
    return in_array($role, effective_roles($user), true);
}

function is_admin_user(array $user): bool
{
    return has_role($user, 'admin');
}

function is_tenant_only_user(array $user): bool
{
    $roles = effective_roles($user);
    if (!in_array('tenant', $roles, true)) {
        return false;
    }
    return !array_intersect($roles, ['admin', 'landlord', 'property_manager', 'maintenance']);
}

/**
 * Role precedence, highest authority first. Lower rank wins.
 */
function role_rank(string $role): int
{
    return [
        'admin' => 0,
        'landlord' => 1,
        'property_manager' => 2,
        'maintenance' => 3,
        'tenant' => 4,
    ][$role] ?? 99;
}

/**
 * The strongest role granted by the user's primary and secondary roles.
 */
function highest_role(array $user): ?string
{
    $highest = null;
    foreach (effective_roles($user) as $role) {
        if ($highest === null || role_rank($role) < role_rank($highest)) {
            $highest = $role;
        }
    }
    return $highest;
}

/** Whether the user has any staff role, primary or secondary. */
function is_staff_access_user(array $user): bool
{
    return (bool) array_intersect(
        effective_roles($user),
        ['admin', 'landlord', 'property_manager', 'maintenance']
    );
}

/** Whether the user has the tenant role, primary or secondary. */
function is_tenant_user(array $user): bool
{
    return has_role($user, 'tenant');
}

/**
 * Secondary roles that may be assigned to a tenant account.
 * Tenants cannot be escalated to admin or landlord.
 */
function tenant_secondary_roles(): array
{
    return ['property_manager', 'maintenance'];
}

function is_property_manager_user(array $user): bool
{
    return has_role($user, 'property_manager');
}

/**
 * Whether an actor may edit/delete a resource. Admins may modify any resource.
 * Other users may modify their own resources, or resources created by users
 * whose highest effective role ranks below the actor's highest effective role.
 * Resource rows may include created_by_role/created_by_secondary_roles to
 * avoid an extra lookup.
 */
function can_modify_resource(array $resource, ?array $actor = null): bool
{
    $actor ??= \App\Core\Auth::instance()->user();
    if ($actor === null) {
        return false;
    }
    if (is_admin_user($actor)) {
        return true;
    }

    $actorId = (int)($actor['id'] ?? 0);
    $creatorId = (int)($resource['created_by'] ?? 0);
    if ($actorId !== 0 && $creatorId !== 0 && $actorId === $creatorId) {
        return true;
    }

    $creatorRole = $resource['created_by_role'] ?? null;
    $creatorSecondary = $resource['created_by_secondary_roles'] ?? null;
    if ($creatorRole === null && $creatorId > 0) {
        $creator = \App\Core\Database::fetch(
            "SELECT role, secondary_roles FROM users WHERE id = ?",
            [$creatorId]
        );
        if ($creator !== null) {
            $creatorRole = $creator['role'] ?? null;
            $creatorSecondary = $creator['secondary_roles'] ?? null;
        }
    }

    if ($creatorRole === null) {
        return false;
    }

    $actorRank = role_rank(highest_role($actor) ?? '');
    $creatorRank = role_rank(highest_role([
        'role' => $creatorRole,
        'secondary_roles' => $creatorSecondary,
    ]) ?? '');

    return $actorRank < $creatorRank;
}

/**
 * Staff-scoped property IDs, honouring primary and secondary roles.
 * A property is included when any effective staff role grants access:
 * admin (all), landlord/maintenance (company), property_manager (managed).
 *
 * Tenant self-service data is fetched through explicit tenancy queries in the
 * controllers, not through this staff scope. Keeping residency out of this
 * list prevents a tenant with a staff secondary role from acting as staff at
 * the property they merely rent.
 */
/**
 * Build a SQL scope clause for property rows visible to a staff user.
 *
 * Landlords are scoped to properties they own (landlord_id).
 * Maintenance sees all properties.
 * Property managers are scoped to properties they manage.
 * Scopes are ORed (a user with multiple roles gets the union).
 *
 * @return array{0:string,1:array<int,mixed>}
 */
function property_scope_sql(array $user, string $propertyAlias = 'p'): array
{
    if (is_admin_user($user) || has_role($user, 'maintenance')) {
        return ['1=1', []];
    }

    $clauses = [];
    $params = [];
    $userId = (int)($user['id'] ?? 0);

    if (has_role($user, 'landlord')) {
        $clauses[] = "{$propertyAlias}.landlord_id = ?";
        $params[] = $userId;
    }

    if (is_property_manager_user($user)) {
        $clauses[] = "{$propertyAlias}.property_manager_id = ?";
        $params[] = $userId;
    }

    return [$clauses ? '(' . implode(' OR ', $clauses) . ')' : '1=0', $params];
}

function accessible_property_ids(array $user): array
{
    if (is_admin_user($user) || has_role($user, 'maintenance')) {
        return array_map('intval', array_column(
            \App\Core\Database::fetchAll("SELECT id FROM properties WHERE archived_at IS NULL"),
            'id'
        ));
    }

    $ids = [];
    $seen = [];
    $userId = (int)($user['id'] ?? 0);

    if (is_staff_access_user($user)) {
        $companyIds = user_company_ids($userId);
        $candidates = [];

        if (has_role($user, 'landlord')) {
            $owned = \App\Core\Database::fetchAll(
                "SELECT id, company_id, landlord_id, property_manager_id FROM properties
                 WHERE landlord_id = ? AND archived_at IS NULL",
                [$userId]
            );
            $candidates = array_merge($candidates, $owned);
        }

        if (is_property_manager_user($user)) {
            $managed = \App\Core\Database::fetchAll(
                "SELECT id, company_id, landlord_id, property_manager_id FROM properties
                 WHERE property_manager_id = ? AND archived_at IS NULL",
                [$userId]
            );
            $candidates = array_merge($candidates, $managed);
        }

        foreach ($candidates as $property) {
            $id = (int)$property['id'];
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            if (user_can_access_property($user, $property, $companyIds)) {
                $ids[] = $id;
            }
        }
    }

    return $ids;
}

/** Canonical ticket statuses. */
function ticket_statuses(): array
{
    return ['open', 'in_progress', 'awaiting_parts', 'awaiting_contractor', 'awaiting_tenant', 'closed'];
}

function is_valid_ticket_status(string $status): bool
{
    return in_array($status, ticket_statuses(), true);
}

function ticket_assignment_comment_body(string $actorName, ?string $assigneeName): string
{
    return $actorName . ' assigned ticket to ' . ($assigneeName ?? 'Unassigned');
}

function effective_roles(array $user): array
{
    $roles = [];
    if (!empty($user['role'])) {
        $roles[] = $user['role'];
    }
    if (!empty($user['secondary_roles'])) {
        foreach (explode(',', (string)$user['secondary_roles']) as $role) {
            $role = trim($role);
            if ($role !== '') {
                $roles[] = $role;
            }
        }
    }
    return array_values(array_unique($roles));
}

function user_company_ids(int $userId): array
{
    try {
        $rows = \App\Core\Database::fetchAll(
            "SELECT company_id FROM company_user WHERE user_id = ?",
            [$userId]
        );
    } catch (\Throwable $e) {
        return [];
    }
    return array_map('intval', array_column($rows, 'company_id'));
}

/**
 * Whether a staff member can access a property.
 *
 * Access is the union of the rights granted by the user's primary and
 * secondary roles:
 *  - admin: every property
 *  - landlord: properties owned by that landlord (properties.landlord_id)
 *  - maintenance: all properties
 *  - property_manager: properties the user manages
 */
function user_can_access_property(array $user, array $property, ?array $companyIds = null): bool
{
    $roles = effective_roles($user);
    if (in_array('admin', $roles, true)) {
        return true;
    }

    $userId = (int)($user['id'] ?? 0);

    if (in_array('maintenance', $roles, true)) {
        return true;
    }

    if (
        in_array('landlord', $roles, true)
        && $userId > 0
        && (int)($property['landlord_id'] ?? 0) === $userId
    ) {
        return true;
    }

    if (
        in_array('property_manager', $roles, true)
        && (int)($property['property_manager_id'] ?? 0) === $userId
    ) {
        return true;
    }

    return false;
}

function provinces(): array
{
    return regions('CA');
}

function regions(string $country = 'CA'): array
{
    $ca = [
        'AB' => 'Alberta',
        'BC' => 'British Columbia',
        'MB' => 'Manitoba',
        'NB' => 'New Brunswick',
        'NL' => 'Newfoundland and Labrador',
        'NS' => 'Nova Scotia',
        'ON' => 'Ontario',
        'PE' => 'Prince Edward Island',
        'QC' => 'Quebec',
        'SK' => 'Saskatchewan',
        'NT' => 'Northwest Territories',
        'NU' => 'Nunavut',
        'YT' => 'Yukon',
    ];
    $us = [
        'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas',
        'CA' => 'California', 'CO' => 'Colorado', 'CT' => 'Connecticut',
        'DE' => 'Delaware', 'FL' => 'Florida', 'GA' => 'Georgia',
        'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois', 'IN' => 'Indiana',
        'IA' => 'Iowa', 'KS' => 'Kansas', 'KY' => 'Kentucky', 'LA' => 'Louisiana',
        'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts',
        'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi',
        'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada',
        'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico',
        'NY' => 'New York', 'NC' => 'North Carolina', 'ND' => 'North Dakota',
        'OH' => 'Ohio', 'OK' => 'Oklahoma', 'OR' => 'Oregon', 'PA' => 'Pennsylvania',
        'RI' => 'Rhode Island', 'SC' => 'South Carolina', 'SD' => 'South Dakota',
        'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah', 'VT' => 'Vermont',
        'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia',
        'WI' => 'Wisconsin', 'WY' => 'Wyoming',
    ];
    return $country === 'US' ? $us : $ca;
}

function region_label(string $country = 'CA'): string
{
    return $country === 'US' ? 'State' : 'Province';
}

function postal_label(string $country = 'CA'): string
{
    return $country === 'US' ? 'Zip Code' : 'Postal Code';
}

function default_country(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'default_country'");
        return $row['value'] ?? 'CA';
    } catch (\Throwable $e) {
        return 'CA';
    }
}

function site_name(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'site_name'");
        return $row['value'] ?? 'Turtle';
    } catch (\Throwable $e) {
        return 'Turtle';
    }
}

function site_logo(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'logo_path'");
        if ($row && $row['value'] !== '') {
            $path = $row['value'];
            // Use app_version for cache busting instead of filemtime (avoids mtime leak)
            $ver = '';
            try {
                $vRow = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'app_version'");
                if ($vRow && $vRow['value'] !== '') {
                    $ver = '?v=' . $vRow['value'];
                }
            } catch (\Throwable $e) {
            }
            return '/' . ltrim($path, '/') . $ver;
        }
    } catch (\Throwable $e) {
    }
    return '/assets/logo.svg';
}

function privacy_policy_looks_like_html(string $content): bool
{
    return $content !== '' && preg_match('/<(p|br|strong|em|ul|ol|li|h[1-4]|table|blockquote|div|a|b|i|u|s|pre|code)\b/i', $content) === 1;
}

function sanitize_privacy_policy_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    $allowedTags = [
        'p' => ['style'], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'h1' => ['style'], 'h2' => ['style'], 'h3' => ['style'], 'h4' => ['style'], 'ul' => [], 'ol' => [], 'li' => ['style'],
        'blockquote' => ['style'], 'pre' => [], 'code' => [], 'hr' => [],
        'a' => ['href', 'target', 'rel'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['style'], 'td' => ['style'],
        'div' => ['style'],
    ];

    $previous = libxml_use_internal_errors(true);
    $doc = new \DOMDocument('1.0', 'UTF-8');
    $wrapped = '<div id="policy-root">' . $html . '</div>';
    $doc->loadHTML('<?xml encoding="utf-8" ?>' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $root = $doc->getElementById('policy-root');
    if (!$root) {
        return '';
    }

    $styleToTags = static function (\DOMElement $el): array {
        $style = strtolower((string) $el->getAttribute('style'));
        if ($style === '') {
            return [];
        }
        $tags = [];
        if (preg_match('/font-weight\s*:\s*(bold|[6-9]00)/', $style)) {
            $tags[] = 'strong';
        }
        if (preg_match('/font-style\s*:\s*italic/', $style)) {
            $tags[] = 'em';
        }
        if (preg_match('/text-decoration[^:]*:\s*[^;]*underline/', $style) || preg_match('/text-decoration-line\s*:\s*[^;]*underline/', $style)) {
            $tags[] = 'u';
        }
        return array_values(array_unique($tags));
    };

    $safeBlockStyle = static function (\DOMElement $el): string {
        $style = strtolower((string) $el->getAttribute('style'));
        if ($style === '') {
            return '';
        }
        $parts = [];
        if (preg_match('/text-align\s*:\s*(left|center|right|justify)/', $style, $m)) {
            $parts[] = 'text-align:' . $m[1];
        }
        if (preg_match('/line-height\s*:\s*(normal|[0-9]+(?:\.[0-9]+)?(?:%|px|em|rem)?)/', $style, $m)) {
            $v = $m[1];
            if ($v === 'normal') {
                $parts[] = 'line-height:normal';
            } else {
                $num = (float) $v;
                $ok = false;
                if (str_ends_with($v, '%')) {
                    $ok = ($num >= 80 && $num <= 300);
                } elseif (str_ends_with($v, 'em')) {
                    $ok = ($num >= 0.8 && $num <= 3);
                } elseif (str_ends_with($v, 'px')) {
                    $ok = ($num >= 10 && $num <= 72);
                } elseif (str_ends_with($v, 'rem')) {
                    $ok = ($num >= 0.8 && $num <= 3);
                } else {
                    $ok = ($num >= 0.8 && $num <= 3);
                }
                if ($ok) {
                    $parts[] = 'line-height:' . $v;
                }
            }
        }
        return implode(';', $parts);
    };

    $mapWordHeading = static function (\DOMElement $el): ?string {
        $class = (string) $el->getAttribute('class');
        $style = strtolower((string) $el->getAttribute('style'));
        if (preg_match('/MsoTitle|MsoHeading1/i', $class)) {
            return 'h1';
        }
        if (preg_match('/MsoHeading2/i', $class)) {
            return 'h2';
        }
        if (preg_match('/MsoHeading3/i', $class)) {
            return 'h3';
        }
        if (preg_match('/MsoHeading4/i', $class)) {
            return 'h4';
        }
        // Some Word exports use outline-level in style
        if (preg_match('/mso-outline-level\s*:\s*1\b/', $style)) {
            return 'h1';
        }
        if (preg_match('/mso-outline-level\s*:\s*2\b/', $style)) {
            return 'h2';
        }
        if (preg_match('/mso-outline-level\s*:\s*3\b/', $style)) {
            return 'h3';
        }
        if (preg_match('/mso-outline-level\s*:\s*4\b/', $style)) {
            return 'h4';
        }
        return null;
    };

    $wrapChildren = static function (\DOMDocument $doc, \DOMElement $el, array $tags): void {
        if ($tags === [] || !$el->hasChildNodes()) {
            return;
        }
        $wrapper = null;
        $inner = null;
        foreach ($tags as $tag) {
            $node = $doc->createElement($tag);
            if ($wrapper === null) {
                $wrapper = $node;
                $inner = $node;
            } else {
                $inner->appendChild($node);
                $inner = $node;
            }
        }
        while ($el->firstChild) {
            $inner->appendChild($el->firstChild);
        }
        $el->appendChild($wrapper);
    };

    $normalize = function (\DOMNode $node) use (&$normalize, $allowedTags, $doc, $styleToTags, $wrapChildren, $safeBlockStyle, $mapWordHeading): void {
        if ($node->hasChildNodes()) {
            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }
            foreach ($children as $child) {
                if ($child instanceof \DOMElement) {
                    $tag = strtolower($child->tagName);
                    if ($tag === 'b') {
                        $tag = 'strong';
                    } elseif ($tag === 'i') {
                        $tag = 'em';
                    }

                    if (!array_key_exists($tag, $allowedTags)) {
                        // Remove dangerous tags entirely; unwrap others to keep text/children.
                        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'meta', 'link'], true)) {
                            $node->removeChild($child);
                        } else {
                            $semantic = $styleToTags($child);
                            $wrapChildren($doc, $child, $semantic);
                            $moved = [];
                            while ($child->firstChild) {
                                $moved[] = $child->firstChild;
                                $node->insertBefore($child->firstChild, $child);
                            }
                            $node->removeChild($child);
                            foreach ($moved as $m) {
                                $normalize($m);
                            }
                        }
                        continue;
                    }

                    if ($tag !== strtolower($child->tagName)) {
                        $replacement = $doc->createElement($tag);
                        while ($child->firstChild) {
                            $replacement->appendChild($child->firstChild);
                        }
                        $node->insertBefore($replacement, $child);
                        $node->removeChild($child);
                        $child = $replacement;
                    }

                    // Capture Word heading / safe block style before stripping attributes.
                    $headingTag = $mapWordHeading($child);
                    $blockStyle = $safeBlockStyle($child);

                    // Preserve basic semantic formatting from style attributes (common in Word paste).
                    $semantic = $styleToTags($child);
                    $existing = [];
                    foreach ($child->childNodes as $gc) {
                        if ($gc instanceof \DOMElement) {
                            $existing[] = strtolower($gc->tagName);
                        }
                    }
                    $semantic = array_values(array_filter($semantic, static function ($t) use ($existing, $tag) {
                        return $t !== $tag && !in_array($t, $existing, true);
                    }));
                    if ($semantic !== []) {
                        $wrapChildren($doc, $child, $semantic);
                    }

                    // Normalize Word headings / divs to block tags.
                    if ($tag === 'p' || $tag === 'div' || preg_match('/^h[1-4]$/', $tag)) {
                        $newTag = $headingTag ?: ($tag === 'div' ? 'p' : $tag);
                        if ($newTag !== $tag) {
                            $replacement = $doc->createElement($newTag);
                            while ($child->firstChild) {
                                $replacement->appendChild($child->firstChild);
                            }
                            $node->insertBefore($replacement, $child);
                            $node->removeChild($child);
                            $child = $replacement;
                            $tag = $newTag;
                        }
                    }

                    // strip disallowed attributes
                    $attrs = [];
                    if ($child->hasAttributes()) {
                        foreach ($child->attributes as $attr) {
                            $attrs[] = $attr->name;
                        }
                    }
                    foreach ($attrs as $attrName) {
                        $lower = strtolower($attrName);
                        if (!in_array($lower, $allowedTags[$tag], true)) {
                            $child->removeAttribute($attrName);
                        }
                    }

                    // Re-apply sanitized block style (alignment / line spacing).
                    if ($blockStyle !== '' && in_array('style', $allowedTags[$tag], true)) {
                        $child->setAttribute('style', $blockStyle);
                    } else {
                        $child->removeAttribute('style');
                    }

                    if ($tag === 'a') {
                        $href = trim((string) $child->getAttribute('href'));
                        if ($href === '' || !preg_match('/^(https?:|mailto:|\/|#)/i', $href)) {
                            $child->removeAttribute('href');
                        }
                        $target = $child->getAttribute('target');
                        if ($target !== '' && $target !== '_blank') {
                            $child->removeAttribute('target');
                        }
                        $rel = $child->getAttribute('rel');
                        if ($rel !== '' && $rel !== 'noopener noreferrer') {
                            $child->setAttribute('rel', 'noopener noreferrer');
                        }
                        if ($child->getAttribute('target') === '_blank') {
                            $child->setAttribute('rel', 'noopener noreferrer');
                        }
                    }

                    $normalize($child);
                } elseif ($child instanceof \DOMComment) {
                    $node->removeChild($child);
                }
            }
        }
    };

    $normalize($root);

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    $out = trim($out);
    // Normalize common empty outputs
    if (in_array($out, ['<p></p>', '<p><br></p>', '<p><br/></p>'], true)) {
        return '';
    }
    return $out;
}

function render_privacy_policy_html(string $content): string
{
    $content = trim($content);
    if ($content === '') {
        return '';
    }
    if (!privacy_policy_looks_like_html($content)) {
        return nl2br(h($content));
    }
    return sanitize_privacy_policy_html($content);
}

function privacy_policy_content(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'privacy_policy_content'");
        return (string) ($row['value'] ?? '');
    } catch (\Throwable $e) {
        return '';
    }
}

function privacy_policy_enabled(): bool
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'privacy_policy_enabled'");
        $enabled = ($row['value'] ?? '0') === '1';
    } catch (\Throwable $e) {
        $enabled = false;
    }
    return $enabled && trim(privacy_policy_content()) !== '';
}

function defaultNotifications(): array
{
    $defaults = [
        'ticket_assigned' => ['landlord', 'property_manager', 'maintenance'],
        'ticket_created' => ['landlord', 'property_manager', 'maintenance'],
        'ticket_comment' => ['landlord', 'property_manager', 'maintenance', 'tenant'],
        'ticket_internal_comment' => ['landlord', 'property_manager', 'maintenance'],
        'new_message' => ['landlord', 'property_manager', 'maintenance', 'tenant'],
        'ticket_status_updated' => ['tenant'],
        'document_uploaded' => ['tenant'],
        'staff_welcome' => ['admin', 'landlord', 'property_manager', 'maintenance'],
        'tenant_welcome' => ['tenant'],
        'password_reset' => ['admin', 'landlord', 'property_manager', 'maintenance', 'tenant'],
        'onboarding' => ['admin', 'landlord', 'property_manager', 'maintenance', 'tenant'],
        'new_application' => ['property_manager', 'landlord'],
        'new_guest_chat' => ['property_manager', 'landlord'],
        'guest_chat_reply' => ['property_manager', 'landlord'],
        'preventive_maintenance_scheduled' => ['property_manager', 'maintenance'],
    ];

    // Admin defaults mirror the Landlord defaults for every event.
    foreach ($defaults as $event => $roles) {
        if (in_array($event, propertyNotificationEvents(), true)) {
            $defaults[$event] = array_values(array_filter($roles, static fn($role) => $role !== 'admin'));
            continue;
        }
        $landlord = in_array('landlord', $roles, true);
        $defaults[$event] = array_values(array_filter(
            $roles,
            fn($role) => $role !== 'admin' || $landlord
        ));
        if ($landlord && !in_array('admin', $defaults[$event], true)) {
            $defaults[$event][] = 'admin';
        }
    }

    // Admin opts out of ticket noise by default (in-app and email share defaults).
    foreach (['ticket_created', 'ticket_comment', 'ticket_internal_comment'] as $event) {
        $roles = $defaults[$event];
        $filtered = [];
        foreach ($roles as $role) {
            if ($role !== 'admin') {
                $filtered[] = $role;
            }
        }
        $defaults[$event] = $filtered;
    }

    return $defaults;
}

function avatar_url(?array $user): ?string
{
    if (!$user || empty($user['avatar_path'])) {
        return null;
    }
    return '/users/' . (int)($user['id'] ?? 0) . '/avatar';
}

function initials_for(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $initials !== '' ? $initials : '?';
}

if (!defined('PRESENCE_TIMEOUT_SECONDS')) {
    define('PRESENCE_TIMEOUT_SECONDS', 300);
}

function messaging_enabled(): bool
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'messaging_enabled'");
        return ($row['value'] ?? '1') !== '0';
    } catch (\Throwable $e) {
        return true;
    }
}

function applications_enabled(): bool
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'applications_enabled'");
        return ($row['value'] ?? '0') === '1';
    } catch (\Throwable $e) {
        return false;
    }
}

function application_dnr_match_mode(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'applications_dnr_match_mode'");
        $mode = is_array($row) ? (string)($row['value'] ?? 'exact_partial') : 'exact_partial';
    } catch (\Throwable $e) {
        $mode = 'exact_partial';
    }

    return in_array($mode, ['off', 'exact', 'exact_partial'], true) ? $mode : 'exact_partial';
}

/**
 * @return array{norm:string,tokens:list<string>}
 */
function dnr_normalize_person_name(string $name): array
{
    $name = mb_strtolower(trim($name));
    $name = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $name) ?? $name;
    $name = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
    $tokens = $name === '' ? [] : preg_split('/\s+/u', $name);
    if (!is_array($tokens)) {
        $tokens = [];
    }
    $tokens = array_values(array_filter($tokens, static fn($t) => $t !== ''));

    return ['norm' => $name, 'tokens' => $tokens];
}

/**
 * @return 'exact'|'partial'|null
 */
function dnr_name_match_severity(string $candidateName, string $dnrName): ?string
{
    $candidate = dnr_normalize_person_name($candidateName);
    $dnr = dnr_normalize_person_name($dnrName);

    if ($candidate['norm'] === '' || $dnr['norm'] === '' || count($candidate['tokens']) < 2 || count($dnr['tokens']) < 2) {
        // Only allow exact full-string equality for unusual single-token names.
        if ($candidate['norm'] !== '' && $dnr['norm'] !== '' && $candidate['norm'] === $dnr['norm']) {
            return 'exact';
        }
        return null;
    }

    $candidateSorted = $candidate['tokens'];
    $dnrSorted = $dnr['tokens'];
    sort($candidateSorted);
    sort($dnrSorted);

    if ($candidateSorted === $dnrSorted) {
        return 'exact';
    }

    $smaller = count($candidateSorted) <= count($dnrSorted) ? $candidateSorted : $dnrSorted;
    $larger = count($candidateSorted) <= count($dnrSorted) ? $dnrSorted : $candidateSorted;

    $largerCounts = [];
    foreach ($larger as $token) {
        $largerCounts[$token] = ($largerCounts[$token] ?? 0) + 1;
    }
    foreach ($smaller as $token) {
        if (($largerCounts[$token] ?? 0) < 1) {
            return null;
        }
        $largerCounts[$token]--;
    }

    return 'partial';
}

/**
 * @param array<string,mixed> $appData
 * @param array<int,array<string,mixed>> $dnrEntries
 * @return list<array{severity:'exact'|'partial',role:'primary'|'other_tenant',person_name:string,dnr_name:string,dnr_id:int}>
 */
function application_dnr_matches(array $appData, array $dnrEntries, ?string $mode = null): array
{
    $mode = $mode ?? application_dnr_match_mode();
    if ($mode === 'off' || $dnrEntries === []) {
        return [];
    }

    $people = [];
    $primary = is_array($appData['primary_applicant'] ?? null) ? $appData['primary_applicant'] : [];
    $primaryFirst = trim((string)($primary['first_name'] ?? ''));
    $primaryMiddle = trim((string)($primary['middle_names'] ?? ''));
    $primaryLast = trim((string)($primary['last_name'] ?? ''));
    $primaryFirstLast = trim($primaryFirst . ' ' . $primaryLast);
    $primaryFull = trim(implode(' ', array_values(array_filter([$primaryFirst, $primaryMiddle, $primaryLast], static fn($v) => $v !== ''))));
    if ($primaryFirst !== '' && $primaryLast !== '') {
        $candidates = [$primaryFull !== '' ? $primaryFull : $primaryFirstLast];
        $people[] = ['role' => 'primary', 'name' => $primaryFull !== '' ? $primaryFull : $primaryFirstLast, 'candidates' => array_values(array_unique(array_filter($candidates)))];
    }

    foreach (($appData['other_tenants'] ?? []) as $tenant) {
        if (!is_array($tenant)) {
            continue;
        }
        $first = trim((string)($tenant['first_name'] ?? ''));
        $middle = trim((string)($tenant['middle_names'] ?? ''));
        $last = trim((string)($tenant['last_name'] ?? ''));
        $firstLast = trim($first . ' ' . $last);
        $full = trim(implode(' ', array_values(array_filter([$first, $middle, $last], static fn($v) => $v !== ''))));
        if ($first === '' || $last === '') {
            continue;
        }
        $people[] = ['role' => 'other_tenant', 'name' => $full !== '' ? $full : $firstLast, 'candidates' => array_values(array_unique(array_filter([$full !== '' ? $full : $firstLast])))];
    }

    $matches = [];
    $seen = [];
    foreach ($people as $person) {
        foreach ($dnrEntries as $entry) {
            $dnrName = trim((string)($entry['name'] ?? ''));
            $dnrId = (int)($entry['id'] ?? 0);
            if ($dnrName === '') {
                continue;
            }
            $severity = null;
            foreach ($person['candidates'] as $candidate) {
                $candidateSeverity = dnr_name_match_severity((string)$candidate, $dnrName);
                if ($candidateSeverity === 'exact') {
                    $severity = 'exact';
                    break;
                }
                if ($candidateSeverity === 'partial' && $severity === null) {
                    $severity = 'partial';
                }
            }
            if ($severity === null) {
                continue;
            }
            if ($mode === 'exact' && $severity !== 'exact') {
                continue;
            }
            $key = $person['role'] . '|' . mb_strtolower(trim($person['name'])) . '|' . $dnrId . '|' . $severity;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $matches[] = [
                'severity' => $severity,
                'role' => $person['role'],
                'person_name' => $person['name'],
                'dnr_name' => $dnrName,
                'dnr_id' => $dnrId,
            ];
        }
    }

    usort($matches, static function (array $a, array $b): int {
        $rank = ['exact' => 0, 'partial' => 1];
        return $rank[$a['severity']] <=> $rank[$b['severity']];
    });

    return $matches;
}

/**
 * @return list<array{severity: string, text: string}>
 */
function application_dnr_match_lines(array $matches): array
{
    if ($matches === []) {
        return [];
    }

    $lines = [];
    $seen = [];
    foreach ($matches as $match) {
        $person = (string)($match['person_name'] ?? '');
        $dnrName = (string)($match['dnr_name'] ?? '');
        $role = (string)($match['role'] ?? '');
        $severity = (string)($match['severity'] ?? 'partial');
        $label = $person;
        if ($role === 'other_tenant' && $person !== '') {
            $label = __(':name (other tenant)', [':name' => $person]);
        }

        $key = $severity . '|' . mb_strtolower($label) . '|' . mb_strtolower($dnrName);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;

        if ($severity === 'exact') {
            $text = __('Possible exact match on Do Not Rent list: :person matches ":dnr".', [
                ':person' => $label,
                ':dnr' => $dnrName,
            ]);
        } else {
            $text = __('Possible partial match on Do Not Rent list: :person matches ":dnr".', [
                ':person' => $label,
                ':dnr' => $dnrName,
            ]);
        }

        $lines[] = ['severity' => $severity, 'text' => $text];
    }

    return $lines;
}

function application_dnr_match_summary(array $matches): ?string
{
    $lines = application_dnr_match_lines($matches);
    if ($lines === []) {
        return null;
    }

    return implode("\n", array_column($lines, 'text'));
}

function application_dnr_highest_severity(array $matches): ?string
{
    foreach ($matches as $match) {
        if (($match['severity'] ?? null) === 'exact') {
            return 'exact';
        }
    }
    foreach ($matches as $match) {
        if (($match['severity'] ?? null) === 'partial') {
            return 'partial';
        }
    }
    return null;
}

/** Property-scoped events whose recipients are the manager (or landlord fallback). */
function propertyNotificationEvents(): array
{
    return ['new_application', 'new_guest_chat', 'guest_chat_reply'];
}

/**
 * Roles that can receive each notification event.
 *
 * Mirrors the recipient helpers in this file so the settings matrix only
 * offers toggles that can actually take effect.
 *
 * @return list<string>
 */
function notificationEventAllowedRoles(string $event): array
{
    if (in_array($event, propertyNotificationEvents(), true)) {
        return ['property_manager', 'landlord'];
    }

    return match ($event) {
        'preventive_maintenance_scheduled' => ['property_manager', 'maintenance'],
        'staff_welcome' => ['admin', 'landlord', 'property_manager', 'maintenance'],
        'tenant_welcome' => ['tenant'],
        'ticket_internal_comment' => ['admin', 'landlord', 'property_manager', 'maintenance'],
        default => ['admin', 'landlord', 'property_manager', 'maintenance', 'tenant'],
    };
}

function notification_setting_hidden(string $event, string $role): bool
{
    return !in_array($role, notificationEventAllowedRoles($event), true);
}

function notificationEventLabels(): array
{
    return [
        'ticket_assigned' => __('Ticket Assigned'),
        'ticket_created' => __('Ticket Created'),
        'ticket_comment' => __('Ticket Comment'),
        'ticket_internal_comment' => __('Internal Comments on Tickets'),
        'new_message' => __('New Message'),
        'ticket_status_updated' => __('Ticket Status Updated'),
        'document_uploaded' => __('Document Uploaded'),
        'staff_welcome' => __('Staff Welcome'),
        'tenant_welcome' => __('Tenant Welcome'),
        'password_reset' => __('Password Reset'),
        'onboarding' => __('Onboarding'),
        'new_application' => __('New Application'),
        'new_guest_chat' => __('New Guest Chat'),
        'guest_chat_reply' => __('Guest Chat Reply'),
        'preventive_maintenance_scheduled' => __('Preventive Maintenance Scheduled'),
    ];
}

function inappNotificationMode(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'inapp_notification_mode'");
        $mode = (string)($row['value'] ?? 'default');
        return in_array($mode, ['default', 'custom'], true) ? $mode : 'default';
    } catch (\Throwable $e) {
        return 'default';
    }
}

function emailNotificationMode(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'notification_mode'");
        $mode = (string)($row['value'] ?? 'default');
        return in_array($mode, ['default', 'custom'], true) ? $mode : 'default';
    } catch (\Throwable $e) {
        return 'default';
    }
}

/**
 * Whether a role should receive a notification event on a channel.
 * Single preference check shared by email and in-app notifications.
 */
function shouldNotify(string $event, string $role, string $channel): bool
{
    if (!in_array($channel, ['email', 'inapp'], true)) {
        return false;
    }
    if (notification_setting_hidden($event, $role)) {
        return false;
    }
    $mode = $channel === 'email' ? emailNotificationMode() : inappNotificationMode();
    $table = $channel === 'email' ? 'notification_events' : 'inapp_notification_events';
    try {
        if ($mode === 'custom') {
            $row = \App\Core\Database::fetch(
                "SELECT 1 FROM {$table} WHERE event = ? AND role = ?",
                [$event, $role]
            );
            return $row !== null;
        }
    } catch (\Throwable $e) {
        // Fall back to defaults if the table is not available yet.
    }
    return in_array($role, defaultNotifications()[$event] ?? [], true);
}

function shouldNotifyEmail(string $event, string $role): bool
{
    return shouldNotify($event, $role, 'email');
}

function shouldNotifyInApp(string $event, string $role): bool
{
    return shouldNotify($event, $role, 'inapp');
}

/**
 * Insert an in-app notification for an already-resolved recipient row from
 * notificationRecipients(). Skips the per-recipient user lookup and role
 * re-check that notifyInApp() performs for direct callers.
 *
 * @param array<string, mixed> $recipient
 */
function notifyInAppResolved(array $recipient, string $event, string $data, ?string $type = null): bool
{
    try {
        $userId = (int)($recipient['id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }
        \App\Core\Database::execute(
            "INSERT INTO notifications (user_id, type, data, created_at) VALUES (?, ?, ?, NOW())",
            [$userId, $type ?? $event, $data]
        );
        log_activity('notifications.sent', "In-app notification '{$event}' sent to user #{$userId}");
        return true;
    } catch (\Throwable $e) {
        \App\Core\Logger::error('In-app notification failed: ' . $e->getMessage());
        return false;
    }
}

function notifyInApp(int $userId, string $event, string $data, ?string $type = null, ?string $roleOverride = null): void
{
    try {
        $user = \App\Core\Database::fetch("SELECT role, secondary_roles FROM users WHERE id = ? AND archived_at IS NULL", [$userId]);
        if (!$user) {
            return;
        }

        $allowed = false;
        if ($roleOverride !== null && shouldNotifyInApp($event, $roleOverride)) {
            $allowed = true;
        } else {
            foreach (effective_roles($user) as $role) {
                if (shouldNotifyInApp($event, $role)) {
                    $allowed = true;
                    break;
                }
            }
        }
        if (!$allowed) {
            return;
        }

        \App\Core\Database::execute(
            "INSERT INTO notifications (user_id, type, data, created_at) VALUES (?, ?, ?, NOW())",
            [$userId, $type ?? $event, $data]
        );
        log_activity('notifications.sent', "In-app notification '{$event}' sent to user #{$userId}");
    } catch (\Throwable $e) {
        \App\Core\Logger::error('In-app notification failed: ' . $e->getMessage());
    }
}

/**
 * Resolve every recipient for a notification event and channel.
 *
 * Scope is described by $context:
 *  - ticket_id: active tenants (unless include_tenants=false), the property
 *    manager or landlord fallback, company maintenance staff, and admins.
 *  - property_id: property events go to the manager, or the landlord when no
 *    manager is set. Preventive-maintenance events go to every user with
 *    property access whose role can receive the event (manager, maintenance,
 *    admins/landlords with a qualifying secondary role).
 *  - user_ids: explicit recipients (welcome/password-reset style events).
 *  - exclude_user_ids: user ids to omit from the result.
 *
 * A user is included when one of their effective roles (the scoped structural
 * role first, when there is one) is allowed for the event and opted in on the
 * channel. Each user appears once with the strongest qualifying role.
 *
 * @param array<string, mixed> $context
 * @return list<array{id:int,name:string,email:string,role:string,qualifying_role:string}>
 */
function notificationRecipients(string $event, string $channel, array $context = []): array
{
    if (!in_array($channel, ['email', 'inapp'], true)) {
        \App\Core\Logger::warning('notificationRecipients: unknown channel');
        return [];
    }

    $allowedRoles = notificationEventAllowedRoles($event);
    $propertyId = (int)($context['property_id'] ?? 0);
    $ticketId = (int)($context['ticket_id'] ?? 0);
    $includeTenants = (bool)($context['include_tenants'] ?? true);
    $explicitIds = array_values(array_unique(array_filter(
        array_map('intval', is_array($context['user_ids'] ?? null) ? $context['user_ids'] : []),
        static fn(int $id): bool => $id > 0
    )));
    $excludeIds = array_fill_keys(array_values(array_unique(array_filter(
        array_map('intval', is_array($context['exclude_user_ids'] ?? null) ? $context['exclude_user_ids'] : []),
        static fn(int $id): bool => $id > 0
    ))), true);

    try {
        /** @var array<int, ?string> $preferredRoleByUser */
        $preferredRoleByUser = [];
        /** @var list<int> $candidateIds */
        $candidateIds = [];
        $addCandidate = static function (int $id, ?string $preferredRole = null) use (&$candidateIds, &$preferredRoleByUser): void {
            if ($id <= 0) {
                return;
            }
            if (!in_array($id, $candidateIds, true)) {
                $candidateIds[] = $id;
            }
            if ($preferredRole !== null && !array_key_exists($id, $preferredRoleByUser)) {
                $preferredRoleByUser[$id] = $preferredRole;
            }
        };

        $pmScope = false;
        $property = null;
        $tenantOnlyAllowed = [];

        if ($ticketId > 0) {
            $ticket = \App\Core\Database::fetch(
                "SELECT t.id, t.property_id, p.property_manager_id, p.landlord_id, p.company_id
                 FROM tickets t
                 LEFT JOIN properties p ON p.id = t.property_id
                 WHERE t.id = ?",
                [$ticketId]
            );
            if ($ticket === null) {
                return [];
            }
            $propertyId = (int)($ticket['property_id'] ?? 0);
            $companyId = (int)($ticket['company_id'] ?? 0);

            if ($includeTenants && $propertyId > 0) {
                $tenants = \App\Core\Database::fetchAll(
                    "SELECT DISTINCT u.id, u.name, u.email, u.role, u.secondary_roles
                     FROM property_tenant pt
                     JOIN users u ON u.id = pt.tenant_id
                     WHERE pt.property_id = ? AND pt.moved_out_at IS NULL AND u.archived_at IS NULL",
                    [$propertyId]
                );
                foreach ($tenants as $tenant) {
                    if (is_tenant_user($tenant)) {
                        $addCandidate((int)$tenant['id']);
                        $tenantOnlyAllowed[(int)$tenant['id']] = true;
                    }
                }
            }

            if ($propertyId > 0) {
                $managerId = (int)($ticket['property_manager_id'] ?? 0);
                $landlordId = (int)($ticket['landlord_id'] ?? 0);
                $recipientId = $managerId > 0 ? $managerId : $landlordId;
                $recipientRole = $managerId > 0 ? 'property_manager' : 'landlord';
                $addCandidate($recipientId, $recipientRole);
            }

            if ($companyId > 0) {
                foreach (companyMaintenanceUserIds($companyId) as $userId) {
                    $addCandidate($userId);
                }
            }

            foreach (\App\Core\Access::adminIds() as $adminId) {
                $addCandidate((int)$adminId);
            }
        } elseif ($propertyId > 0) {
            $property = \App\Core\Database::fetch(
                "SELECT id, company_id, property_manager_id, landlord_id FROM properties WHERE id = ? AND archived_at IS NULL",
                [$propertyId]
            );
            if ($property === null) {
                return [];
            }
            $managerId = (int)($property['property_manager_id'] ?? 0);
            $landlordId = (int)($property['landlord_id'] ?? 0);
            $recipientId = $managerId > 0 ? $managerId : $landlordId;
            $recipientRole = $managerId > 0 ? 'property_manager' : 'landlord';

            if ($event === 'preventive_maintenance_scheduled') {
                $pmScope = true;
                $addCandidate($recipientId);
                if ($landlordId > 0) {
                    $addCandidate($landlordId);
                }
                $maintenanceRows = \App\Core\Database::fetchAll(
                    "SELECT u.id
                     FROM users u
                     WHERE u.archived_at IS NULL
                       AND (
                           u.role = 'maintenance'
                           OR FIND_IN_SET('maintenance', REPLACE(COALESCE(u.secondary_roles, ''), ' ', '')) > 0
                       )"
                );
                foreach ($maintenanceRows as $row) {
                    $addCandidate((int)$row['id']);
                }
                foreach (\App\Core\Access::adminIds() as $adminId) {
                    $addCandidate((int)$adminId);
                }
            } else {
                $addCandidate($recipientId, $recipientRole);
            }
        } else {
            foreach ($explicitIds as $id) {
                $addCandidate($id);
            }
        }

        if ($candidateIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($candidateIds), '?'));
        $users = \App\Core\Database::fetchAll(
            "SELECT id, name, email, role, secondary_roles
             FROM users
             WHERE archived_at IS NULL AND id IN ({$placeholders})",
            $candidateIds
        );
        $usersById = [];
        foreach ($users as $user) {
            $usersById[(int)$user['id']] = $user;
        }

        $recipients = [];
        foreach ($candidateIds as $candidateId) {
            if (isset($excludeIds[$candidateId]) || !isset($usersById[$candidateId])) {
                continue;
            }
            $user = $usersById[$candidateId];
            $isTicketTenant = isset($tenantOnlyAllowed[$candidateId]);
            $isScopedLookup = $ticketId > 0 || $propertyId > 0;
            if ($isScopedLookup && !$isTicketTenant && is_tenant_only_user($user)) {
                continue;
            }
            if ($pmScope && !user_can_access_property($user, $property)) {
                continue;
            }

            $preferred = $preferredRoleByUser[$candidateId] ?? null;
            $qualifyingRole = null;
            $roleCandidates = [];
            if ($preferred !== null && in_array($preferred, $allowedRoles, true)) {
                // Property/ticket scoped staff are governed first by their scoped role.
                $roleCandidates[] = $preferred;
            }
            $effective = effective_roles($user);
            usort($effective, static fn(string $a, string $b): int => role_rank($a) <=> role_rank($b));
            foreach ($effective as $role) {
                if (in_array($role, $allowedRoles, true)) {
                    $roleCandidates[] = $role;
                }
            }
            foreach (array_unique($roleCandidates) as $role) {
                if (shouldNotify($event, $role, $channel)) {
                    $qualifyingRole = $role;
                    break;
                }
            }
            if ($qualifyingRole === null) {
                continue;
            }

            $recipients[] = [
                'id' => $candidateId,
                'name' => (string)($user['name'] ?? ''),
                'email' => (string)($user['email'] ?? ''),
                'role' => (string)($user['role'] ?? ''),
                'qualifying_role' => $qualifyingRole,
            ];
        }

        return $recipients;
    } catch (\Throwable $e) {
        \App\Core\Logger::error('Notification recipient lookup failed: ' . $e->getMessage());
        return [];
    }
}

/**
 * User ids for active maintenance staff attached to a company.
 *
 * @return list<int>
 */
function companyMaintenanceUserIds(int $companyId): array
{
    $rows = \App\Core\Database::fetchAll(
        "SELECT DISTINCT u.id
         FROM company_user cu
         JOIN users u ON u.id = cu.user_id
         WHERE cu.company_id = ? AND u.archived_at IS NULL
           AND (
               u.role = 'maintenance'
               OR FIND_IN_SET('maintenance', REPLACE(COALESCE(u.secondary_roles, ''), ' ', '')) > 0
           )",
        [$companyId]
    );
    return array_map(static fn(array $row): int => (int)$row['id'], $rows);
}

/**
 * Recipients for a property-scoped notification.
 *
 * @return list<array{id:int,name:string,email:string,role:string,qualifying_role:string}>
 */
function propertyNotificationRecipients(int $propertyId, string $event, string $channel): array
{
    return notificationRecipients($event, $channel, ['property_id' => $propertyId]);
}

/**
 * Recipients for a ticket-scoped notification.
 *
 * @return list<array{id:int,name:string,email:string,role:string,qualifying_role:string}>
 */
function ticketNotificationRecipients(int $ticketId, string $event, bool $includeTenants = true, string $channel = 'inapp'): array
{
    return notificationRecipients($event, $channel, [
        'ticket_id' => $ticketId,
        'include_tenants' => $includeTenants,
    ]);
}

/**
 * Send an in-app notification to ticket-scoped recipients.
 */
function notifyTicketInApp(int $ticketId, string $event, string $data, ?int $excludeUserId = null, bool $includeTenants = true): void
{
    foreach (ticketNotificationRecipients($ticketId, $event, $includeTenants) as $recipient) {
        $userId = $recipient['id'];
        if ($excludeUserId !== null && $userId === $excludeUserId) {
            continue;
        }
        notifyInAppResolved($recipient, $event, $data);
    }
}

/** Allowed preventive-maintenance interval keys and their labels. */
function preventiveMaintenanceIntervalOptions(): array
{
    return [
        'biweekly' => __('Every 2 weeks'),
        'monthly' => __('Monthly'),
        '3_months' => __('Every 3 months'),
        '6_months' => __('Every 6 months'),
        'annually' => __('Annually'),
        'biannually' => __('Every 2 years'),
    ];
}

/** Compute a next service date (Y-m-d) from a base date and interval key. */
function preventiveMaintenanceNextDate(string $baseDate, string $interval): ?string
{
    $baseDate = trim($baseDate);
    $interval = trim($interval);
    if ($baseDate === '' || $interval === '') {
        return null;
    }
    try {
        $dt = new \DateTime($baseDate);
    } catch (\Throwable $e) {
        return null;
    }
    switch ($interval) {
        case 'biweekly':
            $dt->modify('+2 weeks');
            break;
        case 'monthly':
            $dt->modify('+1 month');
            break;
        case '3_months':
            $dt->modify('+3 months');
            break;
        case '6_months':
            $dt->modify('+6 months');
            break;
        case 'annually':
            $dt->modify('+1 year');
            break;
        case 'biannually':
            $dt->modify('+2 years');
            break;
        default:
            return null;
    }
    return $dt->format('Y-m-d');
}

/**
 * Recipients for preventive-maintenance scheduled reminders.
 * Includes property managers and maintenance staff who can access the property.
 * Tenant-only accounts are excluded. Respects per-channel notification settings.
 *
 * @return array<int, array{id:int,role:string,qualifying_role:string,email:string,name:string}>
 */
function preventiveMaintenanceRecipients(int $propertyId, string $event, string $channel): array
{
    return notificationRecipients($event, $channel, ['property_id' => $propertyId]);
}

function site_url(): string
{
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'site_url'");
        if ($row && !empty($row['value'])) {
            $configured = rtrim(trim((string)$row['value']), '/');
            if ($configured !== '') {
                return $configured;
            }
        }
    } catch (\Throwable $e) {
    }

    // Fallback for backward compatibility (including HA ingress / regular Docker
    // installs where site_url is not explicitly configured).
    $forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
    if (is_string($forwardedProto) && $forwardedProto !== '') {
        $forwardedProto = strtolower(trim(explode(',', $forwardedProto)[0]));
    } else {
        $forwardedProto = '';
    }
    if ($forwardedProto === 'https' || $forwardedProto === 'http') {
        $scheme = $forwardedProto;
    } else {
        $https = $_SERVER['HTTPS'] ?? '';
        $scheme = (!empty($https) && strtolower((string)$https) !== 'off') ? 'https' : 'http';
    }

    $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
    $host = trim((string)$host);
    // Conservative sanitization: allow normal host[:port] characters only.
    if ($host === '' || !preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        $host = 'localhost';
    }

    return $scheme . '://' . $host;
}

function db_timestamp_epoch(?string $datetime): ?int
{
    if (!$datetime) {
        return null;
    }
    try {
        return (new \DateTime($datetime, new \DateTimeZone('UTC')))->getTimestamp();
    } catch (\Throwable $e) {
        return null;
    }
}

function display_time(?string $datetime, string $format = 'M j, Y g:i A'): string
{
    if (!$datetime) {
        return '';
    }
    try {
        $dt = new \DateTime($datetime, new \DateTimeZone('UTC'));
        $dt->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        return $dt->format($format);
    } catch (\Throwable $e) {
        return h($datetime);
    }
}

function pagination_default_per_page(): int
{
    return 25;
}

/**
 * Normalize list pagination input.
 *
 * @param array<string,mixed>|null $source
 * @return array{page:int,per_page:int,offset:int,allowed:list<int>,default:int}
 */
function pagination_input($source = null, ?int $defaultPerPage = null): array
{
    $source = is_array($source) ? $source : $_GET;
    $defaultPerPage = $defaultPerPage ?? pagination_default_per_page();
    $allowed = [10, 25, 50, 100];
    if (!in_array($defaultPerPage, $allowed, true)) {
        $defaultPerPage = pagination_default_per_page();
    }
    $perPage = (int)($source['per_page'] ?? $defaultPerPage);
    if (!in_array($perPage, $allowed, true)) {
        $perPage = $defaultPerPage;
    }
    $page = (int)($source['page'] ?? 1);
    if ($page < 1) {
        $page = 1;
    }
    return [
        'page' => $page,
        'per_page' => $perPage,
        'offset' => ($page - 1) * $perPage,
        'allowed' => $allowed,
        'default' => $defaultPerPage,
    ];
}

/**
 * @param array{page:int,per_page:int,offset:int,allowed:list<int>,default?:int} $input
 * @param array<string,mixed> $query
 * @return array<string,mixed>
 */
function pagination_meta(array $input, int $total, string $baseUrl, array $query = []): array
{
    $perPage = max(1, (int)$input['per_page']);
    $defaultPerPage = max(1, (int)($input['default'] ?? pagination_default_per_page()));
    $totalPages = max(1, (int)ceil(max(0, $total) / $perPage));
    $page = min(max(1, (int)$input['page']), $totalPages);
    return [
        'page' => $page,
        'perPage' => $perPage,
        'defaultPerPage' => $defaultPerPage,
        'offset' => ($page - 1) * $perPage,
        'total' => max(0, $total),
        'totalPages' => $totalPages,
        'baseUrl' => $baseUrl,
        'query' => $query,
        'perPageOptions' => $input['allowed'],
    ];
}

/** @param array<string,mixed> $user */
function application_unseen_count_for_user(array $user): int
{
    if (!can('applications.view') || !applications_enabled()) {
        return 0;
    }
    try {
        if (is_admin_user($user)) {
            $row = \App\Core\Database::fetch(
                "SELECT COUNT(*) AS cnt FROM tenant_applications WHERE archived_at IS NULL AND seen_at IS NULL"
            );
        } else {
            [$scopeSql, $params] = property_scope_sql($user, 'p');
            $row = \App\Core\Database::fetch(
                "SELECT COUNT(*) AS cnt
                 FROM tenant_applications a
                 LEFT JOIN properties p ON p.id = a.property_id
                 WHERE a.archived_at IS NULL AND a.seen_at IS NULL AND {$scopeSql}",
                $params
            );
        }
        return (int)($row['cnt'] ?? 0);
    } catch (\Throwable $e) {
        return 0;
    }
}

/** @param array<string,mixed> $user */
function preventive_maintenance_badge_for_user(array $user): ?string
{
    if (!can('preventive_maintenance.access') || !is_staff_access_user($user)) {
        return null;
    }
    try {
        $params = [];
        $where = "pm.archived_at IS NULL AND p.archived_at IS NULL";
        if (!is_admin_user($user)) {
            $ids = accessible_property_ids($user);
            if ($ids === []) {
                return null;
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $where .= " AND pm.property_id IN ({$placeholders})";
            $params = $ids;
        }
        $rows = \App\Core\Database::fetchAll(
            "SELECT pm.next_service_date
             FROM preventive_maintenance_items pm
             JOIN properties p ON p.id = pm.property_id
             WHERE {$where}",
            $params
        );
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+14 days'));
        $hasYellow = false;
        foreach ($rows as $row) {
            $next = (string)($row['next_service_date'] ?? '');
            if ($next === '') {
                continue;
            }
            if ($next < $today) {
                return 'red';
            }
            if ($next <= $soon) {
                $hasYellow = true;
            }
        }
        return $hasYellow ? 'yellow' : null;
    } catch (\Throwable $e) {
        return null;
    }
}

/**
 * Property icon/status state, matching the indicator shown on /properties.
 *
 * @param array<string,mixed> $property
 * @param array<string,mixed> $user
 */
function property_indicator_state(array $property, array $user): string
{
    $rentUnpaid = in_array($property['rent_status'] ?? null, ['unpaid', 'partial'], true);
    $occupied = !isset($property['tenants_count']) || ((int)$property['tenants_count'] > 0) || is_tenant_only_user($user);
    if (!empty($property['listed'])) {
        return 'yellow';
    }
    if ($occupied && $rentUnpaid) {
        return 'yellow';
    }
    if ($occupied) {
        return 'green';
    }
    return 'red';
}

/** @param array<string,mixed> $user */
function property_status_badge_for_user(array $user): ?string
{
    if (!can('properties.access')) {
        return null;
    }
    try {
        $baseQuery = "p.*, " . \App\Core\Tenancy::tenantCountSql('p') . " as tenants_count";
        if (is_tenant_only_user($user)) {
            $properties = \App\Core\Database::fetchAll(
                "SELECT {$baseQuery} FROM properties p
                 JOIN property_tenant pt ON pt.property_id = p.id
                 WHERE pt.tenant_id = ? AND pt.moved_out_at IS NULL AND p.archived_at IS NULL",
                [(int)($user['id'] ?? 0)]
            );
        } elseif (is_admin_user($user)) {
            $properties = \App\Core\Database::fetchAll(
                "SELECT {$baseQuery} FROM properties p WHERE p.archived_at IS NULL"
            );
        } else {
            [$scope, $params] = property_scope_sql($user, 'p');
            $properties = \App\Core\Database::fetchAll(
                "SELECT {$baseQuery} FROM properties p WHERE {$scope} AND p.archived_at IS NULL",
                $params
            );
        }

        $hasYellow = false;
        foreach ($properties as $property) {
            $hasActiveTenants = ((int)($property['tenants_count'] ?? 0) > 0) || is_tenant_only_user($user);
            $rentAmount = (float)($property['rent_amount'] ?? 0);
            if ($hasActiveTenants && $rentAmount > 0) {
                $status = \App\Core\RentLedger::status((int)$property['id'], $property);
                $property['rent_status'] = $status['status'] ?? null;
            } else {
                $property['rent_status'] = null;
            }

            $state = property_indicator_state($property, $user);
            if ($state === 'red') {
                return 'red';
            }
            if ($state === 'yellow') {
                $hasYellow = true;
            }
        }
        return $hasYellow ? 'yellow' : null;
    } catch (\Throwable $e) {
        return null;
    }
}

/**
 * @return list<string>
 */
function guest_chat_blocked_email_patterns(): array
{
    $defaults = ['*@checkform.email', '*@*.test', '*@example.*'];
    try {
        $row = \App\Core\Database::fetch("SELECT `value` FROM settings WHERE `key` = 'guest_chat_blocked_emails'");
    } catch (\Throwable $e) {
        return $defaults;
    }
    if (!$row || !array_key_exists('value', $row)) {
        return $defaults;
    }

    $decoded = json_decode((string)($row['value'] ?? ''), true);
    if (!is_array($decoded)) {
        return $defaults;
    }

    $out = [];
    foreach ($decoded as $pattern) {
        if (!is_string($pattern)) {
            continue;
        }
        $pattern = normalize_blocked_email_pattern($pattern);
        if ($pattern === '' || in_array($pattern, $out, true)) {
            continue;
        }
        $out[] = $pattern;
    }
    return $out;
}

function normalize_blocked_email_pattern(string $pattern): string
{
    return strtolower(trim($pattern));
}

function blocked_email_pattern_matches(string $pattern, string $email): bool
{
    $pattern = normalize_blocked_email_pattern($pattern);
    $email = strtolower(trim($email));
    if ($pattern === '' || $email === '') {
        return false;
    }

    $regex = '/^' . str_replace('\\*', '.*', preg_quote($pattern, '/')) . '$/i';
    return preg_match($regex, $email) === 1;
}

function is_blocked_contact_email(string $email): bool
{
    $email = strtolower(trim($email));
    foreach (guest_chat_blocked_email_patterns() as $pattern) {
        if (blocked_email_pattern_matches($pattern, $email)) {
            return true;
        }
    }
    return false;
}
