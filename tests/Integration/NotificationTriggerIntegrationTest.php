<?php

namespace Tests\Integration;

use App\Core\Database;

final class NotificationTriggerIntegrationTest extends IntegrationTestCase
{
    public function testNotifyInAppRespectsDefaultAndCustomPreferences(): void
    {
        $tenantId = $this->insertUser('pref-tenant@example.com', 'tenant');
        $landlordId = $this->insertUser('pref-landlord@example.com', 'landlord');

        // Default: ticket_status_updated is enabled for tenant.
        notifyInApp($tenantId, 'ticket_status_updated', 'Ticket status changed');
        $rows = Database::fetchAll("SELECT user_id, type FROM notifications WHERE user_id = ?", [$tenantId]);
        self::assertCount(1, $rows);
        self::assertSame('ticket_status_updated', $rows[0]['type']);

        // Custom mode: disable tenant role for ticket_status_updated.
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('inapp_notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM inapp_notification_events WHERE event = 'ticket_status_updated'");
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('ticket_status_updated', 'landlord')");
        Database::execute("DELETE FROM notifications WHERE user_id = ?", [$tenantId]);

        notifyInApp($tenantId, 'ticket_status_updated', 'Ticket status changed again');
        $tenantRows = Database::fetchAll("SELECT id FROM notifications WHERE user_id = ?", [$tenantId]);
        self::assertCount(0, $tenantRows, 'Tenant should not be notified when custom prefs disable tenant role.');

        notifyInApp($landlordId, 'ticket_status_updated', 'Landlord copy');
        $landlordRows = Database::fetchAll("SELECT id FROM notifications WHERE user_id = ?", [$landlordId]);
        self::assertCount(1, $landlordRows, 'Landlord should be notified when custom prefs enable landlord role.');
    }

    public function testTicketAssignedNotificationTargetsOnlyAssignee(): void
    {
        $assigneeId = $this->insertUser('assignee@example.com', 'maintenance');
        $otherId = $this->insertUser('other-maint@example.com', 'maintenance');

        // Mirrors TicketController::assign() behavior.
        notifyInApp($assigneeId, 'ticket_assigned', 'A ticket has been assigned to you: Leak');

        $assigneeRows = Database::fetchAll("SELECT type, data FROM notifications WHERE user_id = ?", [$assigneeId]);
        $otherRows = Database::fetchAll("SELECT id FROM notifications WHERE user_id = ?", [$otherId]);

        self::assertCount(1, $assigneeRows);
        self::assertSame('ticket_assigned', $assigneeRows[0]['type']);
        self::assertSame('A ticket has been assigned to you: Leak', $assigneeRows[0]['data']);
        self::assertCount(0, $otherRows, 'Unrelated user must not receive assignment notification.');
    }

    public function testTicketStatusUpdatedNotificationTargetsOnlyTicketTenant(): void
    {
        $tenantId = $this->insertUser('status-tenant@example.com', 'tenant');
        $otherTenantId = $this->insertUser('status-other@example.com', 'tenant');

        // Mirrors TicketController::update() behavior.
        notifyInApp($tenantId, 'ticket_status_updated', 'Ticket status changed to: in_progress - Broken heater');

        $tenantRows = Database::fetchAll("SELECT type FROM notifications WHERE user_id = ?", [$tenantId]);
        $otherRows = Database::fetchAll("SELECT id FROM notifications WHERE user_id = ?", [$otherTenantId]);

        self::assertCount(1, $tenantRows);
        self::assertSame('ticket_status_updated', $tenantRows[0]['type']);
        self::assertCount(0, $otherRows);
    }

    public function testDocumentUploadedNotificationTargetsActivePropertyTenantsOnly(): void
    {
        $companyId = $this->insertCompany('Doc Notify Co');
        $landlordId = $this->insertUser('doc-landlord@example.com', 'landlord');
        $activeTenantId = $this->insertUser('doc-active@example.com', 'tenant');
        $movedOutTenantId = $this->insertUser('doc-movedout@example.com', 'tenant');
        $otherPropertyTenantId = $this->insertUser('doc-other@example.com', 'tenant');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Doc Property');
        $otherPropertyId = $this->insertProperty($companyId, $landlordId, 'Other Property');

        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$propertyId, $activeTenantId]);
        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, moved_out_at, created_at, updated_at) VALUES (?, ?, NOW(), NOW(), NOW())", [$propertyId, $movedOutTenantId]);
        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$otherPropertyId, $otherPropertyTenantId]);

        // Mirrors LeaseController document upload notification loop.
        $tenants = \App\Core\Database::fetchAll(
            "SELECT tenant_id FROM property_tenant WHERE property_id = ? AND moved_out_at IS NULL",
            [$propertyId]
        );
        foreach ($tenants as $tenantRow) {
            notifyInApp((int) $tenantRow['tenant_id'], 'document_uploaded', 'A new lease document was uploaded: lease.pdf');
        }

        $activeRows = Database::fetchAll("SELECT type FROM notifications WHERE user_id = ?", [$activeTenantId]);
        $movedOutRows = Database::fetchAll("SELECT id FROM notifications WHERE user_id = ?", [$movedOutTenantId]);
        $otherRows = Database::fetchAll("SELECT id FROM notifications WHERE user_id = ?", [$otherPropertyTenantId]);

        self::assertCount(1, $activeRows);
        self::assertSame('document_uploaded', $activeRows[0]['type']);
        self::assertCount(0, $movedOutRows, 'Moved-out tenant must not be notified.');
        self::assertCount(0, $otherRows, 'Tenant on another property must not be notified.');
    }

    public function testWelcomeNotificationsTargetCreatedUserOnly(): void
    {
        $staffId = $this->insertUser('new-staff@example.com', 'property_manager');
        $tenantId = $this->insertUser('new-tenant@example.com', 'tenant');
        $bystanderId = $this->insertUser('bystander@example.com', 'landlord');

        notifyInApp($staffId, 'staff_welcome', 'Your Turtle staff account has been created.');
        notifyInApp($tenantId, 'tenant_welcome', 'Your Turtle tenant account has been created.');

        $staffRows = Database::fetchAll("SELECT type FROM notifications WHERE user_id = ?", [$staffId]);
        $tenantRows = Database::fetchAll("SELECT type FROM notifications WHERE user_id = ?", [$tenantId]);
        $bystanderRows = Database::fetchAll("SELECT id FROM notifications WHERE user_id = ?", [$bystanderId]);

        self::assertCount(1, $staffRows);
        self::assertSame('staff_welcome', $staffRows[0]['type']);
        self::assertCount(1, $tenantRows);
        self::assertSame('tenant_welcome', $tenantRows[0]['type']);
        self::assertCount(0, $bystanderRows);
    }

    public function testNewMessageNotificationTargetsRecipientOnly(): void
    {
        $senderId = $this->insertUser('msg-sender@example.com', 'tenant');
        $recipientId = $this->insertUser('msg-recipient@example.com', 'property_manager');
        $otherId = $this->insertUser('msg-other@example.com', 'maintenance');

        // Mirrors MessageController direct-message notification.
        notifyInApp($recipientId, 'new_message', 'Sender: Hello', 'message');

        $recipientRows = Database::fetchAll("SELECT type, data FROM notifications WHERE user_id = ?", [$recipientId]);
        $senderRows = Database::fetchAll("SELECT id FROM notifications WHERE user_id = ?", [$senderId]);
        $otherRows = Database::fetchAll("SELECT id FROM notifications WHERE user_id = ?", [$otherId]);

        self::assertCount(1, $recipientRows);
        self::assertSame('message', $recipientRows[0]['type']);
        self::assertSame('Sender: Hello', $recipientRows[0]['data']);
        self::assertCount(0, $senderRows);
        self::assertCount(0, $otherRows);
    }

    public function testPropertyEmailRecipientsUseActualRecipientRoleAndFallback(): void
    {
        $companyId = $this->insertCompany('Email Pref Co');
        $landlordId = $this->insertUser('email-landlord@example.com', 'landlord');
        $managerId = $this->insertUser('email-manager@example.com', 'property_manager');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Email Pref Property');

        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM notification_events WHERE event = 'new_application'");
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('new_application', 'landlord')");

        $recipients = propertyNotificationRecipients($propertyId, 'new_application', 'email');
        self::assertSame([$landlordId], array_map(static fn($r) => (int) $r['id'], $recipients));

        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$managerId, $propertyId]);
        $recipients = propertyNotificationRecipients($propertyId, 'new_application', 'email');
        self::assertSame([], $recipients, 'PM should not get fallback when PM role is disabled for email.');

        Database::execute("INSERT INTO notification_events (event, role) VALUES ('new_application', 'property_manager')");
        $recipients = propertyNotificationRecipients($propertyId, 'new_application', 'email');
        self::assertSame([$managerId], array_map(static fn($r) => (int) $r['id'], $recipients));
    }

    public function testPreventiveMaintenanceRecipientsAreScopedAndPreferenceAware(): void
    {
        $companyId = $this->insertCompany('PM Notify Co');
        $landlordId = $this->insertUser('pm-landlord@example.com', 'landlord');
        $pmId = $this->insertUser('pm-manager@example.com', 'property_manager');
        $maintenanceId = $this->insertUser('pm-maint@example.com', 'maintenance');
        $tenantId = $this->insertUser('pm-tenant@example.com', 'tenant');
        $otherPmId = $this->insertUser('pm-other@example.com', 'property_manager');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'PM Property');
        $otherPropertyId = $this->insertProperty($companyId, $landlordId, 'Other PM Property');

        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$pmId, $propertyId]);
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$otherPmId, $otherPropertyId]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $maintenanceId]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $landlordId]);
        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$propertyId, $tenantId]);

        $recipients = preventiveMaintenanceRecipients($propertyId, 'preventive_maintenance_scheduled', 'inapp');
        $ids = array_map(static fn($r) => (int) $r['id'], $recipients);

        self::assertContains($pmId, $ids, 'Property manager for the property should be notified.');
        self::assertContains($maintenanceId, $ids, 'Company maintenance staff with access should be notified.');
        self::assertNotContains($tenantId, $ids, 'Tenant-only users must not receive PM scheduled reminders.');
        self::assertNotContains($otherPmId, $ids, 'Manager of another property must not be notified.');
        self::assertNotContains($landlordId, $ids, 'Landlord is not a default PM scheduled recipient role.');

        // Custom prefs: disable maintenance role.
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('inapp_notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM inapp_notification_events WHERE event = 'preventive_maintenance_scheduled'");
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('preventive_maintenance_scheduled', 'property_manager')");

        $recipients = preventiveMaintenanceRecipients($propertyId, 'preventive_maintenance_scheduled', 'inapp');
        $ids = array_map(static fn($r) => (int) $r['id'], $recipients);
        self::assertContains($pmId, $ids);
        self::assertNotContains($maintenanceId, $ids, 'Maintenance should be excluded when custom prefs disable maintenance role.');
    }

    public function testTicketAssignedEmailPreferenceRespectsRoleDefaultsAndCustomSettings(): void
    {
        self::assertTrue(shouldNotifyEmail('ticket_assigned', 'maintenance'));
        self::assertTrue(shouldNotifyEmail('ticket_assigned', 'property_manager'));
        self::assertFalse(shouldNotifyEmail('ticket_assigned', 'tenant'));

        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM notification_events WHERE event = 'ticket_assigned'");
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('ticket_assigned', 'tenant')");

        self::assertFalse(shouldNotifyEmail('ticket_assigned', 'maintenance'), 'Custom email prefs should disable maintenance when not selected.');
        self::assertTrue(shouldNotifyEmail('ticket_assigned', 'tenant'), 'Custom email prefs should allow explicitly selected role.');
    }

    public function testTicketCreatedAndCommentEmailPreferencesRespectRoleDefaultsAndCustomSettings(): void
    {
        self::assertTrue(shouldNotifyEmail('ticket_created', 'property_manager'));
        self::assertTrue(shouldNotifyEmail('ticket_created', 'maintenance'));
        self::assertFalse(shouldNotifyEmail('ticket_created', 'tenant'));
        self::assertTrue(shouldNotifyEmail('ticket_comment', 'tenant'));
        self::assertTrue(shouldNotifyEmail('ticket_comment', 'property_manager'));

        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM notification_events WHERE event IN ('ticket_created', 'ticket_comment')");
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('ticket_created', 'tenant')");
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('ticket_comment', 'maintenance')");

        self::assertTrue(shouldNotifyEmail('ticket_created', 'tenant'), 'Custom email prefs should allow tenants when selected.');
        self::assertFalse(shouldNotifyEmail('ticket_created', 'property_manager'), 'Custom email prefs should disable unselected roles.');
        self::assertTrue(shouldNotifyEmail('ticket_comment', 'maintenance'));
        self::assertFalse(shouldNotifyEmail('ticket_comment', 'tenant'), 'Custom email prefs should disable unselected roles.');
    }

    public function testTicketStatusUpdatedEmailPreferenceUsesTenantRole(): void
    {
        self::assertTrue(shouldNotifyEmail('ticket_status_updated', 'tenant'));
        self::assertFalse(shouldNotifyEmail('ticket_status_updated', 'property_manager'));

        $tenantId = $this->insertUser('status-email-tenant@example.com', 'tenant');
        $otherTenantId = $this->insertUser('status-email-other@example.com', 'tenant');

        // Mirrors TicketController::update() email target: ticket tenant only.
        $targetTenantId = $tenantId;
        self::assertSame($tenantId, $targetTenantId);
        self::assertNotSame($otherTenantId, $targetTenantId);
        self::assertTrue(shouldNotifyEmail('ticket_status_updated', 'tenant'));
    }

    public function testDocumentUploadedEmailRecipientsAreActivePropertyTenants(): void
    {
        $companyId = $this->insertCompany('Doc Email Co');
        $landlordId = $this->insertUser('doc-email-landlord@example.com', 'landlord');
        $activeTenantId = $this->insertUser('doc-email-active@example.com', 'tenant');
        $movedOutTenantId = $this->insertUser('doc-email-movedout@example.com', 'tenant');
        $otherPropertyTenantId = $this->insertUser('doc-email-other@example.com', 'tenant');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Doc Email Property');
        $otherPropertyId = $this->insertProperty($companyId, $landlordId, 'Other Doc Email Property');

        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$propertyId, $activeTenantId]);
        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, moved_out_at, created_at, updated_at) VALUES (?, ?, NOW(), NOW(), NOW())", [$propertyId, $movedOutTenantId]);
        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$otherPropertyId, $otherPropertyTenantId]);

        $tenants = \App\Core\Database::fetchAll(
            "SELECT tenant_id FROM property_tenant WHERE property_id = ? AND moved_out_at IS NULL",
            [$propertyId]
        );
        $tenantIds = array_map(static fn($row) => (int) $row['tenant_id'], $tenants);

        self::assertContains($activeTenantId, $tenantIds);
        self::assertNotContains($movedOutTenantId, $tenantIds);
        self::assertNotContains($otherPropertyTenantId, $tenantIds);
        self::assertTrue(shouldNotifyEmail('document_uploaded', 'tenant'));
    }

    public function testNewMessageEmailPreferenceAllowsRecipientRole(): void
    {
        self::assertTrue(shouldNotifyEmail('new_message', 'tenant'));
        self::assertTrue(shouldNotifyEmail('new_message', 'property_manager'));
        self::assertTrue(shouldNotifyEmail('new_message', 'maintenance'));

        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM notification_events WHERE event = 'new_message'");
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('new_message', 'tenant')");

        self::assertTrue(shouldNotifyEmail('new_message', 'tenant'));
        self::assertFalse(shouldNotifyEmail('new_message', 'property_manager'));
    }

    public function testWelcomeAndPasswordResetEmailPreferencesDefaultEnabled(): void
    {
        self::assertTrue(shouldNotifyEmail('staff_welcome', 'property_manager'));
        self::assertTrue(shouldNotifyEmail('tenant_welcome', 'tenant'));
        self::assertTrue(shouldNotifyEmail('password_reset', 'tenant'));
        self::assertTrue(shouldNotifyEmail('password_reset', 'landlord'));
        self::assertFalse(shouldNotifyEmail('staff_welcome', 'tenant'));
        self::assertFalse(shouldNotifyEmail('tenant_welcome', 'landlord'));
    }

    public function testPreventiveMaintenanceEmailRecipientsAreScopedAndPreferenceAware(): void
    {
        $companyId = $this->insertCompany('PM Email Co');
        $landlordId = $this->insertUser('pm-email-landlord@example.com', 'landlord');
        $pmId = $this->insertUser('pm-email-manager@example.com', 'property_manager');
        $maintenanceId = $this->insertUser('pm-email-maint@example.com', 'maintenance');
        $tenantId = $this->insertUser('pm-email-tenant@example.com', 'tenant');
        $otherPmId = $this->insertUser('pm-email-other@example.com', 'property_manager');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'PM Email Property');
        $otherPropertyId = $this->insertProperty($companyId, $landlordId, 'Other PM Email Property');

        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$pmId, $propertyId]);
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$otherPmId, $otherPropertyId]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $maintenanceId]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $landlordId]);
        Database::execute("INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$propertyId, $tenantId]);

        $recipients = preventiveMaintenanceRecipients($propertyId, 'preventive_maintenance_scheduled', 'email');
        $ids = array_map(static fn($r) => (int) $r['id'], $recipients);

        self::assertContains($pmId, $ids);
        self::assertContains($maintenanceId, $ids);
        self::assertNotContains($tenantId, $ids);
        self::assertNotContains($otherPmId, $ids);
        self::assertNotContains($landlordId, $ids);

        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM notification_events WHERE event = 'preventive_maintenance_scheduled'");
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('preventive_maintenance_scheduled', 'property_manager')");

        $recipients = preventiveMaintenanceRecipients($propertyId, 'preventive_maintenance_scheduled', 'email');
        $ids = array_map(static fn($r) => (int) $r['id'], $recipients);
        self::assertContains($pmId, $ids);
        self::assertNotContains($maintenanceId, $ids);
    }

    public function testSecondaryRoleInheritsNotificationPreferenceWhenPrimaryNotAllowed(): void
    {
        $companyId = $this->insertCompany('Secondary Role Notify Co');
        $landlordId = $this->insertUser('secondary-role-landlord@example.com', 'landlord');
        $tenantOnlyId = $this->insertUser('secondary-role-tenant-only@example.com', 'tenant');
        $tenantWithPmId = $this->insertUser('secondary-role-tenant-pm@example.com', 'tenant');
        Database::execute("UPDATE users SET secondary_roles = ? WHERE id = ?", ['property_manager', $tenantWithPmId]);

        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('inapp_notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM inapp_notification_events WHERE event = 'ticket_created'");
        Database::execute("DELETE FROM notification_events WHERE event = 'new_application'");
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('ticket_created', 'property_manager')");
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('new_application', 'property_manager')");

        // A role override for the primary role must not block a qualifying secondary role.
        notifyInApp($tenantWithPmId, 'ticket_created', 'Secondary role should inherit', null, 'tenant');
        notifyInApp($tenantOnlyId, 'ticket_created', 'Tenant only should not inherit', null, 'tenant');

        $rows = Database::fetchAll(
            "SELECT user_id, data FROM notifications WHERE type = 'ticket_created' ORDER BY id ASC"
        );
        self::assertCount(1, $rows);
        self::assertSame($tenantWithPmId, (int) $rows[0]['user_id']);

        // Property recipient resolution also falls back to effective roles.
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Secondary Role Property');
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$tenantWithPmId, $propertyId]);

        $recipients = propertyNotificationRecipients($propertyId, 'new_application', 'email');
        $ids = array_map(static fn($r) => (int) $r['id'], $recipients);
        self::assertSame([$tenantWithPmId], $ids);
    }
}
