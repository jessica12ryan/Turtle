<?php

namespace Tests\Integration;

use App\Core\Database;
use App\Core\ScheduledJobs;

final class ScheduledJobsIntegrationTest extends IntegrationTestCase
{
    public function testRunDueAndLeaseMoveOuts(): void
    {
        // Throttled path (recent check, not forced)
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_moveout_check', ?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)", [date('Y-m-d H:i:s')]);
        ScheduledJobs::runLeaseMoveOuts(false);

        // Force path with an expired main tenant + secondary tenant
        $landlord = $this->insertUser('sched-landlord@example.com', 'landlord');
        $companyId = $this->insertCompany('Sched Co');
        $propId = $this->insertProperty($companyId, $landlord, 'Sched Prop');
        $mainTenant = $this->insertUser('sched-main@example.com', 'tenant');
        $secondary = $this->insertUser('sched-secondary@example.com', 'tenant');
        $staffTenant = $this->insertUser('sched-stafftenant@example.com', 'tenant');
        Database::execute("UPDATE users SET secondary_roles = 'property_manager' WHERE id = ?", [$staffTenant]);

        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, is_main_tenant, move_out_date, created_at, updated_at) VALUES (?, ?, 1, ?, NOW(), NOW())",
            [$propId, $mainTenant, date('Y-m-d', strtotime('-1 day'))]
        );
        $mainPtId = (int)Database::fetch("SELECT id FROM property_tenant WHERE tenant_id = ? ORDER BY id DESC LIMIT 1", [$mainTenant])['id'];
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, is_main_tenant, created_at, updated_at) VALUES (?, ?, 0, NOW(), NOW())",
            [$propId, $secondary]
        );
        $secondaryPtId = (int)Database::fetch("SELECT id FROM property_tenant WHERE tenant_id = ? ORDER BY id DESC LIMIT 1", [$secondary])['id'];

        // A tenant with a staff secondary role should NOT be archived
        $prop2 = $this->insertProperty($companyId, $landlord, 'Sched Prop 2');
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, is_main_tenant, move_out_date, created_at, updated_at) VALUES (?, ?, 1, ?, NOW(), NOW())",
            [$prop2, $staffTenant, date('Y-m-d', strtotime('-1 day'))]
        );
        $staffPtId = (int)Database::fetch("SELECT id FROM property_tenant WHERE tenant_id = ? ORDER BY id DESC LIMIT 1", [$staffTenant])['id'];

        // leases/payments to be archived
        Database::execute("INSERT INTO leases (property_id, tenant_id, title, uploaded_by, created_at, updated_at) VALUES (?, ?, 'Lease', ?, NOW(), NOW())", [$propId, $mainTenant, $landlord]);
        Database::execute("INSERT INTO leases (property_id, tenant_id, title, uploaded_by, created_at, updated_at) VALUES (?, ?, 'Lease', ?, NOW(), NOW())", [$propId, $secondary, $landlord]);
        Database::execute("INSERT INTO leases (property_id, tenant_id, title, uploaded_by, created_at, updated_at) VALUES (?, ?, 'Lease', ?, NOW(), NOW())", [$prop2, $staffTenant, $landlord]);
        Database::execute("INSERT INTO payments (property_id, property_tenant_id, amount, payment_date, recorded_by, created_at, updated_at) VALUES (?, ?, 100, ?, ?, NOW(), NOW())", [$propId, $mainPtId, date('Y-m-d'), $landlord]);
        Database::execute("INSERT INTO payments (property_id, property_tenant_id, amount, payment_date, recorded_by, created_at, updated_at) VALUES (?, ?, 100, ?, ?, NOW(), NOW())", [$propId, $secondaryPtId, date('Y-m-d'), $landlord]);
        Database::execute("INSERT INTO payments (property_id, property_tenant_id, amount, payment_date, recorded_by, created_at, updated_at) VALUES (?, ?, 100, ?, ?, NOW(), NOW())", [$prop2, $staffPtId, date('Y-m-d'), $landlord]);

        Database::execute("DELETE FROM settings WHERE `key` = 'last_moveout_check'");
        ScheduledJobs::runLeaseMoveOuts(true);

        $mainPt = Database::fetch("SELECT * FROM property_tenant WHERE id = ?", [$mainPtId]);
        $secPt = Database::fetch("SELECT * FROM property_tenant WHERE id = ?", [$secondaryPtId]);
        $staffPt = Database::fetch("SELECT * FROM property_tenant WHERE id = ?", [$staffPtId]);
        self::assertNotNull($mainPt['moved_out_at']);
        self::assertNotNull($secPt['moved_out_at']);
        self::assertNotNull($staffPt['moved_out_at']);

        $mainUser = Database::fetch("SELECT archived_at FROM users WHERE id = ?", [$mainTenant]);
        $secUser = Database::fetch("SELECT archived_at FROM users WHERE id = ?", [$secondary]);
        $staffUser = Database::fetch("SELECT archived_at FROM users WHERE id = ?", [$staffTenant]);
        self::assertNotNull($mainUser['archived_at']);
        self::assertNotNull($secUser['archived_at']);
        self::assertNull($staffUser['archived_at']); // staff role kept active

        $mainLease = Database::fetch("SELECT archived_at FROM leases WHERE tenant_id = ? AND property_id = ?", [$mainTenant, $propId]);
        self::assertNotNull($mainLease['archived_at']);
        $staffLease = Database::fetch("SELECT archived_at FROM leases WHERE tenant_id = ? AND property_id = ?", [$staffTenant, $prop2]);
        self::assertNotNull($staffLease['archived_at']);

        // runDue covers both moveouts + reminders + retention
        ScheduledJobs::runDue(true);
    }
}
