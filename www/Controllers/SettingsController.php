<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\LogReader;
use App\Core\View;

class SettingsController
{
    public function index(): void
    {
        $tab = $_GET['tab'] ?? 'general';
        if (!in_array($tab, ['general', 'updates', 'permissions', 'backup', 'logging', 'reset', 'applications', 'notifications', 'messenger', 'guest_chats', 'ai_assistant', 'site_policies'])) {
            $tab = 'general';
        }

        $data = ['tab' => $tab];

        if ($tab === 'general') {
            $keys = ['mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_from_address', 'mail_from_name', 'mail_auth_mode', 'mail_oauth_client_id', 'mail_oauth_client_secret', 'mail_oauth_refresh_token', 'mail_oauth_email', 'timezone', 'ntp_server', 'site_name', 'site_url', 'logo_path', 'default_country', 'default_language', 'openai_api_key', 'ai_assistant_enabled'];
            $rows = Database::fetchAll("SELECT `key`, `value` FROM settings WHERE `key` IN ('" . implode("','", $keys) . "')");
            $data['mail'] = [];
            foreach ($rows as $row) {
                $data['mail'][$row['key']] = $row['value'];
            }
            foreach ($keys as $k) {
                if (!isset($data['mail'][$k])) {
                    $data['mail'][$k] = '';
                }
            }

            $tz = $data['mail']['timezone'] ?: 'America/New_York';
            $data['timezones'] = \DateTimeZone::listIdentifiers();
            $data['selectedTz'] = $tz;
            $data['siteName'] = $data['mail']['site_name'] ?: 'Turtle';
            if (($data['mail']['mail_auth_mode'] ?? '') === '' && !empty($data['mail']['mail_oauth_refresh_token'])) {
                $data['mail']['mail_auth_mode'] = 'oauth2';
            }
            $data['mailOauthRedirectUri'] = \App\Core\GoogleOAuth::redirectUri();
            $data['mailOauthConnected'] = ($data['mail']['mail_oauth_refresh_token'] ?? '') !== '';

            $tzByCountry = [];
            foreach (['CA', 'US'] as $c) {
                $tzByCountry[$c] = \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, $c);
            }
            $tzByCountry['generic'] = \DateTimeZone::listIdentifiers(\DateTimeZone::UTC);
            $data['tzByCountry'] = $tzByCountry;
        } elseif ($tab === 'ai_assistant') {
            $keys = ['ai_assistant_enabled', 'ai_provider', 'ai_model', 'openai_api_key', 'anthropic_api_key', 'gemini_api_key', 'openrouter_api_key', 'opencode_api_key', 'opencode_base_url', 'opencode_server_password', 'opencode_server_base_url'];
            $rows = Database::fetchAll("SELECT `key`, `value` FROM settings WHERE `key` IN ('" . implode("','", $keys) . "')");
            $data['ai'] = [];
            foreach ($rows as $row) {
                $data['ai'][$row['key']] = $row['value'];
            }
            foreach ($keys as $k) {
                if (!isset($data['ai'][$k])) {
                    $data['ai'][$k] = '';
                }
            }
            $data['ai']['ai_provider'] = \App\Core\AiProviders::isValid((string)$data['ai']['ai_provider'])
                ? (string)$data['ai']['ai_provider']
                : 'openai';
            $data['aiProviders'] = \App\Core\AiProviders::all();
            if ($data['ai']['ai_model'] === '') {
                $data['ai']['ai_model'] = \App\Core\AiProviders::defaultModel((string)$data['ai']['ai_provider']);
            }
            if ($data['ai']['opencode_server_base_url'] === '') {
                $data['ai']['opencode_server_base_url'] = \App\Core\AiProviders::baseUrl('opencode_server', '');
            }
        } elseif ($tab === 'updates') {
            $latestVersion = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'latest_version'");
            $lastCheck = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_update_check'");
            $channel = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'update_channel'");
            $telemetryEnabled = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'telemetry_enabled'");
            $telemetryInstallId = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'telemetry_install_id'");
            $telemetryLastSent = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_telemetry_sent'");

            $data['currentVersion'] = current_app_version();
            $data['latestVersion'] = $latestVersion['value'] ?? '';
            $data['lastCheck'] = $lastCheck['value'] ?? '';
            $data['channel'] = $channel['value'] ?? 'stable';
            // Opt-out default ON: missing row => enabled
            $data['telemetryEnabled'] = ($telemetryEnabled['value'] ?? '1') !== '0';
            $data['telemetryInstallId'] = $telemetryInstallId['value'] ?? '';
            $data['telemetryLastSent'] = $telemetryLastSent['value'] ?? '';
            $data['isHomeAssistantAddon'] = is_home_assistant_addon();
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_enabled'");
            // Default off unless explicitly enabled/saved (setup writes explicit defaults for new installs).
            $defaultAutoUpdateEnabled = false;
            $data['autoUpdateEnabled'] = is_array($row) && array_key_exists('value', $row) ? ((string)$row['value'] === '1') : $defaultAutoUpdateEnabled;
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_frequency'");
            $freq = (string)($row['value'] ?? 'immediately');
            $data['autoUpdateFrequency'] = in_array($freq, ['immediately', 'weekly', 'biweekly', 'monthly'], true) ? $freq : 'immediately';
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_day'");
            $day = strtolower((string)($row['value'] ?? 'sunday'));
            $data['autoUpdateDay'] = in_array($day, ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'], true) ? $day : 'sunday';
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_last_attempt_at'");
            $data['autoUpdateLastAttemptAt'] = (string)($row['value'] ?? '');
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'auto_update_last_result'");
            $data['autoUpdateLastResult'] = (string)($row['value'] ?? '');
        } elseif ($tab === 'permissions') {
            $rows = Database::fetchAll("SELECT role, permission FROM role_permissions ORDER BY role, permission", []);
            $data['overrides'] = [];
            foreach ($rows as $row) {
                $data['overrides'][$row['role']][] = $row['permission'];
            }
            $data['roles'] = ['landlord', 'property_manager', 'maintenance', 'tenant'];
            $data['defaults'] = defaultPermissions();
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'permissions_mode'");
            $data['permissionsMode'] = $row['value'] ?? 'default';
        } elseif ($tab === 'notifications') {
            try {
                Database::fetchAll("SELECT 1 FROM notification_events LIMIT 1");
            } catch (\Throwable $e) {
                try {
                    \App\Core\Database::instance()->getConnection()->exec("CREATE TABLE IF NOT EXISTS notification_events (
                        event VARCHAR(100) NOT NULL,
                        role VARCHAR(50) NOT NULL,
                        PRIMARY KEY (event, role)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                } catch (\Throwable $e2) {
                    \App\Core\Logger::error('Failed to create notification_events table: ' . $e2->getMessage());
                }
            }
            $rows = Database::fetchAll("SELECT event, role FROM notification_events ORDER BY event, role", []);
            $data['notifOverrides'] = [];
            foreach ($rows as $row) {
                $data['notifOverrides'][$row['event']][] = $row['role'];
            }
            $data['notifRoles'] = ['admin', 'landlord', 'property_manager', 'maintenance', 'tenant'];
            $data['notifDefaults'] = defaultNotifications();
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'notification_mode'");
            $data['notificationMode'] = $row['value'] ?? 'default';

            try {
                Database::fetchAll("SELECT 1 FROM inapp_notification_events LIMIT 1");
            } catch (\Throwable $e) {
                try {
                    \App\Core\Database::instance()->getConnection()->exec("CREATE TABLE IF NOT EXISTS inapp_notification_events (
                        event VARCHAR(100) NOT NULL,
                        role VARCHAR(50) NOT NULL,
                        PRIMARY KEY (event, role)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                } catch (\Throwable $e2) {
                    \App\Core\Logger::error('Failed to create inapp_notification_events table: ' . $e2->getMessage());
                }
            }
            $rows = Database::fetchAll("SELECT event, role FROM inapp_notification_events ORDER BY event, role", []);
            $data['inappOverrides'] = [];
            foreach ($rows as $row) {
                $data['inappOverrides'][$row['event']][] = $row['role'];
            }
            $data['inappRoles'] = ['admin', 'landlord', 'property_manager', 'maintenance', 'tenant'];
            $data['inappDefaults'] = defaultNotifications();
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'inapp_notification_mode'");
            $data['inappMode'] = $row['value'] ?? 'default';
        } elseif ($tab === 'logging') {
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'log_level'");
            $data['logLevel'] = $row['value'] ?? 'debug';
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'activity_log_retention_days'");
            $data['logRetentionDays'] = $row['value'] ?? '365';
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'guest_chat_retention_days'");
            $data['guestChatRetentionDays'] = $row['value'] ?? '90';

            // Activity logs from DB with pagination and filters
            $conditions = [];
            $params = [];

            $includeArchived = ($_GET['include_archived'] ?? '') === '1';
            if (!$includeArchived) {
                $conditions[] = 'archived_at IS NULL';
            }

            if (!empty($_GET['action_filter'])) {
                $conditions[] = 'action = ?';
                $params[] = $_GET['action_filter'];
            }

            $userId = $_GET['user_id'] ?? '';
            if ($userId === 'system') {
                $conditions[] = 'user_id IS NULL';
            } elseif ($userId !== '' && $userId !== 'all') {
                $conditions[] = 'user_id = ?';
                $params[] = (int)$userId;
            }

            if (!empty($_GET['from_date'])) {
                $conditions[] = 'DATE(created_at) >= ?';
                $params[] = $_GET['from_date'];
            }

            if (!empty($_GET['to_date'])) {
                $conditions[] = 'DATE(created_at) <= ?';
                $params[] = $_GET['to_date'];
            }
            $data['includeArchivedLogs'] = $includeArchived;

            $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

            $countRow = Database::fetch("SELECT COUNT(*) as cnt FROM activity_logs{$where}", $params);
            $totalLogs = (int)($countRow['cnt'] ?? 0);

            $perPage = 15;
            $page = max(1, (int)($_GET['page'] ?? 1));
            $totalPages = max(1, (int)ceil($totalLogs / $perPage));
            $offset = ($page - 1) * $perPage;

            // LIMIT/OFFSET must be integers, not bound as strings (PDO with emulate off)
            $data['activityLogs'] = Database::fetchAll(
                "SELECT * FROM activity_logs{$where} ORDER BY created_at DESC LIMIT {$perPage} OFFSET {$offset}",
                $params
            );
            $data['totalLogs'] = $totalLogs;
            $data['totalPages'] = $totalPages;
            $data['currentPage'] = $page;
            $data['perPage'] = $perPage;

            // Distinct users and actions for filter dropdowns
            $data['activityUsers'] = Database::fetchAll(
                "SELECT DISTINCT user_id, user_name FROM activity_logs ORDER BY user_name"
            );
            $data['activityActions'] = Database::fetchAll(
                "SELECT DISTINCT action FROM activity_logs ORDER BY action"
            );

            // PHP, Apache and MySQL/MariaDB logs. Discovery is centralised in
            // LogReader so the page and the download endpoints see the same files.
            $phpCandidates = LogReader::phpCandidates();
            $phpEntries = LogReader::read($phpCandidates);
            $data['phpLog'] = $phpEntries[0]['lines'] ?? [];
            $data['phpLogPath'] = LogReader::primaryPath($phpCandidates);

            $data['apacheLogs'] = [];
            foreach (LogReader::read(LogReader::apacheCandidates()) as $entry) {
                $data['apacheLogs'][$entry['name']] = $entry['lines'];
            }

            $data['mysqlLogs'] = [];
            foreach (LogReader::read(LogReader::mysqlCandidates()) as $entry) {
                $data['mysqlLogs'][$entry['name']] = $entry['lines'];
            }
        }

        if ($tab === 'messenger') {
            $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'messaging_enabled'");
            $data['messagingEnabled'] = ($row['value'] ?? '1') !== '0';

            $search = trim((string)($_GET['q'] ?? ''));
            $convOffset = max(0, (int)($_GET['conv_offset'] ?? 0));
            $convLimit = 20;
            $threadLimit = 15;
            $threadBeforeId = max(0, (int)($_GET['before_id'] ?? 0));

            $conv = $this->messengerConversationPage($search, $convLimit, $convOffset);
            $conversations = $conv['items'];
            $selectedKey = (string)($_GET['conversation'] ?? '');
            if ($selectedKey === '' || !isset($conversations[$selectedKey])) {
                if ($selectedKey !== '' && $this->messengerConversationExists($selectedKey, $search)) {
                    $selectedConv = $this->messengerConversationOne($selectedKey);
                    if ($selectedConv) {
                        $conversations[$selectedKey] = $selectedConv;
                    }
                } else {
                    $selectedKey = array_key_first($conversations) ?? '';
                }
            }
            $threadPage = $selectedKey !== '' ? $this->messengerThreadPage($selectedKey, $threadLimit, $threadBeforeId) : ['items' => [], 'has_more' => false, 'oldest_id' => 0];

            $data['messageSearch'] = $search;
            $data['conversations'] = $conversations;
            $data['selectedConversation'] = $selectedKey;
            $data['threadMessages'] = $threadPage['items'];
            $data['threadHasMore'] = $threadPage['has_more'];
            $data['threadOldestId'] = $threadPage['oldest_id'];
            $data['convHasMore'] = $conv['has_more'];
            $data['convNextOffset'] = $convOffset + count($conversations);
            $usersPerPage = (int)($_GET['users_per_page'] ?? 25);
            if (!in_array($usersPerPage, [10, 25, 50, 100], true)) {
                $usersPerPage = 25;
            }
            $usersPage = max(1, (int)($_GET['users_page'] ?? 1));
            $usersTotalRow = Database::fetch("SELECT COUNT(*) AS cnt FROM users", []);
            $usersTotal = (int)($usersTotalRow['cnt'] ?? 0);
            $usersTotalPages = max(1, (int)ceil($usersTotal / $usersPerPage));
            $usersPage = min($usersPage, $usersTotalPages);
            $usersOffset = ($usersPage - 1) * $usersPerPage;
            $data['messengerUsers'] = Database::fetchAll(
                "SELECT u.id, u.name, u.email, u.role, u.archived_at, p.last_seen
                 FROM users u
                 LEFT JOIN user_presence p ON p.user_id = u.id
                 ORDER BY (u.archived_at IS NULL) DESC, u.name
                 LIMIT {$usersPerPage} OFFSET {$usersOffset}",
                []
            );
            $data['messengerUsersPagination'] = [
                'page' => $usersPage,
                'perPage' => $usersPerPage,
                'offset' => $usersOffset,
                'total' => $usersTotal,
                'totalPages' => $usersTotalPages,
                'baseUrl' => '/settings',
                'query' => [
                    'tab' => 'messenger',
                    'q' => $search,
                    'conversation' => $selectedKey,
                ],
                'perPageOptions' => [10, 25, 50, 100],
                'pageParam' => 'users_page',
                'perPageParam' => 'users_per_page',
            ];
        }

        if ($tab === 'guest_chats') {
            $guestSearch = trim((string)($_GET['q'] ?? ''));
            $convOffset = max(0, (int)($_GET['conv_offset'] ?? 0));
            $convLimit = 20;
            $threadLimit = 15;
            $threadBeforeId = max(0, (int)($_GET['before_id'] ?? 0));

            $chatPage = $this->guestChatConversationPage($guestSearch, $convLimit, $convOffset);
            $guestConversations = $chatPage['items'];
            $guestChatGroups = $chatPage['groups'];

            $selectedKey = (string)($_GET['conversation'] ?? '');
            if ($selectedKey === '' || !isset($guestConversations[$selectedKey])) {
                if ($selectedKey !== '' && $this->guestChatConversationExists($selectedKey)) {
                    $one = $this->guestChatConversationOne($selectedKey);
                    if ($one) {
                        $guestConversations[$selectedKey] = $one;
                        $guestChatGroups = $this->guestChatGroupsFromConversations($guestConversations);
                    }
                } else {
                    $selectedKey = (string)(array_key_first($guestConversations) ?? '');
                }
            }
            $threadPage = $selectedKey !== '' ? $this->guestChatThreadPage((int)$selectedKey, $threadLimit, $threadBeforeId) : ['items' => [], 'has_more' => false, 'oldest_id' => 0];
            $selectedConversation = $guestConversations[$selectedKey] ?? null;

            $data['guestChatSearch'] = $guestSearch;
            $data['guestChatConversations'] = $guestConversations;
            $data['guestChatGroups'] = $guestChatGroups;
            $data['selectedGuestChat'] = $selectedKey;
            $data['selectedGuestConversation'] = $selectedConversation;
            $data['guestChatThread'] = $threadPage['items'];
            $data['guestChatThreadHasMore'] = $threadPage['has_more'];
            $data['guestChatThreadOldestId'] = $threadPage['oldest_id'];
            $data['guestChatConvHasMore'] = $chatPage['has_more'];
            $data['guestChatConvNextOffset'] = $convOffset + count($guestConversations);
            $data['guestChatBlockedEmails'] = guest_chat_blocked_email_patterns();
        }

        if ($tab === 'site_policies') {
            $rows = Database::fetchAll(
                "SELECT `key`, `value` FROM settings WHERE `key` IN ('privacy_policy_enabled', 'privacy_policy_content')"
            );
            $data['sitePolicies'] = [
                'privacy_policy_enabled' => '0',
                'privacy_policy_content' => '',
            ];
            foreach ($rows as $row) {
                $data['sitePolicies'][$row['key']] = (string) ($row['value'] ?? '');
            }
        }

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Settings']);
        $view->render('settings/index', $data);
    }

    /**
     * Upsert a single settings row. Callers wrap multi-key saves in
     * Database::transaction() so partial writes cannot stay committed.
     */
    private function putSetting(string $key, string $value): void
    {
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?",
            [$key, $value, $value]
        );
    }

    public function saveGeneral(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=general');
        }

        $writes = [];

        if (isset($_POST['timezone'])) {
            $allowedTz = \DateTimeZone::listIdentifiers();
            $tz = $_POST['timezone'];
            if (!in_array($tz, $allowedTz)) {
                $tz = 'America/New_York';
            }
            $writes['timezone'] = $tz;
        }

        if (isset($_POST['ntp_server'])) {
            $writes['ntp_server'] = $_POST['ntp_server'] ?: 'time.gov';
        }

        if (isset($_POST['site_name'])) {
            $siteName = trim($_POST['site_name']);
            if ($siteName === '') {
                $siteName = 'Turtle';
            }
            $writes['site_name'] = $siteName;
        }

        if (isset($_POST['site_url'])) {
            $writes['site_url'] = trim($_POST['site_url']);
        }

        // File work happens before the transaction; rollback restores/removes it.
        $newLogoDest = null;
        $logoBackup = null;
        $keepDefault = !empty($_POST['logo_default']);
        if ($keepDefault) {
            $writes['logo_path'] = '';
        } elseif (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $logoSize = (int) ($_FILES['logo']['size'] ?? 0);
            $actualLogoSize = @filesize($_FILES['logo']['tmp_name']);
            if ($logoSize > 5 * 1024 * 1024 || $actualLogoSize === false || $actualLogoSize > 5 * 1024 * 1024) {
                flash('error', __('Logo must be smaller than 5 MB.'));
                redirect('/settings?tab=general');
            }
            $prepared = prepare_image_upload($_FILES['logo']);
            if ($prepared === null) {
                flash('error', __('Logo must be PNG, JPEG, GIF, WebP, or HEIC (SVG blocked for XSS).'));
                redirect('/settings?tab=general');
            }

            // Derive extension from verified/converted mime, not original filename
            $filename = 'logo.' . $prepared['ext'];
            $uploadDir = base_path('www/assets/uploads/logo/');
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $dest = $uploadDir . $filename;
            if (file_exists($dest)) {
                $logoBackup = $dest . '.prev-' . bin2hex(random_bytes(4));
                @copy($dest, $logoBackup);
            }

            if (store_image_upload($prepared, $dest)) {
                $newLogoDest = $dest;
                $writes['logo_path'] = 'assets/uploads/logo/' . $filename;
            } else {
                if ($logoBackup !== null) {
                    @unlink($logoBackup);
                }
                flash('error', __('Failed to upload logo. Check directory permissions.'));
                redirect('/settings?tab=general');
            }
        }

        if (isset($_POST['default_country'])) {
            $writes['default_country'] = $_POST['default_country'] === 'US' ? 'US' : 'CA';
        }

        if (isset($_POST['default_language'])) {
            $writes['default_language'] = in_array($_POST['default_language'], ['en', 'fr', 'es']) ? $_POST['default_language'] : 'en';
        }

        if (isset($_POST['openai_api_key'])) {
            $writes['openai_api_key'] = trim($_POST['openai_api_key']);
        }

        // Only the AI form posts openai_api_key; other General forms share this
        // endpoint and must not silently turn the assistant off.
        if (array_key_exists('openai_api_key', $_POST)) {
            $writes['ai_assistant_enabled'] = !empty($_POST['ai_assistant_enabled']) ? '1' : '0';
        }

        try {
            Database::transaction(function () use ($writes): void {
                foreach ($writes as $key => $value) {
                    $this->putSetting($key, $value);
                }
            });
        } catch (\Throwable $e) {
            if ($newLogoDest !== null) {
                @unlink($newLogoDest);
                if ($logoBackup !== null) {
                    @rename($logoBackup, $newLogoDest);
                }
            }
            \App\Core\Logger::error('saveGeneral failed: ' . $e->getMessage());
            flash('error', __('Could not save general settings. Please try again.'));
            redirect('/settings?tab=general');
        }
        if ($logoBackup !== null) {
            @unlink($logoBackup);
        }
        clearSettingCache('timezone');
        clearSettingCache('default_language');

        log_activity('settings.general_saved', __('General settings saved'));
        flash('success', __('General settings saved successfully.'));
        redirect('/settings?tab=general');
    }

