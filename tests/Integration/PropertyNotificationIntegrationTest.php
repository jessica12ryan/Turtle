<?php

namespace Tests\Integration;

use App\Core\Database;

final class PropertyNotificationIntegrationTest extends IntegrationTestCase
{
    public function testManagerReceivesPropertyNotificationWithLandlordFallback(): void
    {
        $companyId = $this->insertCompany();
        $landlordId = $this->insertUser('landlord-notify@example.com', 'landlord');
        $managerId = $this->insertUser('manager-notify@example.com', 'property_manager');
        $propertyId = $this->insertProperty($companyId, $landlordId);
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$managerId, $propertyId]);

        $recipients = propertyNotificationRecipients($propertyId, 'new_application', 'inapp');
        self::assertCount(1, $recipients);
        self::assertSame($managerId, (int) $recipients[0]['id']);

        Database::execute("UPDATE properties SET property_manager_id = NULL WHERE id = ?", [$propertyId]);
        $recipients = propertyNotificationRecipients($propertyId, 'new_application', 'inapp');
        self::assertCount(1, $recipients);
        self::assertSame($landlordId, (int) $recipients[0]['id']);
    }

    public function testTenantIsNeverAPropertyNotificationRecipient(): void
    {
        $companyId = $this->insertCompany();
        $landlordId = $this->insertUser('landlord-notify2@example.com', 'landlord');
        $tenantId = $this->insertUser('tenant-notify@example.com', 'tenant');
        $propertyId = $this->insertProperty($companyId, $landlordId);
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$tenantId, $propertyId]);

        self::assertSame([], propertyNotificationRecipients($propertyId, 'new_guest_chat', 'email'));
    }

    public function testTicketCommentNotificationsAreScopedToTicketProperty(): void
    {
        $companyId = $this->insertCompany('Ticket Notify Co');
        $landlordId = $this->insertUser('ticket-landlord@example.com', 'landlord');
        $pmId = $this->insertUser('ticket-pm@example.com', 'property_manager');
        $maintenanceId = $this->insertUser('ticket-maint@example.com', 'maintenance');
        $tenantId = $this->insertUser('ticket-tenant@example.com', 'tenant');
        $otherTenantId = $this->insertUser('ticket-other-tenant@example.com', 'tenant');
        $actorId = $this->insertUser('ticket-actor@example.com', 'tenant');
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $landlordId]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $pmId]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $maintenanceId]);

        $propertyId = $this->insertProperty($companyId, $landlordId, 'Scoped Property');
        $otherPropertyId = $this->insertProperty($companyId, $landlordId, 'Other Property');
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$pmId, $propertyId]);
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$propertyId, $tenantId]
        );
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$propertyId, $actorId]
        );
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$otherPropertyId, $otherTenantId]
        );

        $ticketId = Database::insert(
            "INSERT INTO tickets (property_id, tenant_id, subject, description, category, status, priority, created_at, updated_at) VALUES (?, ?, 'Leak test', 'Body', 'general', 'open', 'medium', NOW(), NOW())",
            [$propertyId, $tenantId]
        );

        notifyTicketInApp($ticketId, 'ticket_comment', 'New comment on ticket: Leak test', $actorId, true);

        $rows = Database::fetchAll("SELECT user_id, type, data FROM notifications WHERE type = 'ticket_comment' ORDER BY user_id");
        $userIds = array_map(static fn($r) => (int)$r['user_id'], $rows);

        self::assertContains($tenantId, $userIds);
        self::assertContains($pmId, $userIds);
        self::assertContains($maintenanceId, $userIds);
        self::assertNotContains($otherTenantId, $userIds, 'tenant on another property must not be notified');
        self::assertNotContains($landlordId, $userIds, 'landlord must not be notified when a property manager is assigned');
        self::assertNotContains($actorId, $userIds, 'actor must not be notified');
    }

    public function testTicketCommentFallsBackToLandlordAndRespectsCustomPrefs(): void
    {
        $companyId = $this->insertCompany('Ticket Notify Co 2');
        $landlordId = $this->insertUser('ticket-landlord2@example.com', 'landlord');
        $pmId = $this->insertUser('ticket-pm2@example.com', 'property_manager');
        $tenantId = $this->insertUser('ticket-tenant2@example.com', 'tenant');
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $landlordId]);

        $propertyId = $this->insertProperty($companyId, $landlordId, 'Fallback Property');
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$propertyId, $tenantId]
        );
        $ticketId = Database::insert(
            "INSERT INTO tickets (property_id, tenant_id, subject, description, category, status, priority, created_at, updated_at) VALUES (?, ?, 'Fallback test', 'Body', 'general', 'open', 'medium', NOW(), NOW())",
            [$propertyId, $tenantId]
        );

        // Custom in-app mode: landlord role enabled, PM role not enabled.
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('inapp_notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM inapp_notification_events WHERE event = 'ticket_comment'");
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('ticket_comment', 'landlord')");

        notifyTicketInApp($ticketId, 'ticket_comment', 'New comment on ticket: Fallback test', null, true);

        $rows = Database::fetchAll("SELECT user_id FROM notifications WHERE type = 'ticket_comment' ORDER BY user_id");
        $userIds = array_map(static fn($r) => (int)$r['user_id'], $rows);

        self::assertContains($landlordId, $userIds, 'landlord should be notified as fallback when PM is not assigned and landlord role is enabled');
        self::assertNotContains($tenantId, $userIds, 'tenant must not be notified when custom prefs do not include tenant role');
        self::assertNotContains($pmId, $userIds);
    }

    public function testInternalTicketCommentDoesNotNotifyTenants(): void
    {
        $companyId = $this->insertCompany('Ticket Notify Co 3');
        $landlordId = $this->insertUser('ticket-landlord3@example.com', 'landlord');
        $tenantId = $this->insertUser('ticket-tenant3@example.com', 'tenant');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Internal Property');
        Database::execute("UPDATE properties SET property_manager_id = NULL WHERE id = ?", [$propertyId]);
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$propertyId, $tenantId]
        );
        $ticketId = Database::insert(
            "INSERT INTO tickets (property_id, tenant_id, subject, description, category, status, priority, created_at, updated_at) VALUES (?, ?, 'Internal test', 'Body', 'general', 'open', 'medium', NOW(), NOW())",
            [$propertyId, $tenantId]
        );

        notifyTicketInApp($ticketId, 'ticket_comment', 'New comment on ticket: Internal test', null, false);

        $rows = Database::fetchAll("SELECT user_id FROM notifications WHERE type = 'ticket_comment'");
        $userIds = array_map(static fn($r) => (int)$r['user_id'], $rows);

        self::assertNotContains($tenantId, $userIds, 'internal comment must not notify tenant');
        self::assertContains($landlordId, $userIds, 'scoped staff should still be notified for internal comment');
    }

    public function testPropertyNotificationUsesActualRecipientRoleForCustomPrefs(): void
    {
        $companyId = $this->insertCompany('Prop Pref Co');
        $landlordId = $this->insertUser('prop-pref-landlord@example.com', 'landlord');
        $managerId = $this->insertUser('prop-pref-manager@example.com', 'property_manager');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Pref Property');

        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('inapp_notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM inapp_notification_events WHERE event = 'new_application'");
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('new_application', 'landlord')");

        // No PM assigned: landlord fallback should be notified when landlord role is enabled.
        $recipients = propertyNotificationRecipients($propertyId, 'new_application', 'inapp');
        self::assertSame([$landlordId], array_map(static fn($r) => (int)$r['id'], $recipients));

        // PM assigned but PM role is disabled: no fallback to landlord.
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$managerId, $propertyId]);
        $recipients = propertyNotificationRecipients($propertyId, 'new_application', 'inapp');
        self::assertSame([], $recipients);

        // Enable PM role: PM receives it, landlord still does not.
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('new_application', 'property_manager')");
        $recipients = propertyNotificationRecipients($propertyId, 'new_application', 'inapp');
        self::assertSame([$managerId], array_map(static fn($r) => (int)$r['id'], $recipients));
    }

    public function testTicketFallbackUsesActualRecipientRoleForCustomPrefs(): void
    {
        $companyId = $this->insertCompany('Ticket Pref Co');
        $landlordId = $this->insertUser('ticket-pref-landlord@example.com', 'landlord');
        $managerId = $this->insertUser('ticket-pref-manager@example.com', 'property_manager');
        $tenantId = $this->insertUser('ticket-pref-tenant@example.com', 'tenant');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Ticket Pref Property');
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$propertyId, $tenantId]
        );
        $ticketId = Database::insert(
            "INSERT INTO tickets (property_id, tenant_id, subject, description, category, status, priority, created_at, updated_at) VALUES (?, ?, 'Pref test', 'Body', 'general', 'open', 'medium', NOW(), NOW())",
            [$propertyId, $tenantId]
        );

        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('inapp_notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM inapp_notification_events WHERE event = 'ticket_created'");
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('ticket_created', 'landlord')");

        // No PM: landlord fallback should receive.
        notifyTicketInApp($ticketId, 'ticket_created', 'New ticket: Pref test', null, false);
        $ids = array_map(static fn($r) => (int)$r['user_id'], Database::fetchAll("SELECT user_id FROM notifications WHERE type = 'ticket_created'"));
        self::assertContains($landlordId, $ids);

        // PM assigned, PM role disabled (landlord enabled): no PM/landlord fallback notification.
        Database::execute("DELETE FROM notifications WHERE type = 'ticket_created'");
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$managerId, $propertyId]);
        notifyTicketInApp($ticketId, 'ticket_created', 'New ticket: Pref test', null, false);
        $ids = array_map(static fn($r) => (int)$r['user_id'], Database::fetchAll("SELECT user_id FROM notifications WHERE type = 'ticket_created'"));
        self::assertNotContains($managerId, $ids);
        self::assertNotContains($landlordId, $ids);
    }
}
