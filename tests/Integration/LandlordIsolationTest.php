<?php

namespace Tests\Integration;

use App\Core\Database;

final class LandlordIsolationTest extends IntegrationTestCase
{
    public function testLandlordOnlySeesOwnProperties(): void
    {
        $landlordA = $this->insertUser('a@example.com', 'landlord');
        $landlordB = $this->insertUser('b@example.com', 'landlord');
        $companyA = $this->insertCompany('A Co');
        $companyB = $this->insertCompany('B Co');
        Database::execute('INSERT INTO company_user (company_id, user_id) VALUES (?, ?)', [$companyA, $landlordA]);
        Database::execute('INSERT INTO company_user (company_id, user_id) VALUES (?, ?)', [$companyB, $landlordB]);

        $propA = $this->insertProperty($companyA, $landlordA, 'A Property');
        $propB = $this->insertProperty($companyB, $landlordB, 'B Property');

        $userA = ['id' => $landlordA, 'role' => 'landlord'];

        $ids = accessible_property_ids($userA);
        self::assertContains($propA, $ids);
        self::assertNotContains($propB, $ids);
        self::assertTrue(user_can_access_property($userA, [
            'id' => $propA,
            'company_id' => $companyA,
            'landlord_id' => $landlordA,
            'property_manager_id' => null,
        ]));
        self::assertFalse(user_can_access_property($userA, [
            'id' => $propB,
            'company_id' => $companyB,
            'landlord_id' => $landlordB,
            'property_manager_id' => null,
        ]));
    }

    public function testLandlordCannotSeeOtherLandlordsPropertyEvenInSameCompany(): void
    {
        // Guards against old leaked company memberships making landlords cross-visible.
        $landlordA = $this->insertUser('same-a@example.com', 'landlord');
        $landlordB = $this->insertUser('same-b@example.com', 'landlord');
        $sharedCompany = $this->insertCompany('Shared Co');
        Database::execute('INSERT INTO company_user (company_id, user_id) VALUES (?, ?)', [$sharedCompany, $landlordA]);
        Database::execute('INSERT INTO company_user (company_id, user_id) VALUES (?, ?)', [$sharedCompany, $landlordB]);

        $propA = $this->insertProperty($sharedCompany, $landlordA, 'A Shared Property');
        $propB = $this->insertProperty($sharedCompany, $landlordB, 'B Shared Property');

        $userA = ['id' => $landlordA, 'role' => 'landlord'];
        $ids = accessible_property_ids($userA);
        self::assertContains($propA, $ids);
        self::assertNotContains($propB, $ids);
    }

    public function testAdminSeesAllProperties(): void
    {
        $admin = $this->insertUser('admin@example.com', 'admin');
        $landlordA = $this->insertUser('a2@example.com', 'landlord');
        $landlordB = $this->insertUser('b2@example.com', 'landlord');
        $companyA = $this->insertCompany('A2 Co');
        $companyB = $this->insertCompany('B2 Co');
        $propA = $this->insertProperty($companyA, $landlordA, 'A2 Property');
        $propB = $this->insertProperty($companyB, $landlordB, 'B2 Property');

        $ids = accessible_property_ids(['id' => $admin, 'role' => 'admin']);
        self::assertContains($propA, $ids);
        self::assertContains($propB, $ids);
    }

    public function testPropertyManagerScopedByAssignmentNotLandlord(): void
    {
        $pm = $this->insertUser('pm@example.com', 'property_manager');
        $landlordA = $this->insertUser('a3@example.com', 'landlord');
        $landlordB = $this->insertUser('b3@example.com', 'landlord');
        $companyA = $this->insertCompany('A3 Co');
        $companyB = $this->insertCompany('B3 Co');
        $propA = $this->insertProperty($companyA, $landlordA, 'A3 Property');
        $propB = $this->insertProperty($companyB, $landlordB, 'B3 Property');
        Database::execute('UPDATE properties SET property_manager_id = ? WHERE id = ?', [$pm, $propB]);

        $ids = accessible_property_ids(['id' => $pm, 'role' => 'property_manager']);
        self::assertNotContains($propA, $ids);
        self::assertContains($propB, $ids);
    }

    public function testMaintenanceScopedByCompany(): void
    {
        $maint = $this->insertUser('m@example.com', 'maintenance');
        $landlordA = $this->insertUser('a4@example.com', 'landlord');
        $landlordB = $this->insertUser('b4@example.com', 'landlord');
        $companyA = $this->insertCompany('A4 Co');
        $companyB = $this->insertCompany('B4 Co');
        Database::execute('INSERT INTO company_user (company_id, user_id) VALUES (?, ?)', [$companyA, $maint]);
        $propA = $this->insertProperty($companyA, $landlordA, 'A4 Property');
        $propB = $this->insertProperty($companyB, $landlordB, 'B4 Property');

        $ids = accessible_property_ids(['id' => $maint, 'role' => 'maintenance']);
        self::assertContains($propA, $ids);
        self::assertNotContains($propB, $ids);
    }
}
