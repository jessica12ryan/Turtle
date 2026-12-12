<?php

namespace Tests\Integration;

use App\Core\Access;
use App\Core\Database;

final class MessengerAccessIntegrationTest extends IntegrationTestCase
{
    /** @return array<string,int> */
    private function fixture(): array
    {
        $company = $this->insertCompany('Managed Co');
        $otherCompany = $this->insertCompany('Other Co');
        $landlord = $this->insertUser('mlandlord@msg.test', 'landlord');
        $manager = $this->insertUser('pm@msg.test', 'property_manager');
        $otherManager = $this->insertUser('other-pm@msg.test', 'property_manager');
        $tenant = $this->insertUser('mtenant@msg.test', 'tenant');
        $otherTenant = $this->insertUser('otenant@msg.test', 'tenant');
        $admin = $this->insertUser('madmin@msg.test', 'admin');
        $maintenance = $this->insertUser('mmaint@msg.test', 'maintenance');
        $otherMaintenance = $this->insertUser('omaint@msg.test', 'maintenance');

        foreach ([$landlord, $manager, $maintenance] as $userId) {
            Database::execute(
                'INSERT INTO company_user (company_id, user_id) VALUES (?, ?)',
                [$company, $userId]
            );
        }
        foreach ([$otherManager, $otherMaintenance] as $userId) {
            Database::execute(
                'INSERT INTO company_user (company_id, user_id) VALUES (?, ?)',
                [$otherCompany, $userId]
            );
        }

        $property = Database::insert(
            "INSERT INTO properties (landlord_id, company_id, property_manager_id, name, created_at, updated_at)
             VALUES (?, ?, ?, 'Managed Property', NOW(), NOW())",
            [$landlord, $company, $manager]
        );
        $otherProperty = Database::insert(
            "INSERT INTO properties (landlord_id, company_id, property_manager_id, name, created_at, updated_at)
             VALUES (?, ?, ?, 'Other Property', NOW(), NOW())",
            [$landlord, $otherCompany, $otherManager]
        );

        Database::execute(
            'INSERT INTO property_tenant (property_id, tenant_id, is_main_tenant) VALUES (?, ?, 1)',
            [$property, $tenant]
        );
        Database::execute(
            'INSERT INTO property_tenant (property_id, tenant_id, is_main_tenant) VALUES (?, ?, 1)',
            [$otherProperty, $otherTenant]
        );

        return compact(
            'company',
            'otherCompany',
            'landlord',
            'manager',
            'otherManager',
            'tenant',
            'otherTenant',
            'admin',
            'maintenance',
            'otherMaintenance',
            'property',
            'otherProperty'
        );
    }

    /** @return array<string,mixed> */
    private function userRow(int $id): array
    {
        $row = Database::fetch("SELECT id, role, secondary_roles FROM users WHERE id = ?", [$id]);
        self::assertNotEmpty($row);
        return $row;
    }

    public function testPropertyManagerOnlyMessagesTenantsTheyManage(): void
    {
        $f = $this->fixture();
        $pm = $this->userRow($f['manager']);

        self::assertContains($f['tenant'], Access::managedTenantIds($f['manager']));
        self::assertNotContains($f['otherTenant'], Access::managedTenantIds($f['manager']));
        self::assertTrue(Access::canMessage($this->userRow($f['tenant']), $pm));
        self::assertFalse(Access::canMessage($this->userRow($f['otherTenant']), $pm));

        // Staff remain reachable by property managers.
        self::assertTrue(Access::canMessage($this->userRow($f['landlord']), $pm));
        self::assertTrue(Access::canMessage($this->userRow($f['otherManager']), $pm));
    }

