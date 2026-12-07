<?php

namespace Tests\Integration;

use App\Core\Database;

final class FunctionsDbIntegrationTest extends IntegrationTestCase
{
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = $this->insertUser('func-admin@example.com', 'admin');
        $_SESSION['user_id'] = $this->adminId;
    }

    public function testSettingsHelpers(): void
    {
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('site_name', 'Turtle Test') ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('default_country', 'US') ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('setup_complete', '1') ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");

        clearSettingCache();
        self::assertSame('Turtle Test', site_name());
        self::assertSame('US', default_country());
        self::assertSame('Turtle Test', getCachedSetting('site_name', 300));
        clearSettingCache('site_name');
        self::assertTrue(setup_is_complete());
        self::assertFalse(setup_is_fresh());
    }

    public function testLogActivityInsertsRow(): void
    {
        log_activity('test.action', 'did a thing');
        $row = Database::fetch("SELECT * FROM activity_logs WHERE action = ? ORDER BY id DESC LIMIT 1", ['test.action']);
        self::assertNotNull($row);
        self::assertSame('did a thing', $row['description'] ?? null);
        self::assertSame($this->adminId, (int) ($row['user_id'] ?? 0));
    }

    public function testPermissionHelpers(): void
    {
        // default mode is role-based unless settings override
        $mode = permissionsMode();
        self::assertContains($mode, ['default', 'role', 'custom']);

        $admin = Database::fetch("SELECT * FROM users WHERE id = ?", [$this->adminId]);
        self::assertIsArray($admin);
        self::assertTrue(user_can($admin, 'home.access'));
        self::assertTrue(can('home.access'));
    }

    public function testUserCompanyAndPropertyAccessHelpers(): void
    {
        $companyId = Database::insert("INSERT INTO companies (name, created_at, updated_at) VALUES (?, NOW(), NOW())", ['Acme Co']);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $this->adminId]);
        $ids = user_company_ids($this->adminId);
        self::assertContains($companyId, $ids);

        $propertyId = Database::insert(
            "INSERT INTO properties (company_id, landlord_id, name, address, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())",
            [$companyId, $this->adminId, 'P', 'Addr']
        );
        $property = Database::fetch("SELECT * FROM properties WHERE id = ?", [$propertyId]);
        $user = Database::fetch("SELECT * FROM users WHERE id = ?", [$this->adminId]);
        self::assertIsArray($property);
        self::assertIsArray($user);
        self::assertTrue(user_can_access_property($user, $property));

        $accessible = accessible_property_ids($user);
        self::assertContains($propertyId, $accessible);
    }

    public function testCanModifyResource(): void
    {
        $owner = Database::fetch("SELECT * FROM users WHERE id = ?", [$this->adminId]);
        self::assertIsArray($owner);
        self::assertTrue(can_modify_resource(['created_by' => $this->adminId], $owner));

        $otherId = $this->insertUser('other@example.com', 'tenant');
        $other = Database::fetch("SELECT * FROM users WHERE id = ?", [$otherId]);
        self::assertIsArray($other);
        self::assertFalse(can_modify_resource(['created_by' => 999999], $other));
    }
}
