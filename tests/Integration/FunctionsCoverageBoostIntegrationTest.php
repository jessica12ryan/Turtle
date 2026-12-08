<?php

namespace Tests\Integration;

use App\Core\Database;

final class FunctionsCoverageBoostIntegrationTest extends IntegrationTestCase
{
    public function testSetupAndFeatureFlags(): void
    {
        // setup_is_complete/fresh depend on settings/users
        Database::execute("DELETE FROM users");
        Database::execute("DELETE FROM settings WHERE `key` IN ('setup_complete','applications_enabled','messaging_enabled')");
        clearSettingCache();

        self::assertTrue(setup_is_fresh());
        self::assertFalse(setup_is_complete());

        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('setup_complete','1')");
        clearSettingCache();
        // no users means not complete, but also "fresh" (no active accounts)
        self::assertFalse(setup_is_complete());
        self::assertTrue(setup_is_fresh());

        self::assertFalse(applications_enabled());
        self::assertTrue(messaging_enabled()); // default true when missing
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('applications_enabled','1'),('messaging_enabled','0')");
        clearSettingCache();
        self::assertTrue(applications_enabled());
        self::assertFalse(messaging_enabled());
    }

    public function testAuthRateLimitDbBacked(): void
    {
        $key = 'itest-' . bin2hex(random_bytes(4));
        auth_rate_limit_clear($key);
        self::assertTrue(auth_rate_limit($key, 2, 60));
        self::assertTrue(auth_rate_limit($key, 2, 60));
        self::assertFalse(auth_rate_limit($key, 2, 60));
        auth_rate_limit_clear($key);
        self::assertTrue(auth_rate_limit($key, 2, 60));
    }

    public function testPermissionModeAndUserCanCustom(): void
    {
        $pmId = $this->insertUser('cov-pm@example.com', 'property_manager');
        $_SESSION['user_id'] = $pmId;
        clearSettingCache();

        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('permissions_mode','custom') ON DUPLICATE KEY UPDATE `value`='custom'");
        clearSettingCache();
        self::assertSame('custom', permissionsMode());

        $pm = Database::fetch("SELECT * FROM users WHERE id = ?", [$pmId]);
        self::assertIsArray($pm);
        // no explicit row => denied in custom mode (for non-admin)
        self::assertFalse(user_can($pm, 'some.missing.permission'));

        Database::execute(
            "INSERT INTO role_permissions (role, permission) VALUES ('property_manager', 'some.missing.permission')"
        );
        self::assertTrue(user_can($pm, 'some.missing.permission'));

        // reset mode
        Database::execute("UPDATE settings SET `value`='default' WHERE `key`='permissions_mode'");
        clearSettingCache();
    }
}