    public function saveAiAssistant(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=ai_assistant');
        }

        $provider = trim((string)($_POST['ai_provider'] ?? 'openai'));
        if (!\App\Core\AiProviders::isValid($provider)) {
            $provider = 'openai';
        }

        $opencodeBase = rtrim(trim((string)($_POST['opencode_base_url'] ?? '')), '/');
        $opencodeServerBase = rtrim(trim((string)($_POST['opencode_server_base_url'] ?? '')), '/');
        if ($opencodeBase !== '' && \App\Core\AiProviders::validateBaseUrl('opencode', $opencodeBase) === null) {
            flash('error', __('OpenCode base URL is invalid or not allowed.'));
            redirect('/settings?tab=ai_assistant');
        }
        if ($opencodeServerBase !== '' && \App\Core\AiProviders::validateBaseUrl('opencode_server', $opencodeServerBase) === null) {
            flash('error', __('OpenCode Server base URL is invalid or not allowed. Use a local or private HTTP(S) URL.'));
            redirect('/settings?tab=ai_assistant');
        }

        $values = [
            'ai_assistant_enabled' => !empty($_POST['ai_assistant_enabled']) ? '1' : '0',
            'ai_provider' => $provider,
            'ai_model' => trim((string)($_POST['ai_model'] ?? '')) ?: \App\Core\AiProviders::defaultModel($provider),
            'opencode_base_url' => $opencodeBase,
            'opencode_server_base_url' => $opencodeServerBase,
        ];
        foreach (['openai_api_key', 'anthropic_api_key', 'gemini_api_key', 'openrouter_api_key', 'opencode_api_key', 'opencode_server_password'] as $key) {
            if (array_key_exists($key, $_POST) && trim((string)$_POST[$key]) !== '') {
                $values[$key] = trim((string)$_POST[$key]);
            }
        }

        try {
            Database::transaction(function () use ($values): void {
                foreach ($values as $key => $value) {
                    $this->putSetting($key, $value);
                }
            });
        } catch (\Throwable $e) {
            \App\Core\Logger::error('saveAiAssistant failed: ' . $e->getMessage());
            flash('error', __('Could not save AI Assistant settings. Please try again.'));
            redirect('/settings?tab=ai_assistant');
        }
        clearSettingCache('ai_assistant_enabled');
        clearSettingCache('ai_provider');
        clearSettingCache('ai_model');