    public function testLandlordAndPropertyManagerMessagingBoundaries(): void
    {
        $f = $this->fixture();
        $landlord = $this->userRow($f['landlord']);
        $otherLandlord = $this->userRow($this->insertUser('other-landlord@msg.test', 'landlord'));
        $pm = $this->userRow($f['manager']);

        // Landlord cannot message another landlord.
        self::assertFalse(Access::canMessage($otherLandlord, $landlord));

        // Landlord can message own tenant but not another landlord's tenant.
        self::assertTrue(Access::canMessage($this->userRow($f['tenant']), $landlord));
        $otherLandlordId = (int)$otherLandlord['id'];
        $otherCompany = $this->insertCompany('Other Landlord Co');
        $otherProp = Database::insert(
            "INSERT INTO properties (landlord_id, company_id, property_manager_id, name, created_at, updated_at)
             VALUES (?, ?, NULL, 'Other Landlord Property', NOW(), NOW())",
            [$otherLandlordId, $otherCompany]
        );
        $otherTenantId = $this->insertUser('other-landlord-tenant@msg.test', 'tenant');
        Database::execute(
            'INSERT INTO property_tenant (property_id, tenant_id, is_main_tenant) VALUES (?, ?, 1)',
            [$otherProp, $otherTenantId]
        );
        self::assertFalse(Access::canMessage($this->userRow($otherTenantId), $landlord));

        // PM cannot message a landlord they do not manage properties for.
        self::assertFalse(Access::canMessage($otherLandlord, $pm));
        // PM can still message a landlord they manage for (existing fixture).
        self::assertTrue(Access::canMessage($landlord, $pm));

        // PMs can message each other only when they manage properties for the same landlord.
        self::assertTrue(Access::canMessage($this->userRow($f['otherManager']), $pm));
        $isolatedLandlord = $this->insertUser('isolated-landlord@msg.test', 'landlord');
        $isolatedCompany = $this->insertCompany('Isolated Co');
        $isolatedPmId = $this->insertUser('isolated-pm@msg.test', 'property_manager');
        Database::insert(
            "INSERT INTO properties (landlord_id, company_id, property_manager_id, name, created_at, updated_at)
             VALUES (?, ?, ?, 'Isolated Property', NOW(), NOW())",
            [$isolatedLandlord, $isolatedCompany, $isolatedPmId]
        );
        self::assertFalse(Access::canMessage($this->userRow($isolatedPmId), $pm));
    }

    public function testTenantOnlyMessagesRelevantPropertyStaffAndAdmins(): void
    {
        $f = $this->fixture();
        $tenant = $this->userRow($f['tenant']);

        self::assertSame([$f['manager']], Access::propertyManagersForTenant($f['tenant']));
        self::assertSame([$f['landlord']], Access::landlordsForTenant($f['tenant']));
        self::assertContains($f['maintenance'], Access::maintenanceIdsForTenant($f['tenant']));
        self::assertNotContains($f['otherMaintenance'], Access::maintenanceIdsForTenant($f['tenant']));

        self::assertTrue(Access::canMessage($this->userRow($f['manager']), $tenant));
        self::assertTrue(Access::canMessage($this->userRow($f['landlord']), $tenant));
        self::assertTrue(Access::canMessage($this->userRow($f['maintenance']), $tenant));
        self::assertTrue(Access::canMessage($this->userRow($f['admin']), $tenant));

        self::assertFalse(Access::canMessage($this->userRow($f['otherManager']), $tenant));
        self::assertFalse(Access::canMessage($this->userRow($f['otherMaintenance']), $tenant));
        self::assertFalse(Access::canMessage($this->userRow($f['otherTenant']), $tenant));
    }

    public function testAdminCanMessageAnyone(): void
    {
        $f = $this->fixture();
        $admin = $this->userRow($f['admin']);

        self::assertTrue(Access::canMessage($this->userRow($f['tenant']), $admin));
        self::assertTrue(Access::canMessage($this->userRow($f['otherTenant']), $admin));
    }

    public function testMovedOutTenantLosesPropertyScopedMessagingAccess(): void
    {
        $f = $this->fixture();
        Database::execute(
            'UPDATE property_tenant SET moved_out_at = NOW() WHERE property_id = ? AND tenant_id = ?',
            [$f['property'], $f['tenant']]
        );

        self::assertSame([], Access::propertyManagersForTenant($f['tenant']));
        self::assertSame([], Access::landlordsForTenant($f['tenant']));
        self::assertSame([], Access::maintenanceIdsForTenant($f['tenant']));
        self::assertSame([], Access::managedTenantIds($f['manager']));
        self::assertFalse(Access::canMessage($this->userRow($f['manager']), $this->userRow($f['tenant'])));
        self::assertFalse(Access::canMessage($this->userRow($f['landlord']), $this->userRow($f['tenant'])));
        self::assertFalse(Access::canMessage($this->userRow($f['maintenance']), $this->userRow($f['tenant'])));
        self::assertTrue(Access::canMessage($this->userRow($f['admin']), $this->userRow($f['tenant'])));
    }
}
