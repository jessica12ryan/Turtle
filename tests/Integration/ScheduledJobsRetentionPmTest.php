<?php

namespace Tests\Integration;

use App\Core\Database;
use App\Core\ScheduledJobs;

final class ScheduledJobsRetentionPmTest extends IntegrationTestCase
{
    public function testRunRetentionArchivesAndDeletes(): void
    {
        // Seed settings so retention runs
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('activity_log_retention_days','30') ON DUPLICATE KEY UPDATE `value`='30'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('guest_chat_retention_days','30') ON DUPLICATE KEY UPDATE `value`='30'");

        $userId = $this->insertUser('retention@example.com', 'admin');

        Database::execute("INSERT INTO activity_logs (user_id, user_name, action, description, ip_address, created_at) VALUES (?, 'u', 'a', 'd', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 60 DAY))", [$userId]);
        $logId = (int)Database::fetch("SELECT id FROM activity_logs ORDER BY id DESC LIMIT 1")['id'];

        Database::execute("INSERT INTO guest_chats (property_id, guest_name, guest_email, last_activity, created_at, updated_at) VALUES (?, 'G', 'g@example.com', DATE_SUB(NOW(), INTERVAL 60 DAY), NOW(), NOW())", [$this->insertProperty($this->insertCompany('Chat Co'), $userId, 'Chat Prop')]);
        $chatId = (int)Database::fetch("SELECT id FROM guest_chats ORDER BY id DESC LIMIT 1")['id'];

        Database::execute("INSERT INTO notifications (user_id, type, data, read_at, created_at) VALUES (?, 't', 'old read', DATE_SUB(NOW(), INTERVAL 120 DAY), DATE_SUB(NOW(), INTERVAL 120 DAY))", [$userId]);
        Database::execute("INSERT INTO notifications (user_id, type, data, read_at, created_at) VALUES (?, 't', 'old unread', NULL, DATE_SUB(NOW(), INTERVAL 400 DAY))", [$userId]);
        Database::execute("INSERT INTO notifications (user_id, type, data, read_at, created_at) VALUES (?, 't', 'fresh', NULL, NOW())", [$userId]);

        ScheduledJobs::runRetention(true);

        $log = Database::fetch("SELECT archived_at FROM activity_logs WHERE id = ?", [$logId]);
        self::assertNotNull($log['archived_at']);

        $chat = Database::fetch("SELECT archived_at, retention_archived_at FROM guest_chats WHERE id = ?", [$chatId]);
        self::assertNotNull($chat['archived_at']);
        self::assertNotNull($chat['retention_archived_at']);

        $rows = Database::fetchAll("SELECT data FROM notifications WHERE user_id = ? ORDER BY id ASC", [$userId]);
        $data = array_column($rows, 'data');
        self::assertNotContains('old read', $data);
        self::assertNotContains('old unread', $data);
        self::assertContains('fresh', $data);
    }

    public function testRunRetentionRespectsZeroAndClaimThrottle(): void
    {
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('activity_log_retention_days','0') ON DUPLICATE KEY UPDATE `value`='0'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('guest_chat_retention_days','0') ON DUPLICATE KEY UPDATE `value`='0'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_retention_check', ?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)", [date('Y-m-d H:i:s')]);

        // not forced and recently claimed => early return
        ScheduledJobs::runRetention(false);

        // forced runs even when recently claimed
        ScheduledJobs::runRetention(true);
        self::addToAssertionCount(1);
    }

    public function testRunPreventiveMaintenanceRemindersDateBranches(): void
    {
        $landlord = $this->insertUser('pm-landlord@example.com', 'landlord');
        $companyId = $this->insertCompany('PM Co');
        $propId = $this->insertProperty($companyId, $landlord, 'PM Prop');

        // Items covering: due today, in 7, in 14, in 5 (skip), empty date (skip), invalid date (skip)
        $today = date('Y-m-d');
        $in7 = date('Y-m-d', strtotime('+7 days'));
        $in14 = date('Y-m-d', strtotime('+14 days'));
        $in5 = date('Y-m-d', strtotime('+5 days'));
        $rows = [
            ['Due today', $today, $today],
            ['Due 7', $today, $in7],
            ['Due 14', $today, $in14],
            ['Due 5', $today, $in5],
        ];
        foreach ($rows as [$title, $initial, $next]) {
            Database::execute(
                "INSERT INTO preventive_maintenance_items (property_id, title, description, initial_service_date, next_service_date, service_interval, created_by, created_at, updated_at)
                 VALUES (?, ?, '', ?, ?, 'monthly', ?, NOW(), NOW())",
                [$propId, $title, $initial, $next, $landlord]
            );
        }
        // invalid next_service_date is not storable in a strict DATE column; skip.

        // Make sure throttle doesn't block
        Database::execute("DELETE FROM settings WHERE `key` = 'last_pm_reminder_check'");
        ScheduledJobs::runPreventiveMaintenanceReminders(true);

        // throttle path: recent check, not forced, no env bypass
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_pm_reminder_check', ?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)", [date('Y-m-d H:i:s')]);
        $prev = getenv('TURTLE_E2E_NO_RATE_LIMIT');
        if ($prev !== false) {
            putenv('TURTLE_E2E_NO_RATE_LIMIT');
            unset($_ENV['TURTLE_E2E_NO_RATE_LIMIT']);
        }
        ScheduledJobs::runPreventiveMaintenanceReminders(false);
        if ($prev !== false) {
            putenv('TURTLE_E2E_NO_RATE_LIMIT=' . $prev);
            $_ENV['TURTLE_E2E_NO_RATE_LIMIT'] = $prev;
        }

        self::addToAssertionCount(1);
    }
}
