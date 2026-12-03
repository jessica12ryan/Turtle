<?php

namespace Tests\Integration;

use App\Core\Access;
use App\Core\Database;

final class ScopingIntegrationTest extends IntegrationTestCase
{
    public function testSecondaryPropertyManagerRoleScopesToManagedProperties(): void
    {
        $landlord = $this->insertUser('scoping-landlord@example.com', 'landlord');
        $manager = $this->insertUser('scoping-manager@example.com', 'tenant');
        $company = $this->insertCompany();
        $managed = $this->insertProperty($company, $landlord, 'Managed Property');
        $other = $this->insertProperty($company, $landlord, 'Other Property');

        Database::execute("UPDATE users SET secondary_roles = 'property_manager' WHERE id = ?", [$manager]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$company, $manager]);
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$manager, $managed]);

        $user = Database::fetch("SELECT * FROM users WHERE id = ?", [$manager]);
        self::assertNotNull($user);

        $ids = accessible_property_ids($user);
        self::assertContains($managed, $ids, 'a secondary PM role must expose managed properties');
        self::assertNotContains($other, $ids, 'unmanaged properties must stay hidden');
        self::assertTrue(user_can($user, 'tickets.assign'), 'secondary role permissions must apply');
    }

    public function testTenantWithStaffRoleKeepsStaffScopeButNotResidenceStaffAuthority(): void
    {
        $landlord = $this->insertUser('scoping-multi-landlord@example.com', 'landlord');
        $user = $this->insertUser('scoping-multi-tenant@example.com', 'tenant');
        $company = $this->insertCompany();
        $home = $this->insertProperty($company, $landlord, 'Their Home');
        $managed = $this->insertProperty($company, $landlord, 'Managed Property');
        $other = $this->insertProperty($company, $landlord, 'Other Property');

        Database::execute("UPDATE users SET secondary_roles = 'property_manager' WHERE id = ?", [$user]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$company, $user]);
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$user, $managed]);
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$home, $user]
        );

        $record = Database::fetch("SELECT * FROM users WHERE id = ?", [$user]);
        self::assertNotNull($record);

        $ids = accessible_property_ids($record);
        self::assertNotContains($home, $ids, 'residence must not be part of staff scope');
        self::assertContains($managed, $ids, 'managed properties must be accessible');
        self::assertNotContains($other, $ids, 'unrelated properties must stay hidden');

        self::assertTrue(Access::property($home, $record), 'tenant can still read their residence');
        self::assertFalse(Access::staffProperty($home, $record), 'residence must not grant staff authority');
        self::assertTrue(Access::staffProperty($managed, $record));
    }

    public function testTenantPropertyManagerCannotManageCoTenantAtResidence(): void
    {
        $landlord = $this->insertUser('scoping-cotenant-landlord@example.com', 'landlord');
        $actor = $this->insertUser('scoping-cotenant-pm@example.com', 'tenant');
        $victim = $this->insertUser('scoping-cotenant-victim@example.com', 'tenant');
        $company = $this->insertCompany();
        $home = $this->insertProperty($company, $landlord, 'Shared Home');
        $managed = $this->insertProperty($company, $landlord, 'Managed Property');

        Database::execute("UPDATE users SET secondary_roles = 'property_manager' WHERE id = ?", [$actor]);
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$actor, $managed]);
        foreach ([$actor, $victim] as $tenantId) {
            Database::execute(
                "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
                [$home, $tenantId]
            );
        }

        $actorUser = Database::fetch("SELECT * FROM users WHERE id = ?", [$actor]);
        self::assertNotNull($actorUser);

        self::assertFalse(Access::tenant($victim, $actorUser), 'tenant+PM must not manage co-tenants at residence');
        self::assertTrue(Access::tenant($actor, $actorUser), 'self access remains allowed');

        $otherTenant = $this->insertUser('scoping-managed-tenant@example.com', 'tenant');
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$managed, $otherTenant]
        );
        self::assertTrue(Access::tenant($otherTenant, $actorUser), 'PM may manage tenants at assigned property');
    }

    public function testTenantPropertyManagerCanAccessManagedPropertyWithoutCompanyMembership(): void
    {
        $landlord = $this->insertUser('scoping-nocompany-landlord@example.com', 'landlord');
        $manager = $this->insertUser('scoping-nocompany-manager@example.com', 'tenant');
        $company = $this->insertCompany();
        $managed = $this->insertProperty($company, $landlord, 'Managed Property');
        $other = $this->insertProperty($company, $landlord, 'Other Property');

        Database::execute("UPDATE users SET secondary_roles = 'property_manager' WHERE id = ?", [$manager]);
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$manager, $managed]);

        $user = Database::fetch("SELECT * FROM users WHERE id = ?", [$manager]);
        self::assertNotNull($user);

        $ids = accessible_property_ids($user);
        self::assertContains($managed, $ids, 'PM-managed property should be accessible without company membership');
        self::assertNotContains($other, $ids);
        self::assertTrue(user_can_access_property($user, [
            'company_id' => $company,
            'property_manager_id' => $manager,
        ]));
    }

    public function testTenantOnlyUserHasNoStaffPropertyScope(): void
    {
        $landlord = $this->insertUser('scoping-owner@example.com', 'landlord');
        $tenant = $this->insertUser('scoping-tenant@example.com', 'tenant');
        $company = $this->insertCompany();
        $mine = $this->insertProperty($company, $landlord, 'My Property');

        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$mine, $tenant]
        );

        $user = Database::fetch("SELECT * FROM users WHERE id = ?", [$tenant]);
        self::assertNotNull($user);
        self::assertSame([], accessible_property_ids($user));
        self::assertTrue(Access::property($mine, $user));
        self::assertFalse(Access::staffProperty($mine, $user));
    }
}
