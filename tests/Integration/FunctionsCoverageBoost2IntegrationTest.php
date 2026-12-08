<?php

namespace Tests\Integration;

use App\Core\Database;

final class FunctionsCoverageBoost2IntegrationTest extends IntegrationTestCase
{
    public function testInitialsAndDisplayTimeAndModeHelpers(): void
    {
        self::assertSame('?', initials_for(''));
        self::assertSame('JD', initials_for('John Doe'));
        self::assertSame('A', initials_for('alice'));

        self::assertSame('', display_time(''));
        self::assertNotSame('', display_time('2026-01-02 03:04:05'));

        Database::execute("DELETE FROM settings WHERE `key` IN ('inapp_notification_mode','notification_mode','applications_dnr_match_mode','default_country')");
        clearSettingCache();
        self::assertSame('default', inappNotificationMode());
        self::assertSame('default', emailNotificationMode());
        self::assertSame('exact_partial', application_dnr_match_mode());
        self::assertSame('CA', default_country());

        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('inapp_notification_mode','custom'),('notification_mode','custom'),('applications_dnr_match_mode','exact'),('default_country','US')");
        clearSettingCache();
        self::assertSame('custom', inappNotificationMode());
        self::assertSame('custom', emailNotificationMode());
        self::assertSame('exact', application_dnr_match_mode());
        self::assertSame('US', default_country());
    }

    public function testShouldNotifyCustomModes(): void
    {
        Database::execute("DELETE FROM settings WHERE `key` IN ('inapp_notification_mode','notification_mode')");
        Database::execute("DELETE FROM notification_events");
        Database::execute("DELETE FROM inapp_notification_events");
        clearSettingCache();


        // custom mode with no rows => false
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('notification_mode','custom'),('inapp_notification_mode','custom') ON DUPLICATE KEY UPDATE `value`='custom'");
        clearSettingCache();
        self::assertFalse(shouldNotifyEmail('ticket_created', 'admin'));
        self::assertFalse(shouldNotifyInApp('ticket_created', 'admin'));

        // add rows => true
        Database::execute("INSERT INTO notification_events (event, role) VALUES ('ticket_created','admin')");
        Database::execute("INSERT INTO inapp_notification_events (event, role) VALUES ('ticket_created','admin')");
        self::assertTrue(shouldNotifyEmail('ticket_created', 'admin'));
        self::assertTrue(shouldNotifyInApp('ticket_created', 'admin'));
    }

    public function testNotifyInAppRespectsSettings(): void
    {
        $userId = $this->insertUser('notify@example.com', 'tenant');
        Database::execute("DELETE FROM notifications WHERE user_id = ?", [$userId]);
        Database::execute("DELETE FROM settings WHERE `key` IN ('inapp_notification_mode')");
        Database::execute("DELETE FROM inapp_notification_events");
        clearSettingCache();

        // default mode likely allows ticket_comment for tenant
        notifyInApp($userId, 'ticket_comment', 'hello', 'ticket', 'tenant');
        $row = Database::fetch("SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$userId]);
        self::assertNotNull($row);
        self::assertSame('hello', $row['data'] ?? null);

        // custom mode with no matching row => no insert
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('inapp_notification_mode','custom') ON DUPLICATE KEY UPDATE `value`='custom'");
        clearSettingCache();
        $before = (int)(Database::fetch("SELECT COUNT(*) c FROM notifications WHERE user_id = ?", [$userId])['c'] ?? 0);
        notifyInApp($userId, 'ticket_created', 'blocked', 'ticket', 'tenant');
        $after = (int)(Database::fetch("SELECT COUNT(*) c FROM notifications WHERE user_id = ?", [$userId])['c'] ?? 0);
        self::assertSame($before, $after);
    }

    public function testCanModifyResourceWithCreatorLookup(): void
    {
        $adminId = $this->insertUser('cmr-admin@example.com', 'admin');
        $pmId = $this->insertUser('cmr-pm@example.com', 'property_manager');
        $maintId = $this->insertUser('cmr-maint@example.com', 'maintenance');
        $admin = Database::fetch("SELECT * FROM users WHERE id = ?", [$adminId]);
        $pm = Database::fetch("SELECT * FROM users WHERE id = ?", [$pmId]);
        $maint = Database::fetch("SELECT * FROM users WHERE id = ?", [$maintId]);
        self::assertIsArray($admin);
        self::assertIsArray($pm);
        self::assertIsArray($maint);

        // creator lookup by id when role not provided
        $res = ['created_by' => $pmId];
        self::assertTrue(can_modify_resource($res, $pm));
        self::assertTrue(can_modify_resource($res, $admin));
        self::assertFalse(can_modify_resource($res, $maint));

        // unknown creator
        self::assertFalse(can_modify_resource(['created_by' => 999999999], $maint));
    }

    public function testCheckNtpTimeCachedBranches(): void
    {
        // unreachable cached
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_ntp_check', NOW()),('last_ntp_status','unreachable') ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)");
        clearSettingCache();
        self::assertNull(checkNtpTime());
    }

    public function testCheckNtpTimeCachedDrift(): void
    {
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_ntp_check', NOW()),('last_ntp_status','5') ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)");
        clearSettingCache();
        $r = checkNtpTime();
        if ($r === null) {
            self::fail('Expected cached drift array');
        }
        self::assertSame(5, $r['drift']);
        self::assertSame(0, $r['ntp_time']);
    }

    public function testCheckNtpTimeEmptyServer(): void
    {
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('ntp_server','') ON DUPLICATE KEY UPDATE `value`=''");
        Database::execute("DELETE FROM settings WHERE `key` IN ('last_ntp_check','last_ntp_status')");
        clearSettingCache();
        $r2 = checkNtpTime();
        if ($r2 === null) {
            self::fail('Expected empty-server result');
        }
        self::assertSame(0, $r2['drift']);
    }
}
