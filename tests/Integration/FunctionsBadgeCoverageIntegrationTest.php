<?php

namespace Tests\Integration;

use App\Core\Database;

final class FunctionsBadgeCoverageIntegrationTest extends IntegrationTestCase
{
    public function testApplicationUnseenCountAndBadges(): void
    {
        $adminId = $this->insertUser('badge-admin@example.com', 'admin');
        $admin = Database::fetch("SELECT * FROM users WHERE id = ?", [$adminId]);
        self::assertIsArray($admin);
        $_SESSION['user_id'] = $adminId;
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('applications_enabled','1') ON DUPLICATE KEY UPDATE `value`='1'");
        clearSettingCache();

        $companyId = $this->insertCompany('Badge Co');
        $propId = $this->insertProperty($companyId, $adminId, 'Badge Prop');
        Database::execute("UPDATE properties SET listed = 1, rent_amount = 1000, rent_due_day = 1 WHERE id = ?", [$propId]);

        // unseen application
        Database::execute(
            "INSERT INTO tenant_applications (property_id, status, data, created_at, updated_at) VALUES (?, 'new', ?, NOW(), NOW())",
            [$propId, json_encode(['name' => 'Test'])]
        );
        $count = application_unseen_count_for_user($admin);
        self::assertGreaterThanOrEqual(1, $count);

        // overdue preventive maintenance item => red badge
        Database::execute(
            "INSERT INTO preventive_maintenance_items (property_id, title, description, initial_service_date, next_service_date, service_interval, created_by, created_at, updated_at)
             VALUES (?, 'PM', '', ?, ?, 'monthly', ?, NOW(), NOW())",
            [$propId, date('Y-m-d', strtotime('-60 days')), date('Y-m-d', strtotime('-1 day')), $adminId]
        );
        $pmBadge = preventive_maintenance_badge_for_user($admin);
        self::assertSame('red', $pmBadge);

        $tenantId = $this->insertUser('badge-tenant@example.com', 'tenant');
        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, is_main_tenant, created_at, updated_at) VALUES (?, ?, 1, NOW(), NOW())", [$propId, $tenantId]);
        $propBadge = property_status_badge_for_user($admin);
        self::assertTrue($propBadge === null || in_array($propBadge, ['red', 'yellow'], true));

        // also exercise as non-admin with no access
        $pmUser = Database::fetch("SELECT * FROM users WHERE id = ?", [$tenantId]);
        self::assertIsArray($pmUser);
        self::assertSame(0, application_unseen_count_for_user($pmUser));
    }
}
