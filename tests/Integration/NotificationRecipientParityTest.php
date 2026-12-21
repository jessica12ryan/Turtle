<?php

namespace Tests\Integration;

use App\Core\Database;

final class NotificationRecipientParityTest extends IntegrationTestCase
{
    public function testPropertyAndPmHelpersResolveSameRecipientsPerChannel(): void
    {
        $companyId = $this->insertCompany('Parity Co');
        $landlordId = $this->insertUser('parity-landlord@example.com', 'landlord');
        $managerId = $this->insertUser('parity-manager@example.com', 'property_manager');
        $maintenanceId = $this->insertUser('parity-maint@example.com', 'maintenance');
        $tenantId = $this->insertUser('parity-tenant@example.com', 'tenant');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Parity Property');
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$managerId, $propertyId]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $maintenanceId]);
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$propertyId, $tenantId]
        );

        foreach (['inapp', 'email'] as $channel) {
            $propertyRecipients = propertyNotificationRecipients($propertyId, 'new_application', $channel);
            self::assertSame([$managerId], array_map(static fn(array $r): int => $r['id'], $propertyRecipients));
            self::assertSame('property_manager', $propertyRecipients[0]['qualifying_role']);
            self::assertArrayNotHasKey('_notify_role_override', $propertyRecipients[0]);
        }

        $inappPm = preventiveMaintenanceRecipients($propertyId, 'preventive_maintenance_scheduled', 'inapp');
        $emailPm = preventiveMaintenanceRecipients($propertyId, 'preventive_maintenance_scheduled', 'email');
        $inappIds = array_map(static fn(array $r): int => $r['id'], $inappPm);
        $emailIds = array_map(static fn(array $r): int => $r['id'], $emailPm);
        sort($inappIds);
        sort($emailIds);
        self::assertSame($inappIds, $emailIds);
        self::assertContains($managerId, $inappIds);
        self::assertContains($maintenanceId, $inappIds);
        self::assertNotContains($tenantId, $inappIds);
        self::assertNotContains($landlordId, $inappIds);

        Database::execute("UPDATE properties SET property_manager_id = NULL WHERE id = ?", [$propertyId]);
        $inappFallback = propertyNotificationRecipients($propertyId, 'new_application', 'inapp');
        $emailFallback = propertyNotificationRecipients($propertyId, 'new_application', 'email');
        self::assertSame([$landlordId], array_map(static fn(array $r): int => $r['id'], $inappFallback));
        self::assertSame([$landlordId], array_map(static fn(array $r): int => $r['id'], $emailFallback));
        self::assertSame('landlord', $inappFallback[0]['qualifying_role']);
    }

    public function testTicketRecipientsApplyInAppAndEmailPreferencesSeparately(): void
    {
        $companyId = $this->insertCompany('Ticket Parity Co');
        $landlordId = $this->insertUser('ticket-parity-landlord@example.com', 'landlord');
        $managerId = $this->insertUser('ticket-parity-manager@example.com', 'property_manager');
        $maintenanceId = $this->insertUser('ticket-parity-maint@example.com', 'maintenance');
        $tenantId = $this->insertUser('ticket-parity-tenant@example.com', 'tenant');
        $otherTenantId = $this->insertUser('ticket-parity-other@example.com', 'tenant');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Ticket Parity Property');
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$managerId, $propertyId]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $maintenanceId]);
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$propertyId, $tenantId]
        );
        $otherPropertyId = $this->insertProperty($companyId, $landlordId, 'Other Ticket Parity Property');
        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$otherPropertyId, $otherTenantId]
        );
        $ticketId = Database::insert(
            "INSERT INTO tickets (property_id, tenant_id, subject, description, category, status, priority, created_at, updated_at)
             VALUES (?, ?, 'Parity ticket', 'Body', 'general', 'open', 'medium', NOW(), NOW())",
            [$propertyId, $tenantId]
        );

        foreach (['inapp', 'email'] as $channel) {
            $recipients = ticketNotificationRecipients($ticketId, 'ticket_comment', true, $channel);
            $ids = array_map(static fn(array $r): int => $r['id'], $recipients);
            sort($ids);
            $expected = [$managerId, $maintenanceId, $tenantId];
            sort($expected);
            self::assertSame($expected, $ids, 'Default ticket recipients must match across channels.');
            self::assertNotContains($otherTenantId, $ids);
        }

        // Custom in-app allows only maintenance; custom email allows only tenant.
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('inapp_notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM inapp_notification_events WHERE event = 'ticket_comment'");
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('ticket_comment', 'maintenance')");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM notification_events WHERE event = 'ticket_comment'");
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('ticket_comment', 'tenant')");

        $inapp = ticketNotificationRecipients($ticketId, 'ticket_comment', true, 'inapp');
        $email = ticketNotificationRecipients($ticketId, 'ticket_comment', true, 'email');
        self::assertSame([$maintenanceId], array_map(static fn(array $r): int => $r['id'], $inapp));
        self::assertSame([$tenantId], array_map(static fn(array $r): int => $r['id'], $email));
        self::assertSame('maintenance', $inapp[0]['qualifying_role']);
        self::assertSame('tenant', $email[0]['qualifying_role']);

        notifyTicketInApp($ticketId, 'ticket_comment', 'Only maintenance should see this', null, true);
        $rows = Database::fetchAll("SELECT user_id FROM notifications WHERE type = 'ticket_comment'");
        self::assertSame([$maintenanceId], array_map(static fn(array $r): int => (int) $r['user_id'], $rows));
    }

    public function testCustomPreferencesUseActualRecipientRoleWithoutFallback(): void
    {
        $companyId = $this->insertCompany('Role Parity Co');
        $landlordId = $this->insertUser('role-parity-landlord@example.com', 'landlord');
        $managerId = $this->insertUser('role-parity-manager@example.com', 'property_manager');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Role Parity Property');

        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('inapp_notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM inapp_notification_events WHERE event = 'new_application'");
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('new_application', 'property_manager')");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('notification_mode', 'custom') ON DUPLICATE KEY UPDATE `value` = 'custom'");
        Database::execute("DELETE FROM notification_events WHERE event = 'new_application'");
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('new_application', 'landlord')");

        self::assertSame(
            [],
            propertyNotificationRecipients($propertyId, 'new_application', 'inapp'),
            'Landlord fallback must not inherit the property manager in-app preference.'
        );
        self::assertSame(
            [$landlordId],
            array_map(static fn(array $r): int => $r['id'], propertyNotificationRecipients($propertyId, 'new_application', 'email'))
        );

        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$managerId, $propertyId]);
        self::assertSame(
            [$managerId],
            array_map(static fn(array $r): int => $r['id'], propertyNotificationRecipients($propertyId, 'new_application', 'inapp'))
        );
        self::assertSame(
            [],
            propertyNotificationRecipients($propertyId, 'new_application', 'email'),
            'Assigned manager with no enabled email role must not fall back to the landlord.'
        );
    }

    public function testExplicitRecipientsRespectExclusionsAndUnknownChannels(): void
    {
        $landlordId = $this->insertUser('explicit-landlord@example.com', 'landlord');
        $tenantId = $this->insertUser('explicit-tenant@example.com', 'tenant');

        $all = notificationRecipients('password_reset', 'email', [
            'user_ids' => [$landlordId, $tenantId, 0, -5],
        ]);
        $ids = array_map(static fn(array $r): int => $r['id'], $all);
        sort($ids);
        $expected = [$landlordId, $tenantId];
        sort($expected);
        self::assertSame($expected, $ids);

        $excluded = notificationRecipients('password_reset', 'email', [
            'user_ids' => [$landlordId, $tenantId],
            'exclude_user_ids' => [$tenantId],
        ]);
        self::assertSame([$landlordId], array_map(static fn(array $r): int => $r['id'], $excluded));

        self::assertSame(
            [],
            notificationRecipients('new_application', 'invalid-channel', ['property_id' => 1]),
            'Unknown channels must never resolve recipients.'
        );
        self::assertFalse(shouldNotify('new_application', 'property_manager', 'sms'));
    }
}
