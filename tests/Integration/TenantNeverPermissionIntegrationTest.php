<?php

namespace Tests\Integration;

use App\Core\Database;

final class TenantNeverPermissionIntegrationTest extends IntegrationTestCase
{
    private function setCustomMode(): void
    {
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('permissions_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute('DELETE FROM role_permissions');
    }

    public function testTenantOnlyUserCannotGetTenantNeverPermissionEvenWhenGranted(): void
    {
        $this->setCustomMode();
        Database::execute('INSERT INTO role_permissions (role, permission) VALUES (?, ?)', ['tenant', 'properties.create']);
        Database::execute('INSERT INTO role_permissions (role, permission) VALUES (?, ?)', ['tenant', 'tickets.access']);

        $user = [
            'id' => 1,
            'role' => 'tenant',
            'secondary_roles' => null,
        ];

        self::assertFalse(user_can($user, 'properties.create'));
        self::assertTrue(user_can($user, 'tickets.access')); // normal tenant perm still works
    }

    public function testSecondaryStaffRoleCanGrantTenantNeverPermission(): void
    {
        $this->setCustomMode();
        Database::execute('INSERT INTO role_permissions (role, permission) VALUES (?, ?)', ['tenant', 'properties.create']);
        Database::execute('INSERT INTO role_permissions (role, permission) VALUES (?, ?)', ['property_manager', 'properties.create']);

        $tenantOnly = ['id' => 1, 'role' => 'tenant', 'secondary_roles' => null];
        $tenantWithPm = ['id' => 2, 'role' => 'tenant', 'secondary_roles' => 'property_manager'];

        self::assertFalse(user_can($tenantOnly, 'properties.create'));
        self::assertTrue(user_can($tenantWithPm, 'properties.create'));
    }

    public function testAdminBypassesTenantNeverRestriction(): void
    {
        $this->setCustomMode();
        $admin = ['id' => 1, 'role' => 'admin', 'secondary_roles' => null];
        self::assertTrue(user_can($admin, 'properties.create'));
    }

    public function testTenantAlwaysKeepsPropertiesAccessInCustomModeWithoutStoredRow(): void
    {
        $this->setCustomMode();
        self::assertSame(['properties.access', 'tenants.access'], tenantAlwaysPermissions());
        self::assertNull(Database::fetch(
            "SELECT 1 FROM role_permissions WHERE role = 'tenant' AND permission = 'properties.access'"
        ));
        self::assertNull(Database::fetch(
            "SELECT 1 FROM role_permissions WHERE role = 'tenant' AND permission = 'tenants.access'"
        ));

        $tenantOnly = ['id' => 1, 'role' => 'tenant', 'secondary_roles' => null];
        self::assertTrue(user_can($tenantOnly, 'properties.access'));
        self::assertTrue(user_can($tenantOnly, 'tenants.access'));
        self::assertFalse(user_can($tenantOnly, 'properties.edit'));
    }
}
