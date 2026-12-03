<?php

namespace Tests\Unit;

use Tests\TestCase;

final class RoleScopingTest extends TestCase
{
    public function testSecondaryRolesAreHonoured(): void
    {
        $user = ['id' => 1, 'role' => 'tenant', 'secondary_roles' => ' property_manager, landlord '];

        self::assertTrue(has_role($user, 'property_manager'));
        self::assertTrue(is_property_manager_user($user));
        self::assertFalse(is_tenant_only_user($user), 'a tenant with staff roles is not tenant-only');
        self::assertTrue(user_can($user, 'tickets.assign'), 'secondary PM permissions must count');
    }

    public function testTenantOnlyUsersHaveTenantPermissionsOnly(): void
    {
        $user = ['id' => 2, 'role' => 'tenant', 'secondary_roles' => ''];

        self::assertTrue(is_tenant_only_user($user));
        self::assertTrue(user_can($user, 'tickets.access'));
        self::assertFalse(user_can($user, 'tickets.assign'));
        self::assertFalse(is_admin_user($user));
    }

    public function testAdminHasEveryPermission(): void
    {
        $user = ['id' => 3, 'role' => 'admin', 'secondary_roles' => ''];
        self::assertTrue(user_can($user, 'anything.at.all'));
    }

    public function testHighestRoleFollowsPrecedence(): void
    {
        self::assertSame(
            'property_manager',
            highest_role(['role' => 'tenant', 'secondary_roles' => 'maintenance,property_manager'])
        );
        self::assertSame(
            'maintenance',
            highest_role(['role' => 'tenant', 'secondary_roles' => 'maintenance'])
        );
        self::assertSame('tenant', highest_role(['role' => 'tenant', 'secondary_roles' => '']));
        self::assertNull(highest_role([]));
    }

    public function testTenantSecondaryRolesAreLimitedToStaffRoles(): void
    {
        self::assertSame(['property_manager', 'maintenance'], tenant_secondary_roles());
        self::assertTrue(is_staff_access_user(['role' => 'tenant', 'secondary_roles' => 'property_manager']));
        self::assertFalse(is_staff_access_user(['role' => 'tenant', 'secondary_roles' => '']));
        self::assertTrue(is_tenant_user(['role' => 'tenant', 'secondary_roles' => 'maintenance']));
    }
}
