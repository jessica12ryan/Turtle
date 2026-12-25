<?php

namespace Tests\Integration;

use App\Core\Access;
use App\Core\Database;

final class AccessCoverageMoreIntegrationTest extends IntegrationTestCase
{
    public function testAdminIdsLandlordTenantIdsAndManagerRelations(): void
    {
        $adminA = $this->insertUser('admin-a@example.com', 'admin');
        $adminB = $this->insertUser('admin-b@example.com', 'admin');
        $landlord = $this->insertUser('landlord-a@example.com', 'landlord');
        $managerA = $this->insertUser('manager-a@example.com', 'property_manager');
        $managerB = $this->insertUser('manager-b@example.com', 'property_manager');
        $tenant = $this->insertUser('tenant-a@example.com', 'tenant');
        $otherTenant = $this->insertUser('tenant-b@example.com', 'tenant');

        $companyId = $this->insertCompany('Access Co');
        $prop1 = $this->insertProperty($companyId, $landlord, 'Prop 1');
        $prop2 = $this->insertProperty($companyId, $landlord, 'Prop 2');

        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$managerA, $prop1]);
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$managerB, $prop2]);
        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, created_at) VALUES (?, ?, NOW())", [$prop1, $tenant]);
        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, moved_out_at, created_at, updated_at) VALUES (?, ?, NOW(), NOW(), NOW())", [$prop2, $otherTenant]);

        $adminIds = Access::adminIds();
        self::assertContains($adminA, $adminIds);
        self::assertContains($adminB, $adminIds);

        $tenantIds = Access::landlordTenantIds($landlord);
        self::assertContains($tenant, $tenantIds);
        self::assertNotContains($otherTenant, $tenantIds); // moved out

        self::assertTrue(Access::managesForLandlord($managerA, $landlord));
        self::assertTrue(Access::managesForLandlord($managerB, $landlord));
        self::assertFalse(Access::managesForLandlord($managerA, 999999));

        self::assertTrue(Access::propertyManagersShareLandlord($managerA, $managerB));
        self::assertFalse(Access::propertyManagersShareLandlord($managerA, 999999));
    }

    public function testRequireAllowsTrue(): void
    {
        Access::require(true);
        self::addToAssertionCount(1); // no exception/exit
    }
}
