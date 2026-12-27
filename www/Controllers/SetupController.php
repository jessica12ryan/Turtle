<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Validator;

class SetupController
{
    public function create(): void
    {
        if (setup_is_complete()) {
            if (Auth::instance()->check()) {
                redirect('/home');
            }
            redirect('/login');
        }

        $timezones = \DateTimeZone::listIdentifiers();
        $selectedTz = 'America/New_York';

        $tzByCountry = [];
        foreach (['CA', 'US'] as $c) {
            $tzByCountry[$c] = \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, $c);
        }
        $tzByCountry['generic'] = \DateTimeZone::listIdentifiers(\DateTimeZone::UTC);

        $draft = (array)($_SESSION['setup_draft'] ?? []);
        if (!empty($draft) && empty($_SESSION['_old'])) {
            $_SESSION['_old'] = $draft;
        }
        $startStep = (int)($_GET['step'] ?? ($_SESSION['setup_draft_step'] ?? 1));
        if ($startStep < 1 || $startStep > 5) {
            $startStep = 1;
        }
        unset($_SESSION['setup_draft_step']);

        $mailOauthConnected = \App\Core\GoogleOAuth::isConnected();
        $mailOauthRedirectUri = \App\Core\GoogleOAuth::redirectUri();
        $mailOauth = [
            'mail_auth_mode' => 'password',
            'mail_oauth_client_id' => '',
            'mail_oauth_client_secret' => '',
            'mail_oauth_email' => '',
            'mail_oauth_refresh_token' => '',
        ];
        try {
            $rows = \App\Core\Database::fetchAll(
                "SELECT `key`, `value` FROM settings WHERE `key` IN ('mail_auth_mode','mail_oauth_client_id','mail_oauth_client_secret','mail_oauth_email','mail_oauth_refresh_token')"
            );
            foreach ($rows as $row) {
                $k = (string)($row['key'] ?? '');
                if (array_key_exists($k, $mailOauth)) {
                    $mailOauth[$k] = (string)($row['value'] ?? '');
                }
            }
        } catch (\Throwable $e) {
            // Fresh setup - DB/settings may be unavailable.
        }

