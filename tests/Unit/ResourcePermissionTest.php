<?php

namespace Tests\Unit;

use Tests\TestCase;

final class ResourcePermissionTest extends TestCase
{
    public function testAdminCanModifyAnyResource(): void
    {
        $admin = ['id' => 1, 'role' => 'admin'];
        $resource = ['created_by' => 2, 'created_by_role' => 'landlord', 'created_by_secondary_roles' => null];
        self::assertTrue(can_modify_resource($resource, $admin));
    }

    public function testCreatorCanModifyOwnResource(): void
    {
        $pm = ['id' => 5, 'role' => 'property_manager'];
        $resource = ['created_by' => 5, 'created_by_role' => 'property_manager', 'created_by_secondary_roles' => null];
        self::assertTrue(can_modify_resource($resource, $pm));
    }

    public function testPropertyManagerCannotModifyOtherPmLandlordOrAdminResources(): void
    {
        $pm = ['id' => 5, 'role' => 'property_manager'];
        self::assertFalse(can_modify_resource(
            ['created_by' => 6, 'created_by_role' => 'property_manager', 'created_by_secondary_roles' => null],
            $pm
        ));
        self::assertFalse(can_modify_resource(
            ['created_by' => 7, 'created_by_role' => 'landlord', 'created_by_secondary_roles' => null],
            $pm
        ));
        self::assertFalse(can_modify_resource(
            ['created_by' => 8, 'created_by_role' => 'admin', 'created_by_secondary_roles' => null],
            $pm
        ));
    }

    public function testLandlordCannotModifyOtherLandlordOrAdminResources(): void
    {
        $landlord = ['id' => 5, 'role' => 'landlord'];
        self::assertFalse(can_modify_resource(
            ['created_by' => 6, 'created_by_role' => 'landlord', 'created_by_secondary_roles' => null],
            $landlord
        ));
        self::assertFalse(can_modify_resource(
            ['created_by' => 7, 'created_by_role' => 'admin', 'created_by_secondary_roles' => null],
            $landlord
        ));
        self::assertTrue(can_modify_resource(
            ['created_by' => 8, 'created_by_role' => 'property_manager', 'created_by_secondary_roles' => null],
            $landlord
        ));
    }

    public function testUnknownCreatorIsDeniedForNonAdmin(): void
    {
        $pm = ['id' => 5, 'role' => 'property_manager'];
        $resource = ['created_by' => 0, 'created_by_role' => null, 'created_by_secondary_roles' => null];
        self::assertFalse(can_modify_resource($resource, $pm));
    }
}
