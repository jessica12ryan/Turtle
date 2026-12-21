<?php

namespace Tests\Integration;

use App\Controllers\SettingsController;
use App\Core\Database;

final class SettingsSaveIntegrationTest extends IntegrationTestCase
{
    private function makeController(): SettingsController
    {
        return new SettingsController();
    }

    private function setCsrf(): string
    {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(16));
        return (string)$_SESSION['_csrf_token'];
    }

    private function captureRedirect(callable $call): string
    {
        try {
            $call();
        } catch (\Tests\RedirectException $e) {
            return $e->url;
        }
        self::fail('Expected redirect.');
    }

    public function testSavePermissionsPersistsCustomRowsAndSkipsImplicitTenantAlwaysPermission(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'permissions_mode' => 'custom',
                'perms' => [
                    'property_manager' => ['properties.access', 'tickets.access'],
                    'maintenance' => ['staff.create', 'tickets.access'],
                    'tenant' => ['properties.access', 'properties.create', 'tickets.access'],
                ],
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->savePermissions());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=permissions', $url);
        self::assertSame('Permissions saved successfully.', flash('success'));
        self::assertSame(
            'custom',
            Database::fetch("SELECT `value` FROM settings WHERE `key` = 'permissions_mode'")['value'] ?? null
        );

        $rows = Database::fetchAll('SELECT role, permission FROM role_permissions ORDER BY role, permission', []);
        $actual = array_map(static fn(array $row): string => $row['role'] . '/' . $row['permission'], $rows);
        self::assertSame([
            'maintenance/tickets.access',
            'property_manager/properties.access',
            'property_manager/tickets.access',
            'tenant/tickets.access',
        ], $actual);
    }

    public function testSavePermissionsRollsBackModeAndRowsWhenInsertFails(): void
    {
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('permissions_mode', 'default') ON DUPLICATE KEY UPDATE `value` = 'default'",
            []
        );
        Database::execute('DELETE FROM role_permissions');
        Database::execute(
            'INSERT INTO role_permissions (role, permission) VALUES (?, ?)',
            ['property_manager', 'tickets.access']
        );

        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'permissions_mode' => 'custom',
                'perms' => [
                    // Duplicate rows violate the composite primary key mid-save.
                    'tenant' => ['tickets.access', 'tickets.access'],
                ],
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->savePermissions());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=permissions', $url);
        self::assertSame('Could not save permissions. Please try again.', flash('error'));
        self::assertSame(
            'default',
            Database::fetch("SELECT `value` FROM settings WHERE `key` = 'permissions_mode'")['value'] ?? null,
            'Failed save must not change the permissions mode.'
        );
        $rows = Database::fetchAll('SELECT role, permission FROM role_permissions ORDER BY role, permission', []);
        self::assertSame([
            ['role' => 'property_manager', 'permission' => 'tickets.access'],
        ], $rows, 'Failed save must restore the previous permission rows.');
    }

    public function testSaveNotificationsPersistsOnlyRolesSupportedForEvent(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'notification_mode' => 'custom',
                'events' => [
                    'new_application' => ['landlord', 'tenant'],
                    'preventive_maintenance_scheduled' => ['admin', 'landlord', 'property_manager', 'maintenance', 'tenant'],
                ],
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->saveNotifications());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=notifications', $url);
        self::assertSame('Notification settings saved successfully.', flash('success'));
        $rows = Database::fetchAll('SELECT event, role FROM notification_events ORDER BY event, role', []);
        self::assertSame([
            ['event' => 'new_application', 'role' => 'landlord'],
            ['event' => 'preventive_maintenance_scheduled', 'role' => 'maintenance'],
            ['event' => 'preventive_maintenance_scheduled', 'role' => 'property_manager'],
        ], $rows);
    }

    public function testSaveInAppNotificationsPersistsOnlyRolesSupportedForEvent(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'inapp_mode' => 'custom',
                'inapp_events' => [
                    'new_application' => ['property_manager', 'admin'],
                    'preventive_maintenance_scheduled' => ['landlord', 'maintenance'],
                ],
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->saveInAppNotifications());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=notifications', $url);
        self::assertSame('In-app notification settings saved successfully.', flash('success'));
        $rows = Database::fetchAll('SELECT event, role FROM inapp_notification_events ORDER BY event, role', []);
        self::assertSame([
            ['event' => 'new_application', 'role' => 'property_manager'],
            ['event' => 'preventive_maintenance_scheduled', 'role' => 'maintenance'],
        ], $rows);
    }

    public function testSavePermissionsSanitizesUnknownModeAndNames(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'permissions_mode' => 'superuser',
                'perms' => [
                    'property_manager' => ['evil.perm', 'tickets.access'],
                    'tenant' => ['properties.access', 'tickets.access'],
                ],
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->savePermissions());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=permissions', $url);
        self::assertSame('Permissions saved successfully.', flash('success'));
        self::assertSame(
            'default',
            Database::fetch("SELECT `value` FROM settings WHERE `key` = 'permissions_mode'")['value'] ?? null,
            'Unknown mode must fall back to default'
        );
        self::assertSame([], Database::fetchAll('SELECT role, permission FROM role_permissions', []));
    }

    public function testSavePermissionsCustomDropsUnknownPermissionNames(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'permissions_mode' => 'custom',
                'perms' => [
                    'property_manager' => ['evil.perm', 'tickets.access'],
                    'tenant' => ['properties.access', 'properties.delete', 'tickets.access'],
                ],
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->savePermissions());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=permissions', $url);
        $rows = Database::fetchAll('SELECT role, permission FROM role_permissions ORDER BY role, permission', []);
        self::assertSame([
            ['role' => 'property_manager', 'permission' => 'tickets.access'],
            ['role' => 'tenant', 'permission' => 'tickets.access'],
        ], $rows, 'Unknown names must be dropped; tenant implicit/never permissions never stored.');
    }

    public function testSaveNotificationsRejectsUnknownMode(): void
    {
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'",
            []
        );
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'notification_mode' => 'bogus',
                'events' => ['new_application' => ['landlord']],
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->saveNotifications());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=notifications', $url);
        self::assertSame(
            'default',
            Database::fetch("SELECT `value` FROM settings WHERE `key` = 'notification_mode'")['value'] ?? null
        );
        self::assertSame([], Database::fetchAll('SELECT event, role FROM notification_events', []));
    }

    public function testSaveInAppNotificationsRejectsUnknownMode(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'inapp_mode' => 'bogus',
                'inapp_events' => ['new_application' => ['property_manager']],
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->saveInAppNotifications());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=notifications', $url);
        self::assertSame(
            'default',
            Database::fetch("SELECT `value` FROM settings WHERE `key` = 'inapp_notification_mode'")['value'] ?? null
        );
        self::assertSame([], Database::fetchAll('SELECT event, role FROM inapp_notification_events', []));
    }

    public function testSaveLoggingWritesLevelAndRetention(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'log_level' => 'warning',
                'activity_log_retention_days' => '90',
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->saveLogging());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=logging', $url);
        self::assertSame(
            'warning',
            Database::fetch("SELECT `value` FROM settings WHERE `key` = 'log_level'")['value'] ?? null
        );
        self::assertSame(
            '90',
            Database::fetch("SELECT `value` FROM settings WHERE `key` = 'activity_log_retention_days'")['value'] ?? null
        );
    }

    public function testSaveMailRejectsInvalidInputWithoutPartialWrites(): void
    {
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('mail_host', 'smtp.old.example') ON DUPLICATE KEY UPDATE `value` = 'smtp.old.example'",
            []
        );
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'mail_host' => 'smtp.new.example',
                'mail_port' => 'not-a-port',
                'mail_from_address' => 'from@example.com',
                'mail_from_name' => 'Turtle',
                'mail_auth_mode' => 'password',
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->saveMail());
        } finally {
            $_POST = [];
            unset($_SESSION['_errors'], $_SESSION['_old']);
        }

        self::assertSame('/settings?tab=general', $url);
        self::assertSame(
            'smtp.old.example',
            Database::fetch("SELECT `value` FROM settings WHERE `key` = 'mail_host'")['value'] ?? null,
            'Validation failure must not partially write mail settings.'
        );
    }

    public function testSaveGeneralPersistsMultipleKeys(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'site_name' => 'Turtle Test',
                'timezone' => 'UTC',
                'default_country' => 'CA',
                'default_language' => 'fr',
                'ntp_server' => 'time.gov',
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->saveGeneral());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=general', $url);
        $got = [];
        foreach (['site_name', 'timezone', 'default_country', 'default_language', 'ntp_server'] as $key) {
            $got[$key] = Database::fetch("SELECT `value` FROM settings WHERE `key` = ?", [$key])['value'] ?? null;
        }
        self::assertSame([
            'site_name' => 'Turtle Test',
            'timezone' => 'UTC',
            'default_country' => 'CA',
            'default_language' => 'fr',
            'ntp_server' => 'time.gov',
        ], $got);
    }

    public function testSaveSitePoliciesPersistsBothKeys(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = [
                '_csrf' => $csrf,
                'privacy_policy_enabled' => '1',
                'privacy_policy_content' => 'Plain text privacy note',
            ];
            $url = $this->captureRedirect(fn() => $this->makeController()->saveSitePolicies());
        } finally {
            $_POST = [];
        }

        self::assertSame('/settings?tab=site_policies', $url);
        self::assertSame(
            '1',
            Database::fetch("SELECT `value` FROM settings WHERE `key` = 'privacy_policy_enabled'")['value'] ?? null
        );
        self::assertStringContainsString(
            'Plain text privacy note',
            (string)(Database::fetch("SELECT `value` FROM settings WHERE `key` = 'privacy_policy_content'")['value'] ?? '')
        );
    }
}