        $view = new View();
        $view->layout('layouts/guest', ['title' => 'Setup']);
        $view->render('setup/create', compact(
            'timezones',
            'selectedTz',
            'tzByCountry',
            'startStep',
            'mailOauthConnected',
            'mailOauthRedirectUri',
            'mailOauth'
        ));
    }

    public function store(): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirect('/setup');
        }
        try {
            if (setup_is_complete()) {
                if (Auth::instance()->check()) {
                    redirect('/home');
                }
                redirect('/login');
            }

            $validator = new Validator();
            if (
                !$validator->validate($_POST, [
                'name' => 'required|max:255',
                'email' => 'required|email|unique:users,email',
                'password' => 'required|min:8|confirmed',
                ])
            ) {
                $_SESSION['_errors'] = $validator->errors();
                $_SESSION['_old'] = safe_old_input($_POST);
                redirect('/setup');
            }
        } catch (\Throwable $e) {
            \App\Core\Logger::error('SetupController::store (validation): ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            throw $e;
        }

        try {
            // Handle logo upload before seed (file must be uploaded early)
            $logoPath = '';
            $keepDefault = !empty($_POST['logo_default']);
            if (!$keepDefault && isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
                $logoSize = (int) ($_FILES['logo']['size'] ?? 0);
                $actualLogoSize = @filesize($_FILES['logo']['tmp_name']);
                if ($logoSize > 5 * 1024 * 1024 || $actualLogoSize === false || $actualLogoSize > 5 * 1024 * 1024) {
                    flash('error', __('Logo must be smaller than 5 MB.'));
                    redirect('/setup');
                }
                $prepared = prepare_image_upload($_FILES['logo']);
                if ($prepared !== null) {
                    // Extension comes from the detected/converted MIME: this
                    // file is written inside the web root.
                    $filename = 'logo.' . $prepared['ext'];
                    $uploadDir = base_path('www/assets/uploads/logo/');
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    if (store_image_upload($prepared, $uploadDir . $filename)) {
                        $logoPath = 'assets/uploads/logo/' . $filename;
                    }
                }
            }

            // Create admin account
            Database::insert(
                "INSERT INTO users (name, email, password, role, theme, must_change_password, created_at, updated_at) VALUES (?, ?, ?, 'admin', 'system', 0, NOW(), NOW())",
                [$_POST['name'], $_POST['email'], password_hash($_POST['password'], PASSWORD_DEFAULT)]
            );

            // Optionally seed sample data
            if (!empty($_POST['load_sample_data'])) {
                $seedFile = base_path('database/seed.sql');
                if (file_exists($seedFile)) {
                    // Quote-aware splitting: semicolons inside sample text must
                    // not break statements. A failure aborts setup loudly.
                    \App\Core\Database::executeSql((string)file_get_contents($seedFile));
                }
            }

            // Save site name (after seed to prevent seed data from overwriting)
            $siteName = trim($_POST['site_name'] ?? '');
            if ($siteName === '') {
                $siteName = 'Turtle';
            }
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('site_name', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$siteName, $siteName]
            );

            // Save site URL
            $siteUrl = trim($_POST['site_url'] ?? '');
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('site_url', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$siteUrl, $siteUrl]
            );

            // Save logo path
            if ($keepDefault) {
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES ('logo_path', '') ON DUPLICATE KEY UPDATE `value` = ''",
                    []
                );
            } elseif ($logoPath !== '') {
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES ('logo_path', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                    [$logoPath, $logoPath]
                );
            }

            // Save timezone
            $allowedTz = \DateTimeZone::listIdentifiers();
            $tz = $_POST['timezone'] ?? '';
            if (!in_array($tz, $allowedTz)) {
                $tz = 'America/New_York';
            }
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('timezone', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$tz, $tz]
            );

            // Save default country
            $country = $_POST['default_country'] ?? 'US';
            if (!in_array($country, ['CA', 'US'])) {
                $country = 'US';
            }
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('default_country', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$country, $country]
            );

            // Save NTP server
            $ntpServer = trim($_POST['ntp_server'] ?? '');
            if ($ntpServer === '') {
                $ntpServer = 'time.gov';
            }
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('ntp_server', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$ntpServer, $ntpServer]
            );

            // Save default language
            $lang = $_POST['default_language'] ?? 'en';
            if (!in_array($lang, ['en', 'fr', 'es'])) {
                $lang = 'en';
            }
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('default_language', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$lang, $lang]
            );

            // Enable tenancy applications by default on new installs.
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('applications_enabled', '1') ON DUPLICATE KEY UPDATE `value` = `value`"
            );

            // Enable automatic updates by default on new installs (Docker/git only).
            $autoUpdatesEnabled = is_home_assistant_addon() ? '0' : '1';
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('auto_update_enabled', ?) ON DUPLICATE KEY UPDATE `value` = `value`",
                [$autoUpdatesEnabled]
            );
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('auto_update_frequency', 'immediately') ON DUPLICATE KEY UPDATE `value` = `value`"
            );
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES ('auto_update_day', 'sunday') ON DUPLICATE KEY UPDATE `value` = `value`"
            );

            // Save telemetry preference (opt-out, default ON: checkbox absent => disabled)
            \App\Core\Telemetry::setEnabled(isset($_POST['telemetry_enabled']) && $_POST['telemetry_enabled'] === '1');

            // Save mail settings
            $mailAuthMode = (string)($_POST['mail_auth_mode'] ?? 'password');
            if (!in_array($mailAuthMode, ['password', 'oauth2'], true)) {
                $mailAuthMode = 'password';
            }

            $mail = [
                'mail_host' => (string)($_POST['mail_host'] ?? 'mailpit'),
                'mail_port' => (string)($_POST['mail_port'] ?? '1025'),
                'mail_username' => (string)($_POST['mail_username'] ?? ''),
                'mail_password' => (string)($_POST['mail_password'] ?? ''),
                'mail_from_address' => (string)($_POST['mail_from_address'] ?? 'noreply@turtleapp.com'),
                'mail_from_name' => (string)($_POST['mail_from_name'] ?? 'Turtle'),
                'mail_auth_mode' => $mailAuthMode,
                'mail_oauth_client_id' => trim((string)($_POST['mail_oauth_client_id'] ?? '')),
                'mail_oauth_client_secret' => trim((string)($_POST['mail_oauth_client_secret'] ?? '')),
                'mail_oauth_email' => trim((string)($_POST['mail_oauth_email'] ?? '')),
                'mail_oauth_refresh_token' => trim((string)($_POST['mail_oauth_refresh_token'] ?? '')),
            ];

            if ($mail['mail_auth_mode'] === 'oauth2' && $mail['mail_oauth_email'] === '' && $mail['mail_username'] !== '') {
                $mail['mail_oauth_email'] = trim($mail['mail_username']);
            }

            foreach ($mail as $key => $value) {
                // Never blank out stored OAuth secrets when the form is saved without
                // retyping them (e.g. after a Google connect round-trip).
                if (in_array($key, ['mail_oauth_client_secret', 'mail_oauth_refresh_token'], true) && $value === '') {
                    continue;
                }
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?",
                    [$key, $value, $value]
                );
            }

            $newRefreshToken = $mail['mail_oauth_refresh_token'];
            if ($newRefreshToken !== '') {
                foreach (['mail_oauth_access_token', 'mail_oauth_expires_at'] as $key) {
                    Database::execute(
                        "INSERT INTO settings (`key`, `value`) VALUES (?, '') ON DUPLICATE KEY UPDATE `value` = ''",
                        [$key]
                    );
                }
            }

            // Ensure app version is present after setup (e.g. after a data reset
            // or fresh install where migrations were not run in this process).
            $appVersion = detect_app_version();
            if ($appVersion !== '' && $appVersion !== '0.0.0') {
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES ('app_version', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                    [$appVersion, $appVersion]
                );
            }

            unset($_SESSION['setup_draft'], $_SESSION['setup_draft_step'], $_SESSION['oauth_google_state'], $_SESSION['oauth_google_return']);

            Auth::instance()->login($_POST['email'], $_POST['password']);
            redirect('/home');
        } catch (\Throwable $e) {
            \App\Core\Logger::error('SetupController::store (execution): ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            throw $e; // Let the global handler render the 500 page
        }
    }

    /** @param list<string> $requiredTables @return list<string> */
    private static function missingRestoreTables(string $sqlFile, array $requiredTables): array
    {
        $missing = array_fill_keys($requiredTables, true);
        $handle = @fopen($sqlFile, 'rb');
        if ($handle === false) {
            return $requiredTables;
        }
        $buffer = '';
        try {
            while (!feof($handle) && $missing !== []) {
                $chunk = fread($handle, 65536);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $buffer .= $chunk;
                foreach (array_keys($missing) as $table) {
                    if (preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?' . preg_quote($table, '/') . '`?/i', $buffer)) {
                        unset($missing[$table]);
                    }
                }
                if (strlen($buffer) > 131072) {
                    $buffer = substr($buffer, -4096);
                }
            }
        } finally {
            fclose($handle);
        }
        return array_keys($missing);
    }

    public function restore(): void
    {
        // This endpoint exists for restoring a backup on a fresh install,
        // where there is no account to log in with yet. Once *any* active user
        // exists it must be disabled entirely: the restore drops every table
        // and executes SQL from the archive. Admins use Settings restore.
        if (!setup_is_fresh()) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirect('/setup');
        }
        if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
            flash('error', __('Please select a backup file.'));
            redirect('/setup');
        }

        $tmpPath = $_FILES['backup_file']['tmp_name'];
        $origName = $_FILES['backup_file']['name'];

        // Validate extension
        if (!str_ends_with(strtolower($origName), '.turtle')) {
            flash('error', __('Invalid backup file. Expected a .turtle file.'));
            redirect('/setup');
        }

        $dataDir = base_path('storage/app/backups/');
        if (!is_dir($dataDir)) {
            mkdir($dataDir, 0755, true);
        }
        $destPath = $dataDir . uniqid('restore_') . '.turtle';
        move_uploaded_file($tmpPath, $destPath);

        $zip = new \ZipArchive();
        if ($zip->open($destPath) !== true) {
            unlink($destPath);
            flash('error', __('Could not open backup archive.'));
            redirect('/setup');
        }

        $archiveError = backup_archive_validate($zip);
        if ($archiveError !== null) {
            $zip->close();
            unlink($destPath);
            flash('error', $archiveError);
            redirect('/setup');
        }

        // Extract SQL dump to a temp file (avoid loading the full dump into memory).
        $stream = $zip->getStream('database.sql');
        if ($stream === false) {
            $zip->close();
            unlink($destPath);
            flash('error', __('Backup file is missing database.sql.'));
            redirect('/setup');
        }

        $sqlFile = $dataDir . uniqid('restore_sql_') . '.sql';
        $out = fopen($sqlFile, 'wb');
        if ($out === false) {
            fclose($stream);
            $zip->close();
            unlink($destPath);
            flash('error', __('Could not prepare backup restore.'));
            redirect('/setup');
        }
        stream_copy_to_stream($stream, $out);
        fclose($out);
        fclose($stream);

        $requiredTables = ['settings', 'users', 'properties', 'payments'];
        $missingTables = self::missingRestoreTables($sqlFile, $requiredTables);
        if ($missingTables !== []) {
            @unlink($sqlFile);
            $zip->close();
            unlink($destPath);
            flash('error', __('Invalid backup file: required table :table is missing.', [':table' => $missingTables[0]]));
            redirect('/setup');
        }

        $db = Database::instance()->getConnection();
        $snapshotFile = $dataDir . uniqid('restore_snapshot_') . '.sql';
        try {
            \App\Core\Database::dumpSqlToFile($snapshotFile);
        } catch (\Throwable $e) {
            @unlink($sqlFile);
            @unlink($snapshotFile);
            $zip->close();
            unlink($destPath);
            \App\Core\Logger::error('Setup restore snapshot failed: ' . $e->getMessage());
            flash('error', __('Could not prepare backup restore.'));
            redirect('/setup');
        }
        try {
            $db->exec("SET FOREIGN_KEY_CHECKS = 0");
            $tables = $db->query("SHOW TABLES")->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $db->exec("DROP TABLE IF EXISTS `$table`");
            }

            // Quote-aware streaming; abort on the first failing statement.
            \App\Core\Database::executeSqlFile($sqlFile);
            $db->exec("SET FOREIGN_KEY_CHECKS = 1");
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Setup restore error, replaying snapshot: ' . $e->getMessage());
            try {
                $db->exec("SET FOREIGN_KEY_CHECKS = 0");
                \App\Core\Database::executeSqlFile($snapshotFile);
                $db->exec("SET FOREIGN_KEY_CHECKS = 1");
            } catch (\Throwable $rollbackError) {
                \App\Core\Logger::error('Setup restore rollback failed: ' . $rollbackError->getMessage());
            }
            @unlink($sqlFile);
            @unlink($snapshotFile);
            $zip->close();
            unlink($destPath);
            flash('error', __('Database restore failed. The previous database was restored; check the error logs for details.'));
            redirect('/setup');
        }

        @unlink($sqlFile);
        @unlink($snapshotFile);
        $zip->close();
        unlink($destPath);
        // Older archives restore older schemas; migrate them to the current one.
        run_database_migrations();
        flash('success', __('Backup restored successfully. Please log in with your restored credentials.'));
        redirect('/login');
    }
}
