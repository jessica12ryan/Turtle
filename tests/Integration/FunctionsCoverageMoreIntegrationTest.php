<?php

namespace Tests\Integration;

use App\Core\Database;

final class FunctionsCoverageMoreIntegrationTest extends IntegrationTestCase
{
    public function testAuthRateLimitExceededAndHitDirectly(): void
    {
        $key = 'direct-' . bin2hex(random_bytes(4));
        auth_rate_limit_clear($key);

        self::assertFalse(auth_rate_limit_exceeded($key, 2, 60));
        auth_rate_limit_hit($key, 60);
        self::assertFalse(auth_rate_limit_exceeded($key, 2, 60));
        auth_rate_limit_hit($key, 60);
        self::assertTrue(auth_rate_limit_exceeded($key, 2, 60));

        // expired window resets
        Database::execute("UPDATE auth_rate_limits SET window_start = ? WHERE cache_key = ?", [time() - 3600, $key]);
        self::assertFalse(auth_rate_limit_exceeded($key, 2, 60));
        auth_rate_limit_hit($key, 60); // should start a fresh window
        self::assertFalse(auth_rate_limit_exceeded($key, 2, 60));

        auth_rate_limit_clear($key);
    }

    public function testAuthRateLimitEnvBypass(): void
    {
        $prev = getenv('TURTLE_E2E_NO_RATE_LIMIT');
        putenv('TURTLE_E2E_NO_RATE_LIMIT=1');
        $_ENV['TURTLE_E2E_NO_RATE_LIMIT'] = '1';

        $key = 'bypass-' . bin2hex(random_bytes(4));
        self::assertFalse(auth_rate_limit_exceeded($key, 1, 60));
        auth_rate_limit_hit($key, 60);
        auth_rate_limit_hit($key, 60);
        self::assertFalse(auth_rate_limit_exceeded($key, 1, 60));
        self::assertTrue(auth_rate_limit($key, 1, 60));

        if ($prev === false) {
            putenv('TURTLE_E2E_NO_RATE_LIMIT');
            unset($_ENV['TURTLE_E2E_NO_RATE_LIMIT']);
        } else {
            putenv('TURTLE_E2E_NO_RATE_LIMIT=' . $prev);
            $_ENV['TURTLE_E2E_NO_RATE_LIMIT'] = $prev;
        }
    }

    public function testPropertyScopeSqlUsedByAccessibleProperties(): void
    {
        // Pure function is unit-tested; this confirms it integrates with real rows.
        $landlordId = $this->insertUser('scope-landlord@example.com', 'landlord');
        $companyId = $this->insertCompany('Scope Co');
        $propId = $this->insertProperty($companyId, $landlordId, 'Scope Prop');

        $landlord = Database::fetch("SELECT * FROM users WHERE id = ?", [$landlordId]);
        self::assertIsArray($landlord);
        [$sql, $params] = property_scope_sql($landlord, 'p');
        $rows = Database::fetchAll("SELECT p.id FROM properties p WHERE {$sql} AND p.archived_at IS NULL", $params);
        $ids = array_map(static fn($r) => (int)$r['id'], $rows);
        self::assertContains($propId, $ids);
    }

    public function testNotificationInAppResolved(): void
    {
        $userId = $this->insertUser('notify-resolved@example.com', 'tenant');
        $recipient = ['id' => $userId, 'name' => 'N', 'email' => 'notify-resolved@example.com', 'role' => 'tenant', 'qualifying_role' => 'tenant'];
        notifyInAppResolved($recipient, 'test_event', 'hello', 'test_type');

        $row = Database::fetch("SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$userId]);
        self::assertIsArray($row);
        self::assertSame('test_type', $row['type']);
        self::assertSame('hello', $row['data']);

        // invalid id is a no-op
        notifyInAppResolved(['id' => 0], 'test_event', 'x', 't');
        notifyInAppResolved(['id' => -1], 'test_event', 'x', 't');
    }

    public function testCompanyMaintenanceUserIds(): void
    {
        $companyId = $this->insertCompany('Maint Co');
        $m1 = $this->insertUser('maint1@example.com', 'maintenance');
        $m2 = $this->insertUser('maint2@example.com', 'admin');
        $other = $this->insertUser('other@example.com', 'tenant');
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $m1]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $m2]);
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $other]);
        Database::execute("UPDATE users SET secondary_roles = 'maintenance' WHERE id = ?", [$m2]);

        $ids = companyMaintenanceUserIds($companyId);
        self::assertContains($m1, $ids);
        self::assertContains($m2, $ids);
        self::assertNotContains($other, $ids);

        self::assertSame([], companyMaintenanceUserIds(999999));
    }

    public function testGuestChatBlockedEmailPatternsFromSettings(): void
    {
        // default when missing
        $defaults = guest_chat_blocked_email_patterns();
        self::assertIsArray($defaults);
        self::assertNotEmpty($defaults);

        Database::execute(
            "INSERT INTO settings (`key`,`value`) VALUES ('guest_chat_blocked_emails', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [json_encode(['*@Blocked.Example', '  ', 123, '*@blocked.example', 'ok@test.com'])]
        );
        clearSettingCache();
        $patterns = guest_chat_blocked_email_patterns();
        self::assertSame(['*@blocked.example', 'ok@test.com'], $patterns);
        self::assertTrue(is_blocked_contact_email('User@blocked.example'));
        self::assertTrue(is_blocked_contact_email('ok@test.com'));
        self::assertFalse(is_blocked_contact_email('nope@other.com'));

        // invalid json falls back to defaults
        Database::execute("UPDATE settings SET `value` = 'not-json' WHERE `key` = 'guest_chat_blocked_emails'");
        clearSettingCache();
        $fallback = guest_chat_blocked_email_patterns();
        self::assertContains('*@checkform.email', $fallback);
    }
}
