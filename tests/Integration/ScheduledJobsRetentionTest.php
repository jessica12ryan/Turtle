<?php

namespace Tests\Integration;

use App\Core\Database;
use App\Core\ScheduledJobs;

final class ScheduledJobsRetentionTest extends IntegrationTestCase
{
    public function testRetentionArchivesActivityLogsAndGuestChatsButDeletesNotifications(): void
    {
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('activity_log_retention_days', '30') ON DUPLICATE KEY UPDATE `value` = '30'");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('guest_chat_retention_days', '30') ON DUPLICATE KEY UPDATE `value` = '30'");

        $userId = $this->insertUser('retention-user@example.com', 'tenant');

        Database::execute(
            "INSERT INTO activity_logs (user_id, user_name, action, description, ip_address, created_at) VALUES (?, 'U', 'test.old', 'old', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 45 DAY))",
            [$userId]
        );
        $oldLogId = (int) Database::fetch("SELECT id FROM activity_logs WHERE action = 'test.old' ORDER BY id DESC LIMIT 1")['id'];
        Database::execute(
            "INSERT INTO activity_logs (user_id, user_name, action, description, ip_address, created_at) VALUES (?, 'U', 'test.new', 'new', '127.0.0.1', NOW())",
            [$userId]
        );
        $newLogId = (int) Database::fetch("SELECT id FROM activity_logs WHERE action = 'test.new' ORDER BY id DESC LIMIT 1")['id'];

        $companyId = $this->insertCompany();
        $landlordId = $this->insertUser('retention-landlord@example.com', 'landlord');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Retention Property');
        Database::execute(
            "INSERT INTO guest_chats (property_id, guest_name, guest_email, created_at, updated_at, last_activity, archived_at, retention_archived_at)
             VALUES (?, 'Guest Old', 'old@example.com', DATE_SUB(NOW(), INTERVAL 45 DAY), DATE_SUB(NOW(), INTERVAL 45 DAY), DATE_SUB(NOW(), INTERVAL 45 DAY), NULL, NULL)",
            [$propertyId]
        );
        $oldChatId = (int) Database::fetch("SELECT id FROM guest_chats WHERE guest_email = 'old@example.com'")['id'];
        Database::execute(
            "INSERT INTO guest_chats (property_id, guest_name, guest_email, created_at, updated_at, last_activity, archived_at, retention_archived_at)
             VALUES (?, 'Guest New', 'new@example.com', NOW(), NOW(), NOW(), NULL, NULL)",
            [$propertyId]
        );
        $newChatId = (int) Database::fetch("SELECT id FROM guest_chats WHERE guest_email = 'new@example.com'")['id'];

        // Notifications: read > 90 days deleted, unread > 365 deleted, recent kept.
        Database::execute("INSERT INTO notifications (user_id, type, data, read_at, created_at) VALUES (?, 'n', 'read-old', DATE_SUB(NOW(), INTERVAL 100 DAY), DATE_SUB(NOW(), INTERVAL 120 DAY))", [$userId]);
        Database::execute("INSERT INTO notifications (user_id, type, data, read_at, created_at) VALUES (?, 'n', 'unread-old', NULL, DATE_SUB(NOW(), INTERVAL 400 DAY))", [$userId]);
        Database::execute("INSERT INTO notifications (user_id, type, data, read_at, created_at) VALUES (?, 'n', 'read-recent', DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 20 DAY))", [$userId]);
        Database::execute("INSERT INTO notifications (user_id, type, data, read_at, created_at) VALUES (?, 'n', 'unread-recent', NULL, DATE_SUB(NOW(), INTERVAL 20 DAY))", [$userId]);

        ScheduledJobs::runRetention(true);

        $oldLog = Database::fetch("SELECT archived_at, ip_address FROM activity_logs WHERE id = ?", [$oldLogId]);
        $newLog = Database::fetch("SELECT archived_at FROM activity_logs WHERE id = ?", [$newLogId]);
        self::assertNotNull($oldLog['archived_at']);
        self::assertSame('127.0.0.1', $oldLog['ip_address'], 'Archive-only retention must not wipe IP addresses.');
        self::assertNull($newLog['archived_at']);

        $oldChat = Database::fetch("SELECT archived_at, retention_archived_at FROM guest_chats WHERE id = ?", [$oldChatId]);
        $newChat = Database::fetch("SELECT archived_at, retention_archived_at FROM guest_chats WHERE id = ?", [$newChatId]);
        self::assertNotNull($oldChat['archived_at']);
        self::assertNotNull($oldChat['retention_archived_at']);
        self::assertNull($newChat['archived_at']);
        self::assertNull($newChat['retention_archived_at']);

        $notes = Database::fetchAll("SELECT data FROM notifications WHERE user_id = ? ORDER BY data", [$userId]);
        self::assertSame([['data' => 'read-recent'], ['data' => 'unread-recent']], $notes);
    }

    public function testRetentionDoesNotRearchiveRestoredGuestChat(): void
    {
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('guest_chat_retention_days', '30') ON DUPLICATE KEY UPDATE `value` = '30'");
        $companyId = $this->insertCompany();
        $landlordId = $this->insertUser('retention-landlord2@example.com', 'landlord');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Retention Property 2');
        Database::execute(
            "INSERT INTO guest_chats (property_id, guest_name, guest_email, created_at, updated_at, last_activity, archived_at, retention_archived_at)
             VALUES (?, 'Guest Restored', 'restored@example.com', DATE_SUB(NOW(), INTERVAL 45 DAY), DATE_SUB(NOW(), INTERVAL 45 DAY), DATE_SUB(NOW(), INTERVAL 45 DAY), NULL, NULL)",
            [$propertyId]
        );
        $chatId = (int) Database::fetch("SELECT id FROM guest_chats WHERE guest_email = 'restored@example.com'")['id'];

        ScheduledJobs::runRetention(true);
        // Simulate manual restore.
        Database::execute("UPDATE guest_chats SET archived_at = NULL, updated_at = NOW() WHERE id = ?", [$chatId]);

        ScheduledJobs::runRetention(true);
        $chat = Database::fetch("SELECT archived_at, retention_archived_at FROM guest_chats WHERE id = ?", [$chatId]);
        self::assertNull($chat['archived_at'], 'Restored chat must remain visible.');
        self::assertNotNull($chat['retention_archived_at'], 'Retention marker prevents automatic re-archiving.');
    }
}
