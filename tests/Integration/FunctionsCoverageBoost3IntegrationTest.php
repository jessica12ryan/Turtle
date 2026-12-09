<?php

namespace Tests\Integration;

use App\Core\Database;

final class FunctionsCoverageBoost3IntegrationTest extends IntegrationTestCase
{
    public function testSettingBackedHelpers(): void
    {
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('site_name', 'My Turtle') ON DUPLICATE KEY UPDATE `value`='My Turtle'");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('site_url', 'https://example.test/') ON DUPLICATE KEY UPDATE `value`='https://example.test/'");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('privacy_policy_content', 'Hello policy') ON DUPLICATE KEY UPDATE `value`='Hello policy'");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('privacy_policy_enabled', '1') ON DUPLICATE KEY UPDATE `value`='1'");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('logo_path', 'uploads/logo.png') ON DUPLICATE KEY UPDATE `value`='uploads/logo.png'");
        Database::execute("INSERT INTO settings (`key`, `value`) VALUES ('app_version', '9.9.9') ON DUPLICATE KEY UPDATE `value`='9.9.9'");

        self::assertSame('My Turtle', site_name());
        self::assertSame('https://example.test', site_url());
        self::assertSame('Hello policy', privacy_policy_content());
        self::assertTrue(privacy_policy_enabled());
        $logo = site_logo();
        self::assertStringContainsString('/uploads/logo.png', $logo);
        self::assertStringContainsString('v=9.9.9', $logo);
    }

    public function testNotificationAndPermissionDefaultsHelpers(): void
    {
        $defaults = defaultNotifications();
        self::assertArrayHasKey('ticket_created', $defaults);
        self::assertArrayHasKey('new_guest_chat', $defaults);
        self::assertContains('landlord', $defaults['ticket_created']);

        $events = propertyNotificationEvents();
        self::assertContains('new_application', $events);
        self::assertContains('new_guest_chat', $events);
        self::assertNotContains('ticket_created', $events);
    }
}
