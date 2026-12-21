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
}