        log_activity('settings.ai_assistant_saved', 'AI Assistant settings saved');
        flash('success', __('AI Assistant settings saved successfully.'));
        redirect('/settings?tab=ai_assistant');
    }

    /** Fetch the model list for the configured (or posted) provider. */
    public function aiModels(): void
    {
        header('Content-Type: application/json');
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            http_response_code(400);
            echo json_encode(['error' => __('Invalid security token.')]);
            return;
        }

        $providerId = trim((string)($_POST['ai_provider'] ?? 'openai'));
        if (!\App\Core\AiProviders::isValid($providerId)) {
            http_response_code(400);
            echo json_encode(['error' => __('Unknown AI provider.')]);
            return;
        }
        $provider = \App\Core\AiProviders::get($providerId);
        // Prefer the values currently typed in the form so Refresh works
        // before the settings have been saved.
        $apiKey = trim((string)($_POST['api_key'] ?? ''));
        if ($apiKey === '') {
            $keyRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = ?", [$provider['key_setting']]);
            $apiKey = trim((string)($keyRow['value'] ?? ''));
        }
        if ($apiKey === '') {
            echo json_encode(['models' => \App\Core\AiProviders::fallbackModels($providerId), 'warning' => __('Add an API key to load models.')]);
            return;
        }
        $baseSetting = $providerId === 'opencode' ? 'opencode_base_url'
            : ($providerId === 'opencode_server' ? 'opencode_server_base_url' : '');
        $base = trim((string)($_POST['base_url'] ?? ''));
        if ($base === '' && $baseSetting !== '') {
            $baseRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = ?", [$baseSetting]);
            $base = trim((string)($baseRow['value'] ?? ''));
        }
        if ($base !== '' && \App\Core\AiProviders::validateBaseUrl($providerId, $base) === null) {
            echo json_encode([
                'models' => \App\Core\AiProviders::fallbackModels($providerId),
                'warning' => (string)__('Provider base URL is invalid or not allowed.'),
            ]);
            return;
        }

        $url = \App\Core\AiProviders::modelsGetUrl($providerId, $base, $apiKey);
        $headers = \App\Core\AiProviders::modelHeaders($providerId, $apiKey);
        $request = \App\Core\AiProviders::httpRequest($url, $headers, 'GET', '', $providerId);
        if ($request['status'] === 401 && $providerId === 'opencode_server') {
            // Some builds expect an empty username instead of "opencode".
            $headers = \App\Core\AiProviders::fallbackAuthHeaders($headers, $apiKey);
            $request = \App\Core\AiProviders::httpRequest($url, $headers, 'GET', '', $providerId);
        }
        $status = $request['status'];
        $error = $request['error'];
        $response = $request['body'];

        $warning = '';
        if ($error !== '') {
            $warning = (string)__('Could not connect to the provider.');
        } elseif ($status === 401) {
            $warning = (string)__('Provider authentication failed (HTTP 401).');
        } elseif ($status === 404) {
            $warning = (string)__('Provider returned HTTP 404 — check the server URL.');
        } elseif ($status < 200 || $status >= 300) {
            $warning = (string)__('Provider returned HTTP :code.', [':code' => (string)$status]);
        }
        if ($warning !== '') {
            \App\Core\Logger::warning(sprintf(
                'AI model list failed for %s at %s: status=%d error=%s body=%s',
                $providerId,
                $url,
                $status,
                $error,
                mb_substr($response, 0, 300)
            ));
            echo json_encode([
                'models' => \App\Core\AiProviders::fallbackModels($providerId),
                'warning' => $warning,
            ]);
            return;
        }

        $models = \App\Core\AiProviders::parseModels($providerId, $response);
        echo json_encode([
            'models' => $models !== [] ? $models : \App\Core\AiProviders::fallbackModels($providerId),
            'warning' => $models === [] ? (string)__('Provider returned an unrecognised response.') : '',
        ]);
    }

    public function saveMail(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=general');
        }

        $fields = [
            'mail_host' => 'required|max:255',
            'mail_port' => 'required|numeric|max:65535',
            'mail_username' => 'max:255',
            'mail_password' => 'max:255',
            'mail_from_address' => 'required|max:255',
            'mail_from_name' => 'required|max:255',
            'mail_auth_mode' => 'in:password,oauth2',
            'mail_oauth_client_id' => 'max:255',
            'mail_oauth_client_secret' => 'max:255',
            'mail_oauth_refresh_token' => 'max:2048',
            'mail_oauth_email' => 'max:255',
        ];

        $validator = new \App\Core\Validator();
        if (!$validator->validate($_POST, $fields)) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/settings?tab=general');
        }

        $writes = [];
        $keys = ['mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_from_address', 'mail_from_name', 'mail_auth_mode', 'mail_oauth_client_id', 'mail_oauth_email'];
        foreach ($keys as $key) {
            $writes[$key] = (string)($_POST[$key] ?? '');
        }

        // Never blank out stored OAuth secrets when the form is saved without
        // retyping them — only overwrite when a new value was actually entered.
        $newRefreshToken = trim((string)($_POST['mail_oauth_refresh_token'] ?? ''));
        foreach (['mail_oauth_client_secret', 'mail_oauth_refresh_token'] as $key) {
            $value = trim((string)($_POST[$key] ?? ''));
            if ($value === '') {
                continue;
            }
            $writes[$key] = $value;
        }

        if (
            ($_POST['mail_auth_mode'] ?? '') === 'oauth2'
            && trim((string)($_POST['mail_oauth_email'] ?? '')) === ''
            && !empty(trim((string)($_POST['mail_username'] ?? '')))
        ) {
            $writes['mail_oauth_email'] = (string)$_POST['mail_username'];
        }

        if ($newRefreshToken !== '') {
            // A new refresh token makes any cached access token stale.
            $writes['mail_oauth_access_token'] = '';
            $writes['mail_oauth_expires_at'] = '';
        }

        try {
            Database::transaction(function () use ($writes): void {
                foreach ($writes as $key => $value) {
                    $this->putSetting($key, $value);
                }
            });
        } catch (\Throwable $e) {
            \App\Core\Logger::error('saveMail failed: ' . $e->getMessage());
            flash('error', __('Could not save mail settings. Please try again.'));
            redirect('/settings?tab=general');
        }

        log_activity('settings.mail_saved', __('Mail settings saved'));
        flash('success', __('Mail settings saved successfully.'));
        redirect('/settings?tab=general');
    }

    /**
     * Directories whose contents are removed during a full "Everything" reset.
     * @return list<string>
     */
    protected function resetUploadRoots(): array
    {
        return [
            base_path('www/assets/uploads/logo'),
            base_path('storage/uploads'),
        ];
    }

    public function reset(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings');
        }

        $admin = Auth::instance()->user();
        $resetAll = !empty($_POST['reset_all']);

        if ($resetAll) {
            try {
                $this->resetEverything();
            } catch (\Throwable $e) {
                \App\Core\Logger::error('SettingsController::reset (everything) failed: ' . $e->getMessage());
                flash('error', __('Reset failed. No data was changed.'));
                redirect('/settings?tab=reset');
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_unset();
                session_destroy();
            }
            $_SESSION = [];

            redirect('/setup');
        }

        $actions = [];
        if (!empty($_POST['reset_properties'])) {
            $actions[] = 'properties';
        }
        if (!empty($_POST['reset_tenants'])) {
            $actions[] = 'tenants';
        }
        if (!empty($_POST['reset_staff'])) {
            $actions[] = 'staff';
        }
        if (!empty($_POST['reset_leases'])) {
            $actions[] = 'leases';
        }
        if (!empty($_POST['reset_tickets'])) {
            $actions[] = 'tickets';
        }
        if (!empty($_POST['reset_resources'])) {
            $actions[] = 'resources';
        }

        if ($actions === []) {
            flash('error', __('Select at least one data type to reset.'));
            redirect('/settings?tab=reset');
        }

        $pdo = Database::instance()->getConnection();
        $filesToDelete = [];
        try {
            $pdo->beginTransaction();
            foreach ($actions as $action) {
                switch ($action) {
                    case 'properties':
                        $filesToDelete = array_merge($filesToDelete, $this->resetPropertiesData());
                        break;
                    case 'tenants':
                        $filesToDelete = array_merge($filesToDelete, $this->resetTenantsData());
                        break;
                    case 'staff':
                        $filesToDelete = array_merge($filesToDelete, $this->resetStaffData((int)$admin['id']));
                        break;
                    case 'leases':
                        $filesToDelete = array_merge($filesToDelete, $this->resetLeasesData());
                        break;
                    case 'tickets':
                        $filesToDelete = array_merge($filesToDelete, $this->resetTicketsData());
                        break;
                    case 'resources':
                        $filesToDelete = array_merge($filesToDelete, $this->resetResourcesData());
                        break;
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            \App\Core\Logger::error('SettingsController::reset failed: ' . $e->getMessage());
            flash('error', __('Reset failed. No data was changed.'));
            redirect('/settings?tab=reset');
        }

        $this->deleteStoredFiles($filesToDelete);

        log_activity('settings.data_reset', __('Data reset completed') . ': ' . implode(', ', $actions));
        flash('success', __('Reset completed successfully.'));
        redirect('/settings?tab=reset');
    }


    private function resetEverything(): void
    {
        $pdo = Database::instance()->getConnection();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
            }
            $tables = Database::fetchAll('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"');
            foreach ($tables as $row) {
                $table = (string)array_values($row)[0];
                if ($table === '' || !preg_match('/\A[A-Za-z0-9_]+\z/', $table)) {
                    continue;
                }
                Database::execute("DELETE FROM `{$table}`");
            }

            // Preserve installed app version so the post-reset setup/UI does not
            // fall back to 0.0.0 and so update checks keep a real baseline.
            $appVersion = detect_app_version();
            if ($appVersion !== '' && $appVersion !== '0.0.0') {
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES ('app_version', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                    [$appVersion, $appVersion]
                );
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        // Remove uploaded files only after the DB wipe succeeds.
        foreach ($this->resetUploadRoots() as $root) {
            $this->deleteDirectoryContents($root);
        }
    }

    /** @return list<string> */
    private function resetResourcesData(): array
    {
        $files = [];
        foreach (Database::fetchAll("SELECT file_path FROM resources WHERE file_path IS NOT NULL AND file_path != ''", []) as $row) {
            $files[] = (string)$row['file_path'];
        }
        Database::execute("DELETE FROM resources WHERE 1=1", []);
        return $files;
    }

    /** @return list<string> */
    private function resetTicketsData(): array
    {
        $files = $this->collectTicketFiles();
        Database::execute("DELETE FROM ticket_files WHERE 1=1", []);
        Database::execute("DELETE FROM ticket_comments WHERE 1=1", []);
        Database::execute("DELETE FROM tickets WHERE 1=1", []);
        return $files;
    }

    /** @return list<string> */
    private function resetLeasesData(): array
    {
        $files = [];
        $docs = Database::fetchAll("SELECT file_path FROM documents WHERE documentable_type = 'lease'", []);
        foreach ($docs as $doc) {
            $files[] = (string)($doc['file_path'] ?? '');
        }
        Database::execute("DELETE FROM documents WHERE documentable_type = 'lease'", []);
        Database::execute("DELETE FROM leases WHERE 1=1", []);
        return $files;
    }

    /** @return list<string> */
    private function resetPropertiesData(): array
    {
        $files = [];
        foreach (Database::fetchAll("SELECT file_path FROM property_photos", []) as $row) {
            $files[] = (string)($row['file_path'] ?? '');
        }
        foreach (Database::fetchAll("SELECT file_path FROM documents WHERE documentable_type = 'property'", []) as $row) {
            $files[] = (string)($row['file_path'] ?? '');
        }
        foreach (Database::fetchAll("SELECT file_path FROM documents WHERE documentable_type = 'lease'", []) as $row) {
            $files[] = (string)($row['file_path'] ?? '');
        }
        foreach (Database::fetchAll("SELECT data FROM tenant_applications WHERE data IS NOT NULL AND data != ''", []) as $row) {
            $files = array_merge($files, $this->applicationPhotoPaths((string)$row['data']));
        }
        $files = array_merge($files, $this->collectTicketFiles());

        Database::execute("DELETE FROM guest_chat_messages WHERE 1=1", []);
        Database::execute("DELETE FROM guest_chat_tokens WHERE 1=1", []);
        Database::execute("DELETE FROM guest_chats WHERE 1=1", []);
        Database::execute("DELETE FROM guest_visitor_tokens WHERE 1=1", []);
        Database::execute("DELETE FROM guest_visitors WHERE 1=1", []);
        Database::execute("DELETE FROM ticket_files WHERE 1=1", []);
        Database::execute("DELETE FROM ticket_comments WHERE 1=1", []);
        Database::execute("DELETE FROM tickets WHERE 1=1", []);
        Database::execute("DELETE FROM rent_period_exemptions WHERE 1=1", []);
        Database::execute("DELETE FROM payments WHERE 1=1", []);
        Database::execute("DELETE FROM documents WHERE documentable_type IN ('lease','property')", []);
        Database::execute("DELETE FROM leases WHERE 1=1", []);
        Database::execute("DELETE FROM preventive_maintenance_service_logs WHERE 1=1", []);
        Database::execute("DELETE FROM preventive_maintenance_notification_log WHERE 1=1", []);
        Database::execute("DELETE FROM preventive_maintenance_items WHERE 1=1", []);
        Database::execute("DELETE FROM tenant_applications WHERE 1=1", []);
        Database::execute("DELETE FROM property_photos WHERE 1=1", []);
        Database::execute("DELETE FROM property_tenant WHERE 1=1", []);
        Database::execute("DELETE FROM properties WHERE 1=1", []);
        return $files;
    }

    /** @return list<string> */
    private function resetTenantsData(): array
    {
        $rows = Database::fetchAll("SELECT id, email, role, secondary_roles, avatar_path FROM users WHERE archived_at IS NULL OR archived_at IS NOT NULL", []);
        $ids = [];
        $emails = [];
        $files = [];
        foreach ($rows as $row) {
            if (!\is_tenant_only_user($row)) {
                continue;
            }
            $id = (int)$row['id'];
            $ids[] = $id;
            $email = trim((string)($row['email'] ?? ''));
            if ($email !== '') {
                $emails[] = $email;
            }
            $avatar = trim((string)($row['avatar_path'] ?? ''));
            if ($avatar !== '') {
                $files[] = $avatar;
            }
        }
        if ($ids === []) {
            return [];
        }

        $idPlaceholders = implode(',', array_fill(0, count($ids), '?'));
        $tenancyRows = Database::fetchAll(
            "SELECT id, property_id FROM property_tenant WHERE tenant_id IN ({$idPlaceholders})",
            $ids
        );
        $tenancyIds = array_map(static fn($r) => (int)$r['id'], $tenancyRows);

        $files = array_merge($files, $this->collectTicketFilesForUsers($ids));

        $leaseRows = Database::fetchAll("SELECT id FROM leases WHERE tenant_id IN ({$idPlaceholders})", $ids);
        $leaseIds = array_map(static fn($r) => (int)$r['id'], $leaseRows);
        if ($leaseIds !== []) {
            $leasePlaceholders = implode(',', array_fill(0, count($leaseIds), '?'));
            foreach (Database::fetchAll("SELECT file_path FROM documents WHERE documentable_type = 'lease' AND documentable_id IN ({$leasePlaceholders})", $leaseIds) as $doc) {
                $files[] = (string)($doc['file_path'] ?? '');
            }
            Database::execute("DELETE FROM documents WHERE documentable_type = 'lease' AND documentable_id IN ({$leasePlaceholders})", $leaseIds);
        }

        Database::execute("DELETE FROM ticket_files WHERE uploaded_by IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM ticket_comments WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM tickets WHERE tenant_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM documents WHERE uploaded_by IN ({$idPlaceholders})", $ids);

        if ($tenancyIds !== []) {
            $tPlaceholders = implode(',', array_fill(0, count($tenancyIds), '?'));
            Database::execute("DELETE FROM rent_period_exemptions WHERE property_tenant_id IN ({$tPlaceholders})", $tenancyIds);
            Database::execute("DELETE FROM payments WHERE property_tenant_id IN ({$tPlaceholders})", $tenancyIds);
        }
        Database::execute("DELETE FROM leases WHERE tenant_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM property_tenant WHERE tenant_id IN ({$idPlaceholders})", $ids);

        Database::execute("DELETE FROM messages WHERE sender_id IN ({$idPlaceholders}) OR recipient_id IN ({$idPlaceholders})", array_merge($ids, $ids));
        Database::execute("DELETE FROM group_messages WHERE sender_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM group_message_reads WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM notifications WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM user_presence WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM company_user WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("UPDATE activity_logs SET user_id = NULL WHERE user_id IN ({$idPlaceholders})", $ids);

        if ($emails !== []) {
            $emailPlaceholders = implode(',', array_fill(0, count($emails), '?'));
            Database::execute("DELETE FROM password_reset_tokens WHERE email IN ({$emailPlaceholders})", $emails);
        }

        Database::execute("DELETE FROM users WHERE id IN ({$idPlaceholders})", $ids);
        return $files;
    }

    /** @return list<string> */
    private function resetStaffData(int $currentAdminId): array
    {
        $rows = Database::fetchAll(
            "SELECT id, email, role, secondary_roles, avatar_path FROM users WHERE id != ?",
            [$currentAdminId]
        );
        $ids = [];
        $emails = [];
        $files = [];
        foreach ($rows as $row) {
            if (!\is_staff_access_user($row) || \is_tenant_only_user($row)) {
                continue;
            }
            // Never remove an admin account.
            if (\is_admin_user($row)) {
                continue;
            }
            $id = (int)$row['id'];
            $ids[] = $id;
            $email = trim((string)($row['email'] ?? ''));
            if ($email !== '') {
                $emails[] = $email;
            }
            $avatar = trim((string)($row['avatar_path'] ?? ''));
            if ($avatar !== '') {
                $files[] = $avatar;
            }
        }
        if ($ids === []) {
            return [];
        }

        $idPlaceholders = implode(',', array_fill(0, count($ids), '?'));
        $files = array_merge($files, $this->collectTicketFilesForUsers($ids));

        Database::execute("DELETE FROM ticket_files WHERE uploaded_by IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM ticket_comments WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("UPDATE tickets SET assigned_to = NULL WHERE assigned_to IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM messages WHERE sender_id IN ({$idPlaceholders}) OR recipient_id IN ({$idPlaceholders})", array_merge($ids, $ids));
        Database::execute("DELETE FROM group_messages WHERE sender_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM group_message_reads WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM notifications WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM user_presence WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("DELETE FROM company_user WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("UPDATE activity_logs SET user_id = NULL WHERE user_id IN ({$idPlaceholders})", $ids);
        Database::execute("UPDATE properties SET property_manager_id = NULL WHERE property_manager_id IN ({$idPlaceholders})", $ids);
        Database::execute("UPDATE properties SET landlord_id = ? WHERE landlord_id IN ({$idPlaceholders})", array_merge([$currentAdminId], $ids));
        Database::execute("UPDATE documents SET uploaded_by = ? WHERE uploaded_by IN ({$idPlaceholders})", array_merge([$currentAdminId], $ids));
        Database::execute("UPDATE resources SET created_by = ? WHERE created_by IN ({$idPlaceholders})", array_merge([$currentAdminId], $ids));
        Database::execute("UPDATE payments SET recorded_by = ? WHERE recorded_by IN ({$idPlaceholders})", array_merge([$currentAdminId], $ids));

        if ($emails !== []) {
            $emailPlaceholders = implode(',', array_fill(0, count($emails), '?'));
            Database::execute("DELETE FROM password_reset_tokens WHERE email IN ({$emailPlaceholders})", $emails);
        }

        Database::execute("DELETE FROM users WHERE id IN ({$idPlaceholders})", $ids);
        return $files;
    }

    /** @return list<string> */
    private function collectTicketFiles(): array
    {
        $files = [];
        foreach (Database::fetchAll("SELECT file_path FROM ticket_files", []) as $row) {
            $files[] = (string)($row['file_path'] ?? '');
        }
        return $files;
    }

    /**
     * @param list<int> $userIds
     * @return list<string>
     */
    private function collectTicketFilesForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $files = [];
        foreach (Database::fetchAll("SELECT file_path FROM ticket_files WHERE uploaded_by IN ({$placeholders})", $userIds) as $row) {
            $files[] = (string)($row['file_path'] ?? '');
        }
        return $files;
    }

    /** @return list<string> */
    private function applicationPhotoPaths(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }
        $paths = [];
        $primary = $data['primary_applicant']['photo_id'] ?? '';
        if (is_string($primary) && $primary !== '') {
            $paths[] = $primary;
        }
        foreach (($data['other_tenants'] ?? []) as $tenant) {
            if (is_array($tenant) && is_string($tenant['photo_id'] ?? null) && $tenant['photo_id'] !== '') {
                $paths[] = $tenant['photo_id'];
            }
        }
        return $paths;
    }

    /** @param list<string> $paths */
    private function deleteStoredFiles(array $paths): void
    {
        $seen = [];
        foreach ($paths as $path) {
            $path = trim((string)$path);
            if ($path === '' || isset($seen[$path])) {
                continue;
            }
            $seen[$path] = true;
            $fullPath = str_starts_with($path, '/') ? $path : base_path(ltrim($path, '/'));
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    private function deleteDirectoryContents(string $root): void
    {
        if (!is_dir($root)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $path = $file->getPathname();
            if ($file->isDir()) {
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($root);
    }
    public function testMail(): void
    {
        header('Content-Type: application/json');

        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            http_response_code(400);
            echo json_encode(['error' => __('Invalid security token.')]);
            return;
        }

        $user = Auth::instance()->user();
        $to = $user['email'] ?? '';

        if (!$to) {
            echo json_encode(['error' => __('No email address on your account.')]);
            return;
        }

        try {
            $sent = \App\Core\Mailer::send(
                $to,
                __('Test Email from Turtle'),
                '<p>' . __('This is a test email sent from the Turtle settings page.') . '</p><p>' . __('If you received this, your SMTP configuration is working correctly.') . '</p>'
            );
            if ($sent) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['error' => __('SMTP server rejected the connection. Check the error log for details.')]);
            }
        } catch (\Throwable $e) {
            \App\Core\Logger::error('testMail failed: ' . $e->getMessage());
            echo json_encode(['error' => __('Failed to send test email. Check the error log for details.')]);
        }
    }

    public function setUpdateChannel(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid security token.']);
            return;
        }

        $channel = $_POST['channel'] ?? 'stable';
        if (!in_array($channel, ['stable', 'development'])) {
            $channel = 'stable';
        }

        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('update_channel', ?) ON DUPLICATE KEY UPDATE `value` = ?",
            [$channel, $channel]
        );

        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'channel' => $channel]);
    }

    public function saveTelemetry(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=updates');
        }

        // Checkbox unchecked => key absent => disabled (opt-out respected)
        $enabled = isset($_POST['telemetry_enabled']) && $_POST['telemetry_enabled'] === '1';
        try {
            \App\Core\Telemetry::setEnabled($enabled);
            log_activity('settings.telemetry_saved', 'Telemetry ' . ($enabled ? 'enabled' : 'disabled'));
            flash('success', $enabled ? 'Anonymous system stats sharing enabled.' : 'Anonymous system stats sharing disabled. No further stats will be sent.');
        } catch (\Throwable $e) {
            \App\Core\Logger::error('saveTelemetry failed: ' . $e->getMessage());
            flash('error', __('Could not save telemetry preference.'));
        }
        redirect('/settings?tab=updates');
    }

    public function saveAutoUpdates(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid form token. Please try again.'));
            redirect('/settings?tab=updates');
        }

        $enabled = !empty($_POST['auto_update_enabled']) ? '1' : '0';
        $frequency = (string)($_POST['auto_update_frequency'] ?? 'weekly');
        if (!in_array($frequency, ['immediately', 'weekly', 'biweekly', 'monthly'], true)) {
            $frequency = 'weekly';
        }
        $day = strtolower((string)($_POST['auto_update_day'] ?? 'sunday'));
        if (!in_array($day, ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], true)) {
            $day = 'sunday';
        }

        try {
            Database::transaction(function () use ($enabled, $frequency, $day): void {
                $this->putSetting('auto_update_enabled', $enabled);
                $this->putSetting('auto_update_frequency', $frequency);
                $this->putSetting('auto_update_day', $day);
            });
        } catch (\Throwable $e) {
            \App\Core\Logger::error('saveAutoUpdates failed: ' . $e->getMessage());
            flash('error', __('Could not save automatic update settings. Please try again.'));
            redirect('/settings?tab=updates');
        }

        log_activity('settings.auto_updates_saved', 'Automatic updates ' . ($enabled === '1' ? 'enabled' : 'disabled') . " ({$frequency}, {$day})");
        flash('success', __('Automatic update settings saved.'));
        redirect('/settings?tab=updates');
    }

    public function savePermissions(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=permissions');
        }

        $mode = isset($_POST['permissions_mode']) && is_string($_POST['permissions_mode'])
            ? $_POST['permissions_mode']
            : 'default';
        if (!\App\Core\Permissions::isValidMode($mode)) {
            \App\Core\Logger::warning('savePermissions: rejected unknown permissions_mode');
            $mode = 'default';
        }
        $intent = isset($_POST['intent']) && is_string($_POST['intent']) ? $_POST['intent'] : 'matrix';
        $roles = ['landlord', 'property_manager', 'maintenance', 'tenant'];
        $blockedByRole = \App\Core\Permissions::blockedForRole();
        // Treat missing role entries as an intentional empty selection.
        // (Browsers omit unchecked checkbox groups entirely.)
        $postedPerms = is_array($_POST['perms'] ?? null) ? $_POST['perms'] : [];
        $tenantAlways = array_fill_keys(\App\Core\Permissions::tenantAlways(), true);
        $implicit = array_fill_keys(\App\Core\Permissions::implicit(), true);
        $rejected = 0;

        try {
            Database::transaction(static function () use ($mode, $intent, $roles, $blockedByRole, $postedPerms, $tenantAlways, $implicit, &$rejected): void {
                Database::execute(
                    "INSERT INTO settings (`key`, `value`) VALUES ('permissions_mode', ?) ON DUPLICATE KEY UPDATE `value` = ?",
                    [$mode, $mode]
                );

                // Mode switches only change the active mode. Preserve custom rows so
                // switching back to custom keeps the previous configuration.
                if ($intent === 'mode') {
                    if ($mode === 'custom') {
                        $existing = Database::fetch("SELECT 1 FROM role_permissions LIMIT 1");
                        if (!$existing) {
                            $defaults = \App\Core\Permissions::defaults();
                            foreach ($roles as $role) {
                                foreach (($defaults[$role] ?? []) as $perm) {
                                    if (!\App\Core\Permissions::isValid($perm) || isset($implicit[$perm])) {
                                        continue;
                                    }
                                    if ($role === 'tenant' && isset($tenantAlways[$perm])) {
                                        continue;
                                    }
                                    if (in_array($perm, $blockedByRole[$role] ?? [], true)) {
                                        continue;
                                    }
                                    Database::execute("INSERT INTO role_permissions (role, permission) VALUES (?, ?)", [$role, $perm]);
                                }
                            }
                        }
                    }
                    return;
                }

                // Matrix saves apply only in custom mode. In default mode, disabled
                // checkboxes are not posted and must not wipe stored custom rows.
                if ($mode !== 'custom') {
                    return;
                }

                Database::execute("DELETE FROM role_permissions WHERE 1=1", []);
                foreach ($roles as $role) {
                    $granted = $postedPerms[$role] ?? [];
                    if (!is_array($granted)) {
                        $granted = [];
                    }
                    foreach ($granted as $perm) {
                        if (!is_string($perm) || !\App\Core\Permissions::isValid($perm)) {
                            $rejected++;
                            continue;
                        }
                        if (isset($implicit[$perm])) {
                            continue;
                        }
                        // Tenant capabilities that are always granted are implicit and never stored.
                        if ($role === 'tenant' && isset($tenantAlways[$perm])) {
                            continue;
                        }
                        if (in_array($perm, $blockedByRole[$role] ?? [], true)) {
                            continue;
                        }
                        Database::execute("INSERT INTO role_permissions (role, permission) VALUES (?, ?)", [$role, $perm]);
                    }
                }
            });
        } catch (\Throwable $e) {
            \App\Core\Logger::error('savePermissions failed: ' . $e->getMessage());
            flash('error', __('Could not save permissions. Please try again.'));
            redirect('/settings?tab=permissions');
        }

        if ($rejected > 0) {
            \App\Core\Logger::warning('savePermissions: ignored ' . $rejected . ' unknown permission entr' . ($rejected === 1 ? 'y' : 'ies'));
        }

        log_activity('settings.permissions_saved', __('Permissions saved'));
        flash('success', __('Permissions saved successfully.'));
        redirect('/settings?tab=permissions');
    }

    public function saveNotifications(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=notifications');
        }

        $mode = isset($_POST['notification_mode']) && is_string($_POST['notification_mode'])
            ? $_POST['notification_mode']
            : 'default';
        if (!in_array($mode, ['default', 'custom'], true)) {
            \App\Core\Logger::warning('saveNotifications: rejected unknown notification_mode');
            $mode = 'default';
        }
        $intent = isset($_POST['intent']) && is_string($_POST['intent']) ? $_POST['intent'] : 'matrix';
        $roles = ['admin', 'landlord', 'property_manager', 'maintenance', 'tenant'];
        $allowedEvents = array_keys(notificationEventLabels());
        $postedEvents = isset($_POST['events']) && is_array($_POST['events']) ? $_POST['events'] : [];

        try {
            $this->replaceNotificationMatrix(
                'notification_mode',
                $mode,
                'notification_events',
                $roles,
                $allowedEvents,
                $postedEvents,
                $intent
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::error('saveNotifications failed: ' . $e->getMessage());
            flash('error', __('Could not save notification settings. Please try again.'));
            redirect('/settings?tab=notifications');
        }

        log_activity('settings.notifications_saved', __('Notification settings saved'));
        flash('success', __('Notification settings saved successfully.'));
        redirect('/settings?tab=notifications');
    }

    public function saveInAppNotifications(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=notifications');
        }

        $mode = isset($_POST['inapp_mode']) && is_string($_POST['inapp_mode'])
            ? $_POST['inapp_mode']
            : 'default';
        if (!in_array($mode, ['default', 'custom'], true)) {
            \App\Core\Logger::warning('saveInAppNotifications: rejected unknown inapp_mode');
            $mode = 'default';
        }
        $intent = isset($_POST['intent']) && is_string($_POST['intent']) ? $_POST['intent'] : 'matrix';
        $roles = ['admin', 'landlord', 'property_manager', 'maintenance', 'tenant'];
        $allowedEvents = array_keys(notificationEventLabels());
        $postedEvents = isset($_POST['inapp_events']) && is_array($_POST['inapp_events']) ? $_POST['inapp_events'] : [];

        try {
            $this->replaceNotificationMatrix(
                'inapp_notification_mode',
                $mode,
                'inapp_notification_events',
                $roles,
                $allowedEvents,
                $postedEvents,
                $intent
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::error('saveInAppNotifications failed: ' . $e->getMessage());
            flash('error', __('Could not save in-app notification settings. Please try again.'));
            redirect('/settings?tab=notifications');
        }

        log_activity('settings.inapp_notifications_saved', __('In-app notification settings saved'));
        flash('success', __('In-app notification settings saved successfully.'));
        redirect('/settings?tab=notifications');
    }

    /**
     * Atomically replace a notification preference matrix and its mode setting.
     *
     * @param list<string> $roles
     * @param list<string> $allowedEvents
     * @param array<mixed> $postedEvents
     */
    private function replaceNotificationMatrix(
        string $modeKey,
        string $mode,
        string $table,
        array $roles,
        array $allowedEvents,
        array $postedEvents,
        string $intent = 'matrix'
    ): void {
        Database::transaction(static function () use ($modeKey, $mode, $table, $roles, $allowedEvents, $postedEvents, $intent): void {
            Database::execute(
                "INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$modeKey, $mode, $mode]
            );

            // Mode switches only change the active mode. Preserve custom rows so
            // switching back to custom keeps the previous configuration.
            if ($intent === 'mode') {
                if ($mode === 'custom') {
                    $existing = Database::fetch("SELECT 1 FROM {$table} LIMIT 1");
                    if (!$existing) {
                        $defaults = defaultNotifications();
                        foreach ($defaults as $event => $grantedRoles) {
                            if (!is_string($event) || !in_array($event, $allowedEvents, true) || !is_array($grantedRoles)) {
                                continue;
                            }
                            foreach ($grantedRoles as $role) {
                                if (!is_string($role) || !in_array($role, $roles, true)) {
                                    continue;
                                }
                                if (notification_setting_hidden($event, $role)) {
                                    continue;
                                }
                                Database::execute(
                                    "INSERT IGNORE INTO {$table} (event, role) VALUES (?, ?)",
                                    [$event, $role]
                                );
                            }
                        }
                    }
                }
                return;
            }

            // Matrix saves apply only in custom mode. In default mode, disabled
            // checkboxes are not posted and must not wipe stored custom rows.
            if ($mode !== 'custom') {
                return;
            }

            Database::execute("DELETE FROM {$table} WHERE 1=1", []);

            foreach ($postedEvents as $event => $grantedRoles) {
                if (!is_string($event) || !in_array($event, $allowedEvents, true) || !is_array($grantedRoles)) {
                    continue;
                }
                foreach ($grantedRoles as $role) {
                    if (!is_string($role) || !in_array($role, $roles, true)) {
                        continue;
                    }
                    if (notification_setting_hidden($event, $role)) {
                        continue;
                    }
                    Database::execute(
                        "INSERT IGNORE INTO {$table} (event, role) VALUES (?, ?)",
                        [$event, $role]
                    );
                }
            }
        });
    }

    /** @return array{items: array<string, array<string,mixed>>, has_more: bool} */
    private function messengerConversationPage(string $search, int $limit, int $offset): array
    {
        $limit = max(1, min(50, $limit));
        $offset = max(0, $offset);
        $needle = $search !== '' ? '%' . mb_strtolower($search) . '%' : '';
        $params = [];
        $where = '';
        if ($needle !== '') {
            $where = "WHERE LOWER(sender.name) LIKE ? OR LOWER(recipient.name) LIKE ? OR LOWER(m.body) LIKE ?";
            $params = [$needle, $needle, $needle];
        }

        $dmRows = Database::fetchAll(
            "SELECT CONCAT(LEAST(m.sender_id, m.recipient_id), '-', GREATEST(m.sender_id, m.recipient_id)) AS conv_key,
                    LEAST(m.sender_id, m.recipient_id) AS low_id,
                    GREATEST(m.sender_id, m.recipient_id) AS high_id,
                    MAX(m.id) AS last_id,
                    MAX(m.created_at) AS last_at,
                    COUNT(*) AS msg_count
             FROM messages m
             JOIN users sender ON sender.id = m.sender_id
             JOIN users recipient ON recipient.id = m.recipient_id
             $where
             GROUP BY conv_key, low_id, high_id
             ORDER BY last_at DESC
             LIMIT " . ($limit + $offset + 1),
            $params
        );

        $groupWhere = '';
        $groupParams = [];
        if ($needle !== '') {
            $groupWhere = "WHERE LOWER(COALESCE(gm.group_key,'')) LIKE ? OR LOWER(sender.name) LIKE ? OR LOWER(gm.body) LIKE ?";
            $groupParams = [$needle, $needle, $needle];
        }
        $groupRows = [];
        try {
            $groupRows = Database::fetchAll(
                "SELECT CONCAT('group:', gm.group_key) AS conv_key,
                        gm.group_key,
                        MAX(gm.id) AS last_id,
                        MAX(gm.created_at) AS last_at,
                        COUNT(*) AS msg_count
                 FROM group_messages gm
                 JOIN users sender ON sender.id = gm.sender_id
                 $groupWhere
                 GROUP BY gm.group_key
                 ORDER BY last_at DESC
                 LIMIT " . ($limit + $offset + 1),
                $groupParams
            );
        } catch (\Throwable $e) {
            $groupRows = [];
        }

        $combined = [];
        foreach ($dmRows as $row) {
            $combined[] = $row;
        }
        foreach ($groupRows as $row) {
            $combined[] = $row;
        }
        usort($combined, static function ($a, $b) {
            return strcmp((string)($b['last_at'] ?? ''), (string)($a['last_at'] ?? ''));
        });

        $slice = array_slice($combined, $offset, $limit + 1);
        $hasMore = count($slice) > $limit;
        if ($hasMore) {
            $slice = array_slice($slice, 0, $limit);
        }

        $items = [];
        foreach ($slice as $row) {
            $key = (string)$row['conv_key'];
            if (str_starts_with($key, 'group:')) {
                $groupKey = (string)($row['group_key'] ?? substr($key, 6));
                $last = Database::fetch("SELECT body FROM group_messages WHERE group_key = ? ORDER BY id DESC LIMIT 1", [$groupKey]);
                $items[$key] = [
                    'key' => $key,
                    'name' => $groupKey === 'staff' ? __('Staff') : $groupKey,
                    'count' => (int)($row['msg_count'] ?? 0),
                    'last_at' => $row['last_at'] ?? '',
                    'last_body' => $last['body'] ?? '',
                ];
            } else {
                $low = (int)($row['low_id'] ?? 0);
                $high = (int)($row['high_id'] ?? 0);
                $last = Database::fetch(
                    "SELECT m.body, sender.name AS sender_name, recipient.name AS recipient_name
                     FROM messages m
                     JOIN users sender ON sender.id = m.sender_id
                     JOIN users recipient ON recipient.id = m.recipient_id
                     WHERE LEAST(m.sender_id,m.recipient_id)=? AND GREATEST(m.sender_id,m.recipient_id)=?
                     ORDER BY m.id DESC LIMIT 1",
                    [$low, $high]
                );
                $name = '';
                if ($last) {
                    $name = $last['sender_name'] . ' / ' . $last['recipient_name'];
                }
                $items[$key] = [
                    'key' => $key,
                    'name' => $name,
                    'count' => (int)($row['msg_count'] ?? 0),
                    'last_at' => $row['last_at'] ?? '',
                    'last_body' => $last['body'] ?? '',
                ];
            }
        }

        return ['items' => $items, 'has_more' => $hasMore];
    }

    private function messengerConversationExists(string $key, string $search): bool
    {
        if (str_starts_with($key, 'group:')) {
            $groupKey = substr($key, 6);
            $row = Database::fetch("SELECT 1 AS ok FROM group_messages WHERE group_key = ? LIMIT 1", [$groupKey]);
            return (bool)$row;
        }
        $parts = explode('-', $key, 2);
        if (count($parts) !== 2) {
            return false;
        }
        $low = (int)$parts[0];
        $high = (int)$parts[1];
        if ($low <= 0 || $high <= 0) {
            return false;
        }
        $row = Database::fetch("SELECT 1 AS ok FROM messages WHERE LEAST(sender_id,recipient_id)=? AND GREATEST(sender_id,recipient_id)=? LIMIT 1", [$low, $high]);
        return (bool)$row;
    }

    /** @return array<string,mixed>|null */
    private function messengerConversationOne(string $key): ?array
    {
        if (str_starts_with($key, 'group:')) {
            $groupKey = substr($key, 6);
            $row = Database::fetch("SELECT COUNT(*) AS c, MAX(created_at) AS last_at FROM group_messages WHERE group_key = ?", [$groupKey]);
            if (!$row) {
                return null;
            }
            $last = Database::fetch("SELECT body FROM group_messages WHERE group_key = ? ORDER BY id DESC LIMIT 1", [$groupKey]);
            return ['key' => $key,'name' => $groupKey === 'staff' ? __('Staff') : $groupKey,'count' => (int)($row['c'] ?? 0),'last_at' => $row['last_at'] ?? '','last_body' => $last['body'] ?? ''];
        }
        $parts = explode('-', $key, 2);
        if (count($parts) !== 2) {
            return null;
        }
        $low = (int)$parts[0];
        $high = (int)$parts[1];
        $row = Database::fetch("SELECT COUNT(*) AS c, MAX(created_at) AS last_at FROM messages WHERE LEAST(sender_id,recipient_id)=? AND GREATEST(sender_id,recipient_id)=?", [$low,$high]);
        if (!$row || (int)($row['c'] ?? 0) === 0) {
            return null;
        }
        $last = Database::fetch(
            "SELECT m.body, sender.name AS sender_name, recipient.name AS recipient_name
             FROM messages m JOIN users sender ON sender.id=m.sender_id JOIN users recipient ON recipient.id=m.recipient_id
             WHERE LEAST(m.sender_id,m.recipient_id)=? AND GREATEST(m.sender_id,m.recipient_id)=?
             ORDER BY m.id DESC LIMIT 1",
            [$low,$high]
        );
        $name = $last ? ($last['sender_name'] . ' / ' . $last['recipient_name']) : $key;
        return ['key' => $key,'name' => $name,'count' => (int)$row['c'],'last_at' => $row['last_at'] ?? '','last_body' => $last['body'] ?? ''];
    }

    /** @return array{items: array<int,array<string,mixed>>, has_more: bool, oldest_id: int} */
    private function messengerThreadPage(string $key, int $limit, int $beforeId = 0): array
    {
        $limit = max(1, min(50, $limit));
        $beforeId = max(0, $beforeId);
        $items = [];
        if (str_starts_with($key, 'group:')) {
            $groupKey = substr($key, 6);
            $where = "WHERE gm.group_key = ?";
            $params = [$groupKey];
            if ($beforeId > 0) {
                $where .= " AND gm.id < ?";
                $params[] = $beforeId;
            }
            $rows = Database::fetchAll(
                "SELECT gm.id, gm.sender_id, gm.body, gm.created_at, sender.name AS sender_name
                 FROM group_messages gm JOIN users sender ON sender.id = gm.sender_id
                 $where ORDER BY gm.id DESC LIMIT " . ($limit + 1),
                $params
            );
            $hasMore = count($rows) > $limit;
            if ($hasMore) {
                $rows = array_slice($rows, 0, $limit);
            }
            $rows = array_reverse($rows);
            foreach ($rows as $row) {
                $items[] = [
                    'id' => (int)$row['id'],
                    'sender_name' => $row['sender_name'],
                    'recipient_name' => $groupKey === 'staff' ? __('Staff') : $groupKey,
                    'body' => $row['body'],
                    'created_at' => $row['created_at'],
                    'source' => 'group',
                ];
            }
        } else {
            $parts = explode('-', $key, 2);
            if (count($parts) !== 2) {
                return ['items' => [], 'has_more' => false, 'oldest_id' => 0];
            }
            $low = (int)$parts[0];
            $high = (int)$parts[1];
            $where = "WHERE LEAST(m.sender_id,m.recipient_id)=? AND GREATEST(m.sender_id,m.recipient_id)=?";
            $params = [$low,$high];
            if ($beforeId > 0) {
                $where .= " AND m.id < ?";
                $params[] = $beforeId;
            }
            $rows = Database::fetchAll(
                "SELECT m.id, m.sender_id, m.recipient_id, m.body, m.created_at,
                        sender.name AS sender_name, recipient.name AS recipient_name
                 FROM messages m
                 JOIN users sender ON sender.id = m.sender_id
                 JOIN users recipient ON recipient.id = m.recipient_id
                 $where ORDER BY m.id DESC LIMIT " . ($limit + 1),
                $params
            );
            $hasMore = count($rows) > $limit;
            if ($hasMore) {
                $rows = array_slice($rows, 0, $limit);
            }
            $rows = array_reverse($rows);
            foreach ($rows as $row) {
                $items[] = [
                    'id' => (int)$row['id'],
                    'sender_name' => $row['sender_name'],
                    'recipient_name' => $row['recipient_name'],
                    'body' => $row['body'],
                    'created_at' => $row['created_at'],
                    'source' => 'dm',
                ];
            }
        }
        $oldest = $items ? (int)$items[0]['id'] : 0;
        return ['items' => $items, 'has_more' => $hasMore, 'oldest_id' => $oldest];
    }


    /** @return array{items: array<int,array<string,mixed>>, groups: list<array<string,mixed>>, has_more: bool} */
    private function guestChatConversationPage(string $search, int $limit, int $offset): array
    {
        $limit = max(1, min(50, $limit));
        $offset = max(0, $offset);
        $where = '';
        $params = [];
        if ($search !== '') {
            $needle = '%' . mb_strtolower($search) . '%';
            $where = "WHERE LOWER(gc.guest_name) LIKE ? OR LOWER(gc.guest_email) LIKE ? OR LOWER(p.name) LIKE ? OR EXISTS (SELECT 1 FROM guest_chat_messages mm WHERE mm.chat_id = gc.id AND LOWER(mm.body) LIKE ?)";
            $params = [$needle, $needle, $needle, $needle];
        }
        $rows = Database::fetchAll(
            "SELECT gc.id AS chat_id, gc.guest_name, gc.guest_email, gc.archived_at, gc.last_activity,
                    p.name AS property_name,
                    (SELECT COUNT(*) FROM guest_chat_messages m WHERE m.chat_id = gc.id) AS msg_count,
                    (SELECT m2.body FROM guest_chat_messages m2 WHERE m2.chat_id = gc.id ORDER BY m2.id DESC LIMIT 1) AS last_body
             FROM guest_chats gc
             JOIN properties p ON p.id = gc.property_id
             $where
             ORDER BY gc.last_activity DESC
             LIMIT " . ($limit + 1) . " OFFSET " . $offset,
            $params
        );
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            $rows = array_slice($rows, 0, $limit);
        }
        $items = [];
        foreach ($rows as $row) {
            $chatId = (int)$row['chat_id'];
            $items[(string)$chatId] = [
                'key' => (string)$chatId,
                'chat_id' => $chatId,
                'name' => $row['guest_name'] . ' — ' . $row['property_name'],
                'guest_name' => (string)$row['guest_name'],
                'email' => (string)$row['guest_email'],
                'property' => (string)$row['property_name'],
                'archived' => !empty($row['archived_at']),
                'count' => (int)($row['msg_count'] ?? 0),
                'last_at' => (string)$row['last_activity'],
                'last_body' => (string)($row['last_body'] ?? ''),
            ];
        }
        return ['items' => $items, 'groups' => $this->guestChatGroupsFromConversations($items), 'has_more' => $hasMore];
    }

    /**
     * @param array<int|string,array<string,mixed>> $conversations
     * @return list<array<string,mixed>>
     */
    private function guestChatGroupsFromConversations(array $conversations): array
    {
        $byEmail = [];
        foreach ($conversations as $conv) {
            $emailKey = mb_strtolower((string)($conv['email'] ?? ''));
            if (!isset($byEmail[$emailKey])) {
                $byEmail[$emailKey] = ['email' => (string)$conv['email'], 'last_activity' => (string)$conv['last_at'], 'count' => 0, 'chats' => []];
            }
            $byEmail[$emailKey]['count'] += (int)($conv['count'] ?? 0);
            if (strcmp((string)$conv['last_at'], (string)$byEmail[$emailKey]['last_activity']) > 0) {
                $byEmail[$emailKey]['last_activity'] = (string)$conv['last_at'];
            }
            $byEmail[$emailKey]['chats'][] = $conv;
        }
        $groups = [];
        foreach ($byEmail as $group) {
            $chats = $group['chats'];
            usort($chats, static fn(array $a, array $b): int => strcmp((string)($b['last_at'] ?? ''), (string)($a['last_at'] ?? '')));
            $group['chats'] = $chats;
            $groups[] = $group;
        }
        usort($groups, static fn(array $a, array $b): int => strcmp((string)$b['last_activity'], (string)$a['last_activity']));
        return $groups;
    }

    private function guestChatConversationExists(string $key): bool
    {
        $id = (int)$key;
        if ($id <= 0) {
            return false;
        }
        $row = Database::fetch("SELECT 1 AS ok FROM guest_chats WHERE id = ? LIMIT 1", [$id]);
        return (bool)$row;
    }

    /** @return array<string,mixed>|null */
    private function guestChatConversationOne(string $key): ?array
    {
        $id = (int)$key;
        if ($id <= 0) {
            return null;
        }
        $row = Database::fetch(
            "SELECT gc.id AS chat_id, gc.guest_name, gc.guest_email, gc.archived_at, gc.last_activity,
                    p.name AS property_name,
                    (SELECT COUNT(*) FROM guest_chat_messages m WHERE m.chat_id = gc.id) AS msg_count,
                    (SELECT m2.body FROM guest_chat_messages m2 WHERE m2.chat_id = gc.id ORDER BY m2.id DESC LIMIT 1) AS last_body
             FROM guest_chats gc JOIN properties p ON p.id = gc.property_id WHERE gc.id = ?",
            [$id]
        );
        if (!$row) {
            return null;
        }
        $chatId = (int)$row['chat_id'];
        return [
            'key' => (string)$chatId,
            'chat_id' => $chatId,
            'name' => $row['guest_name'] . ' — ' . $row['property_name'],
            'guest_name' => (string)$row['guest_name'],
            'email' => (string)$row['guest_email'],
            'property' => (string)$row['property_name'],
            'archived' => !empty($row['archived_at']),
            'count' => (int)($row['msg_count'] ?? 0),
            'last_at' => (string)$row['last_activity'],
            'last_body' => (string)($row['last_body'] ?? ''),
        ];
    }

    /** @return array{items: array<int,array<string,mixed>>, has_more: bool, oldest_id: int} */
    private function guestChatThreadPage(int $chatId, int $limit, int $beforeId = 0): array
    {
        $limit = max(1, min(50, $limit));
        $beforeId = max(0, $beforeId);
        $where = "WHERE m.chat_id = ?";
        $params = [$chatId];
        if ($beforeId > 0) {
            $where .= " AND m.id < ?";
            $params[] = $beforeId;
        }
        $rows = Database::fetchAll(
            "SELECT m.id, m.chat_id, m.sender_type, m.body, m.created_at, gc.guest_name, u.name AS staff_name
             FROM guest_chat_messages m
             JOIN guest_chats gc ON gc.id = m.chat_id
             LEFT JOIN users u ON u.id = m.sender_id
             $where ORDER BY m.id DESC LIMIT " . ($limit + 1),
            $params
        );
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            $rows = array_slice($rows, 0, $limit);
        }
        $rows = array_reverse($rows);
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int)$row['id'],
                'chat_id' => (int)$row['chat_id'],
                'from_staff' => $row['sender_type'] === 'staff',
                'sender_name' => $row['sender_type'] === 'guest' ? (string)$row['guest_name'] : ((string)($row['staff_name'] ?? '') !== '' ? (string)$row['staff_name'] : __('Staff')),
                'body' => (string)$row['body'],
                'created_at' => (string)$row['created_at'],
            ];
        }
        $oldest = $items ? (int)$items[0]['id'] : 0;
        return ['items' => $items, 'has_more' => $hasMore, 'oldest_id' => $oldest];
    }

    public function saveGuestChatBlocklist(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=guest_chats');
        }

        $action = (string)($_POST['action'] ?? '');
        $pattern = normalize_blocked_email_pattern((string)($_POST['pattern'] ?? ''));
        $index = isset($_POST['index']) ? (int)$_POST['index'] : -1;
        $patterns = guest_chat_blocked_email_patterns();

        if ($action === 'add') {
            if ($pattern === '' || strlen($pattern) > 190) {
                flash('error', __('Please enter a valid email pattern.'));
                redirect('/settings?tab=guest_chats');
            }
            if (in_array($pattern, $patterns, true)) {
                flash('error', __('This email pattern is already in the block list.'));
                redirect('/settings?tab=guest_chats');
            }
            $patterns[] = $pattern;
        } elseif ($action === 'update') {
            if (!isset($patterns[$index])) {
                flash('error', __('Blocked email pattern not found.'));
                redirect('/settings?tab=guest_chats');
            }
            if ($pattern === '' || strlen($pattern) > 190) {
                flash('error', __('Please enter a valid email pattern.'));
                redirect('/settings?tab=guest_chats');
            }
            foreach ($patterns as $i => $existing) {
                if ($i !== $index && $existing === $pattern) {
                    flash('error', __('This email pattern is already in the block list.'));
                    redirect('/settings?tab=guest_chats');
                }
            }
            $patterns[$index] = $pattern;
        } elseif ($action === 'delete') {
            if (!isset($patterns[$index])) {
                flash('error', __('Blocked email pattern not found.'));
                redirect('/settings?tab=guest_chats');
            }
            unset($patterns[$index]);
            $patterns = array_values($patterns);
        } else {
            flash('error', __('Invalid request.'));
            redirect('/settings?tab=guest_chats');
        }

        try {
            Database::transaction(function () use ($patterns): void {
                $this->putSetting('guest_chat_blocked_emails', json_encode($patterns));
            });
            log_activity('settings.guest_chat_blocklist_saved', 'Guest chat blocked email list updated');
            flash('success', __('Blocked email list saved.'));
        } catch (\Throwable $e) {
            \App\Core\Logger::error('saveGuestChatBlocklist failed: ' . $e->getMessage());
            flash('error', __('Could not save blocked email list. Please try again.'));
        }

        redirect('/settings?tab=guest_chats');
    }

    public function guestChatThread(): void
    {
        header('Content-Type: application/json');
        $chatId = (int)($_GET['conversation'] ?? 0);
        $beforeId = max(0, (int)($_GET['before_id'] ?? 0));
        $limit = min(50, max(1, (int)($_GET['limit'] ?? 15)));
        $page = $this->guestChatThreadPage($chatId, $limit, $beforeId);
        echo json_encode([
            'messages' => array_map(function ($m) {
                return [
                    'id' => (int)$m['id'],
                    'chat_id' => (int)$m['chat_id'],
                    'from_staff' => (bool)$m['from_staff'],
                    'sender_name' => $m['sender_name'],
                    'body' => $m['body'],
                    'created_at' => $m['created_at'],
                    'time' => display_time($m['created_at']),
                ];
            }, $page['items']),
            'has_more' => $page['has_more'],
            'oldest_id' => $page['oldest_id'],
        ]);
    }

    public function guestChatConversations(): void
    {
        header('Content-Type: application/json');
        $search = trim((string)($_GET['q'] ?? ''));
        $offset = max(0, (int)($_GET['offset'] ?? 0));
        $limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
        $page = $this->guestChatConversationPage($search, $limit, $offset);
        $items = [];
        foreach ($page['items'] as $item) {
            $item['last_at_display'] = display_time($item['last_at'] ?? null);
            $items[] = $item;
        }
        $groups = $page['groups'];
        foreach ($groups as &$g) {
            foreach (($g['chats'] ?? []) as &$c) {
                $c['last_at_display'] = display_time($c['last_at'] ?? null);
            }
        }
        unset($g, $c);
        echo json_encode(['items' => $items, 'groups' => $groups, 'has_more' => $page['has_more'], 'next_offset' => $offset + count($items)]);
    }
    public function messengerThread(): void
    {
        header('Content-Type: application/json');
        $key = (string)($_GET['conversation'] ?? '');
        $beforeId = max(0, (int)($_GET['before_id'] ?? 0));
        $limit = min(50, max(1, (int)($_GET['limit'] ?? 15)));
        $page = $this->messengerThreadPage($key, $limit, $beforeId);
        echo json_encode([
            'messages' => array_map(function ($m) {
                return [
                    'id' => (int)$m['id'],
                    'sender_name' => $m['sender_name'],
                    'recipient_name' => $m['recipient_name'],
                    'body' => $m['body'],
                    'created_at' => $m['created_at'],
                    'time' => display_time($m['created_at']),
                    'source' => $m['source'] ?? 'dm',
                ];
            }, $page['items']),
            'has_more' => $page['has_more'],
            'oldest_id' => $page['oldest_id'],
        ]);
    }

    public function messengerConversations(): void
    {
        header('Content-Type: application/json');
        $search = trim((string)($_GET['q'] ?? ''));
        $offset = max(0, (int)($_GET['offset'] ?? 0));
        $limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
        $page = $this->messengerConversationPage($search, $limit, $offset);
        $items = [];
        foreach ($page['items'] as $item) {
            $item['last_at_display'] = display_time($item['last_at'] ?? null);
            $items[] = $item;
        }
        echo json_encode(['items' => $items, 'has_more' => $page['has_more'], 'next_offset' => $offset + count($items)]);
    }
    public function saveMessenger(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=messenger');
        }

        $enabled = !empty($_POST['messaging_enabled']) ? '1' : '0';
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('messaging_enabled', ?)
             ON DUPLICATE KEY UPDATE `value` = ?",
            [$enabled, $enabled]
        );

        log_activity('settings.messenger_saved', __('Messenger settings saved'));
        flash('success', __('Messenger settings saved successfully.'));
        redirect('/settings?tab=messenger');
    }

    public function deleteMessengerMessage(int $id): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=messenger');
        }

        $source = (string)($_POST['source'] ?? 'dm');
        $search = trim((string)($_POST['q'] ?? ''));

        if ($source === 'group') {
            $message = Database::fetch(
                "SELECT id, group_key FROM group_messages WHERE id = ?",
                [$id]
            );
            if (!$message) {
                flash('error', __('Message not found.'));
                redirect('/settings?tab=messenger');
            }

            Database::execute("DELETE FROM group_messages WHERE id = ?", [$id]);
            log_activity('settings.messenger_message_deleted', 'Deleted group messenger message #' . $id . ' (' . ($message['group_key'] ?? '') . ')');

            $conversation = 'group:' . (string)($message['group_key'] ?? 'staff');
            $query = 'tab=messenger&conversation=' . urlencode($conversation);
            if ($search !== '') {
                $query .= '&q=' . urlencode($search);
            }

            flash('success', __('Message deleted successfully.'));
            redirect('/settings?' . $query);
        }

        $message = Database::fetch(
            "SELECT id, sender_id, recipient_id FROM messages WHERE id = ?",
            [$id]
        );
        if (!$message) {
            flash('error', __('Message not found.'));
            redirect('/settings?tab=messenger');
        }

        Database::execute("DELETE FROM messages WHERE id = ?", [$id]);
        log_activity('settings.messenger_message_deleted', 'Deleted messenger message #' . $id);

        $conversation = min((int)$message['sender_id'], (int)$message['recipient_id'])
            . '-' . max((int)$message['sender_id'], (int)$message['recipient_id']);
        $query = 'tab=messenger&conversation=' . urlencode($conversation);
        if ($search !== '') {
            $query .= '&q=' . urlencode($search);
        }

        flash('success', __('Message deleted successfully.'));
        redirect('/settings?' . $query);
    }

    public function clearMessengerHistory(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=messenger');
        }

        $userId = (int)($_POST['user_id'] ?? 0);
        $user = Database::fetch("SELECT id, name FROM users WHERE id = ?", [$userId]);
        if (!$user) {
            flash('error', __('User not found.'));
            redirect('/settings?tab=messenger');
        }

        $count = Database::execute(
            "DELETE FROM messages WHERE sender_id = ? OR recipient_id = ?",
            [$userId, $userId]
        );
        try {
            $count += Database::execute(
                "DELETE FROM group_messages WHERE sender_id = ?",
                [$userId]
            );
            Database::execute(
                "DELETE FROM group_message_reads WHERE user_id = ?",
                [$userId]
            );
        } catch (\Throwable $e) {
            // Group message tables may not exist before migration.
        }

        log_activity('settings.messenger_history_cleared', 'Cleared messenger history for user #' . $userId . ' (' . $user['name'] . '), ' . $count . ' message(s) deleted');
        flash('success', __('Chat history cleared successfully.'));
        redirect('/settings?tab=messenger');
    }

    public function resetMessengerPresence(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=messenger');
        }

        $userId = (int)($_POST['user_id'] ?? 0);
        $user = Database::fetch("SELECT id, name FROM users WHERE id = ?", [$userId]);
        if (!$user) {
            flash('error', __('User not found.'));
            redirect('/settings?tab=messenger');
        }

        Database::execute("DELETE FROM user_presence WHERE user_id = ?", [$userId]);

        log_activity('settings.messenger_presence_reset', 'Reset messenger presence for user #' . $userId . ' (' . $user['name'] . ')');
        flash('success', __('Last seen status reset successfully. It will show as Never until the user is active again.'));
        redirect('/settings?tab=messenger');
    }

    public function saveLogging(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=logging');
        }

        $level = $_POST['log_level'] ?? 'debug';
        if (!in_array($level, ['debug', 'info', 'notice', 'warning', 'error'])) {
            $level = 'debug';
        }

        $retention = (int)($_POST['activity_log_retention_days'] ?? 365);
        if (!in_array($retention, [0, 30, 90, 180, 365, 730], true)) {
            $retention = 365;
        }

        $guestChatRetention = (int)($_POST['guest_chat_retention_days'] ?? 90);
        if (!in_array($guestChatRetention, [0, 30, 90, 180, 365, 730], true)) {
            $guestChatRetention = 90;
        }

        $ticketRetention = (int)($_POST['ticket_retention_days'] ?? 30);
        if (!in_array($ticketRetention, [0, 30, 90, 180, 365, 730], true)) {
            $ticketRetention = 30;
        }

        try {
            Database::transaction(function () use ($level, $retention, $guestChatRetention, $ticketRetention): void {
                $this->putSetting('log_level', $level);
                $this->putSetting('activity_log_retention_days', (string)$retention);
                $this->putSetting('guest_chat_retention_days', (string)$guestChatRetention);
                $this->putSetting('ticket_retention_days', (string)$ticketRetention);
            });
        } catch (\Throwable $e) {
            \App\Core\Logger::error('saveLogging failed: ' . $e->getMessage());
            flash('error', __('Could not save logging settings. Please try again.'));
            redirect('/settings?tab=logging');
        }

        log_activity('settings.logging_saved', "Log level changed to {$level}; activity retention {$retention} days; guest chat retention {$guestChatRetention} days; ticket retention {$ticketRetention} days");
        flash('success', __('Logging settings saved successfully.'));
        redirect('/settings?tab=logging');
    }

    public function downloadLogs(string $type = 'php'): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=logging');
        }

        $content = '';
        $filename = 'turtle-logs.txt';

        switch ($type) {
            case 'activity':
                $conditions = [];
                $params = [];

                $includeArchived = ($_POST['include_archived'] ?? '') === '1';
                if (!$includeArchived) {
                    $conditions[] = 'archived_at IS NULL';
                }

                $actionFilter = $_POST['action_filter'] ?? '';
                if ($actionFilter !== '') {
                    $conditions[] = 'action = ?';
                    $params[] = $actionFilter;
                }

                $userId = (string)($_POST['user_id'] ?? '');
                if ($userId === 'system') {
                    $conditions[] = 'user_id IS NULL';
                } elseif ($userId !== '' && $userId !== 'all') {
                    $conditions[] = 'user_id = ?';
                    $params[] = (int)$userId;
                }

                $fromDate = $_POST['from_date'] ?? '';
                if ($fromDate !== '') {
                    $conditions[] = 'DATE(created_at) >= ?';
                    $params[] = $fromDate;
                }

                $toDate = $_POST['to_date'] ?? '';
                if ($toDate !== '') {
                    $conditions[] = 'DATE(created_at) <= ?';
                    $params[] = $toDate;
                }

                $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
                $rows = Database::fetchAll("SELECT * FROM activity_logs{$where} ORDER BY created_at DESC LIMIT 10000", $params);
                $content = "Action\tUser\tDescription\tTime\tArchived At\n";
                foreach ($rows as $r) {
                    $archivedAt = (string)($r['archived_at'] ?? '');
                    $content .= "{$r['action']}\t{$r['user_name']}\t{$r['description']}\t{$r['created_at']}\t{$archivedAt}\n";
                }
                $filename = 'activity-logs.tsv';
                break;

            case 'php':
                $content = LogReader::contents(LogReader::phpCandidates());
                $filename = 'php-error.log';
                break;

            case 'apache':
                $content = LogReader::contents(LogReader::apacheCandidates());
                $filename = 'apache-logs.txt';
                break;

            case 'mysql':
                $content = LogReader::contents(LogReader::mysqlCandidates());
                $filename = 'mysql-logs.txt';
                break;

            default:
                flash('error', __('Unknown log type.'));
                redirect('/settings?tab=logging');
        }

        if (empty($content)) {
            flash('error', __('No log content found.'));
            redirect('/settings?tab=logging');
        }

        header('Content-Type: text/plain');
        header('Content-Disposition: attachment; filename="' . sanitize_filename($filename) . '"');
        echo $content;
        exit;
    }

    public function exportBackup(): void
    {
        try {
            set_time_limit(0);

            if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
                flash('error', __('Invalid security token.'));
                redirect('/settings');
            }

            // Create temp dir
            $tmpDir = sys_get_temp_dir() . '/turtle_backup_' . bin2hex(random_bytes(8));
            if (!mkdir($tmpDir, 0755, true) && !is_dir($tmpDir)) {
                \App\Core\Logger::error('exportBackup: Failed to create temp dir');
                flash('error', __('Failed to create temporary directory.'));
                redirect('/settings?tab=backup');
            }

            // Dump database
            \App\Core\Database::dumpSqlToFile("{$tmpDir}/database.sql");

            // Do NOT include .env in backup (contains APP_KEY, DB/mail passwords).
            // Instead, store sanitized env example for reference.
            $envFile = base_path('.env.example');
            if (file_exists($envFile)) {
                copy($envFile, "{$tmpDir}/.env.example");
            }

            // Collect uploaded files recursively (subdirs: propertyId, leaseId, ticketId, etc.)
            $uploadDirs = [
                'www/assets/uploads/logo' => 'uploads/logo',
                'storage/uploads/property_photos' => 'uploads/property_photos',
                'storage/uploads/leases' => 'uploads/leases',
                'storage/uploads/application_photos' => 'uploads/application_photos',
                'storage/uploads/ticket_files' => 'uploads/ticket_files',
            ];

            foreach ($uploadDirs as $srcRel => $destRel) {
                $src = base_path($srcRel);
                if (!is_dir($src)) {
                    continue;
                }
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($src, \RecursiveDirectoryIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY
                );
                foreach ($iterator as $file) {
                    $relativePath = substr($file->getPathname(), strlen($src) + 1);
                    $destPath = "{$tmpDir}/{$destRel}/{$relativePath}";
                    $destDir = dirname($destPath);
                    if (!is_dir($destDir)) {
                        mkdir($destDir, 0755, true);
                    }
                    copy($file->getPathname(), $destPath);
                }
            }

            // Check ZipArchive availability
            if (!class_exists('\ZipArchive')) {
                self::rrmdir($tmpDir);
                flash('error', __('ZipArchive PHP extension is required for backup.'));
                redirect('/settings?tab=backup');
            }

            // Create zip
            $zipFile = sys_get_temp_dir() . '/turtle_backup_' . bin2hex(random_bytes(8)) . '.zip';
            $zip = new \ZipArchive();
            if ($zip->open($zipFile, \ZipArchive::CREATE) !== true) {
                self::rrmdir($tmpDir);
                flash('error', __('Failed to create backup archive.'));
                redirect('/settings?tab=backup');
            }

            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($tmpDir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $file) {
                $localPath = substr($file->getPathname(), strlen($tmpDir) + 1);
                $zip->addFile($file->getPathname(), $localPath);
            }

            $zip->close();

            // Send file
            $date = date('ymd');
            $fileSize = filesize($zipFile);
            if ($fileSize === false) {
                self::rrmdir($tmpDir);
                flash('error', __('Failed to read backup archive.'));
                redirect('/settings?tab=backup');
            }

            // Flush output buffers without removing them (preserves ingress rewriting)
            ob_clean();

            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="turtle-bak-' . $date . '.turtle"');
            header('Content-Length: ' . $fileSize);

            readfile($zipFile);

            unlink($zipFile);
            self::rrmdir($tmpDir);

            log_activity('settings.backup_created', __('Full backup downloaded'));
            exit;
        } catch (\Throwable $e) {
            \App\Core\Logger::error('exportBackup failed: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            if (isset($tmpDir) && is_dir($tmpDir)) {
                self::rrmdir($tmpDir);
            }
            if (isset($zipFile) && file_exists($zipFile)) {
                unlink($zipFile);
            }
            flash('error', __('Backup failed. Please check the error logs for details.'));
            redirect('/settings?tab=backup');
        }
    }

    public function importRestore(): void
    {
        set_time_limit(0);

        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings');
        }

        // Validate upload
        if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
            flash('error', __('No backup file uploaded or upload failed.'));
            redirect('/settings?tab=backup');
        }

        $ext = strtolower((string)pathinfo((string)($_FILES['backup_file']['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext !== 'turtle') {
            flash('error', __('Invalid file format. Please upload a .turtle backup file.'));
            redirect('/settings?tab=backup');
        }

        // Extract to temp dir
        $tmpDir = sys_get_temp_dir() . '/turtle_restore_' . bin2hex(random_bytes(8));
        mkdir($tmpDir, 0755, true);

        $zipPath = $_FILES['backup_file']['tmp_name'];
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            self::rrmdir($tmpDir);
            flash('error', __('Failed to open backup file. It may be corrupted.'));
            redirect('/settings?tab=backup');
        }

        $archiveError = backup_archive_validate($zip);
        if ($archiveError !== null) {
            $zip->close();
            self::rrmdir($tmpDir);
            flash('error', $archiveError);
            redirect('/settings?tab=backup');
        }

        $zip->extractTo($tmpDir);
        $zip->close();

        // Check for database.sql
        $sqlFile = "{$tmpDir}/database.sql";
        if (!file_exists($sqlFile)) {
            self::rrmdir($tmpDir);
            flash('error', __('Invalid backup file: database.sql not found.'));
            redirect('/settings?tab=backup');
        }

        // Pre-flight: a truncated or foreign dump must never reach DROP TABLE.
        $requiredTables = ['settings', 'users', 'properties', 'payments'];
        $missingTables = self::missingRestoreTables($sqlFile, $requiredTables);
        if ($missingTables !== []) {
            self::rrmdir($tmpDir);
            flash('error', __('Invalid backup file: required table :table is missing.', [':table' => $missingTables[0]]));
            redirect('/settings?tab=backup');
        }

        $snapshotDir = base_path('storage/app/backups');
        try {
            $restoreResult = \App\Core\Database::restoreSqlFileSafely($sqlFile, $requiredTables, $snapshotDir);
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            if (str_contains($message, 'The previous database was restored.')) {
                self::rrmdir($tmpDir);
                flash('error', __('Database restore failed. The previous database was restored; check the error logs for details.'));
                redirect('/settings?tab=backup');
            }
            if (str_contains($message, 'Snapshot preserved at:')) {
                self::rrmdir($tmpDir);
                $snapshotPath = trim((string)substr($message, (int)strpos($message, 'Snapshot preserved at:') + strlen('Snapshot preserved at:')));
                flash('error', __('Database restore failed and rollback failed. A recovery snapshot was preserved at: :path', [':path' => $snapshotPath]));
                redirect('/settings?tab=backup');
            }
            self::rrmdir($tmpDir);
            \App\Core\Logger::error('Database restore failed: ' . $message);
            flash('error', __('Database restore failed. Check the error logs for details.'));
            redirect('/settings?tab=backup');
        }

        // An older backup restores its old schema verbatim; upgrade it in
        // place so the current code can read every table and column.
        run_database_migrations();
        @unlink($restoreResult['snapshot_path']);

        // Never overwrite .env from an uploaded archive. Exported backups do
        // not contain it, so its presence means the archive was crafted; a
        // replacement could point the app at an attacker-controlled database
        // or mail server. The current .env is intentionally left untouched.

        // Restore uploaded files recursively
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

        // Clean up temp directory
        self::rrmdir($tmpDir);

        log_activity('settings.restore_completed', 'Full backup restored' . ($skippedUploads > 0 ? " ({$skippedUploads} upload(s) skipped)" : ''));

        // Log the user out and redirect to login — everything changed
        if ($skippedUploads > 0) {
            flash('success', __('Backup restored, but :count upload file(s) were skipped due to invalid type or path. Please log in with your restored admin account.', [':count' => (string)$skippedUploads]));
        } else {
            flash('success', __('Backup restored successfully. Please log in with your restored admin account.'));
        }
        $auth = \App\Core\Auth::instance();
        if ($auth->check()) {
            $auth->logout();
        }
        redirect('/login');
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

    private static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            if ($file->isDir()) {
                rmdir($file->getRealPath());
            } else {
                unlink($file->getRealPath());
            }
        }
        rmdir($dir);
    }

    public function saveSitePolicies(): void
    {
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/settings?tab=site_policies');
        }

        $enabled = ($_POST['privacy_policy_enabled'] ?? '0') === '1' ? '1' : '0';
        $content = trim((string) ($_POST['privacy_policy_content'] ?? ''));
        if ($content !== '' && !privacy_policy_looks_like_html($content)) {
            $content = '<p>' . nl2br(h($content)) . '</p>';
        }
        $content = sanitize_privacy_policy_html($content);
        if (mb_strlen($content) > 50000) {
            $content = mb_substr($content, 0, 50000);
        }

        try {
            Database::transaction(function () use ($enabled, $content): void {
                $this->putSetting('privacy_policy_enabled', $enabled);
                $this->putSetting('privacy_policy_content', $content);
            });
        } catch (\Throwable $e) {
            \App\Core\Logger::error('saveSitePolicies failed: ' . $e->getMessage());
            flash('error', __('Could not save site policies. Please try again.'));
            redirect('/settings?tab=site_policies');
        }

        log_activity('settings.updated', 'Site policies updated');
        flash('success', __('Site policies saved successfully.'));
        redirect('/settings?tab=site_policies');
    }
}
