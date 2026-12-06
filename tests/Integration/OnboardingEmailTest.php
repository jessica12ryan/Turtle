<?php

namespace Tests\Integration;

use App\Controllers\AuthController;
use App\Core\Database;
use Tests\RedirectException;

final class OnboardingEmailTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [];
        $_SESSION = [];

        // Default to a closed local port so failure-path tests are deterministic
        // and never depend on an external SMTP server.
        $this->useFailingMail();
        $this->setSetting('mail_from_address', 'noreply@example.test');
        $this->setSetting('mail_from_name', 'Turtle Test');
    }

    protected function tearDown(): void
    {
        $_POST = [];
        $_SESSION = [];
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['REQUEST_METHOD']);
        parent::tearDown();
    }

    private function setSetting(string $key, string $value): void
    {
        $existing = Database::fetch("SELECT `key` FROM settings WHERE `key` = ?", [$key]);
        if ($existing) {
            Database::execute("UPDATE settings SET `value` = ? WHERE `key` = ?", [$value, $key]);
        } else {
            Database::execute("INSERT INTO settings (`key`, `value`) VALUES (?, ?)", [$key, $value]);
        }
    }

    private function useFailingMail(): void
    {
        $this->setSetting('mail_host', '127.0.0.1');
        $this->setSetting('mail_port', '1');
    }

    private function useMailpit(): void
    {
        $this->setSetting('mail_host', 'mailpit');
        $this->setSetting('mail_port', '1025');
        $this->clearMailpit();
    }

    private function clearMailpit(): void
    {
        $ch = curl_init('http://mailpit:8025/api/v1/messages');
        if ($ch === false) {
            return;
        }
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 2);
        curl_exec($ch);
        curl_close($ch);
    }

    private function mailpitMessages(): array
    {
        $ch = curl_init('http://mailpit:8025/api/v1/messages');
        if ($ch === false) {
            return [];
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 2);
        $body = curl_exec($ch);
        curl_close($ch);
        if (!is_string($body) || $body === '') {
            return [];
        }
        $decoded = json_decode($body, true);
        return $decoded['messages'] ?? [];
    }

    private function insertPendingTenant(string $email = 'tenant@example.test', string $name = 'Test Tenant'): int
    {
        $id = Database::insert(
            "INSERT INTO users (name, email, password, role, must_change_password, created_at, updated_at)
             VALUES (?, ?, ?, 'tenant', 1, NOW(), NOW())",
            [$name, $email, password_hash('original-password', PASSWORD_DEFAULT)]
        );
        return (int)$id;
    }

    private function insertOnboardedTenant(string $email = 'tenant@example.test', string $name = 'Test Tenant'): int
    {
        $id = Database::insert(
            "INSERT INTO users (name, email, password, role, must_change_password, created_at, updated_at)
             VALUES (?, ?, ?, 'tenant', 0, NOW(), NOW())",
            [$name, $email, password_hash('original-password', PASSWORD_DEFAULT)]
        );
        return (int)$id;
    }

    private function postOnboarding(string $email): string
    {
        $_SESSION['_csrf_token'] = 'test-csrf-token';
        $_POST = [
            '_csrf' => 'test-csrf-token',
            'email' => $email,
        ];

        $controller = new AuthController();
        try {
            $controller->onboardingPost();
            $this->fail('Expected redirect.');
        } catch (RedirectException $e) {
            return $e->url;
        } catch (\RuntimeException $e) {
            // Compatibility with tests that stub App\\Controllers\\redirect().
            if (str_starts_with($e->getMessage(), 'redirect:')) {
                return substr($e->getMessage(), strlen('redirect:'));
            }
            throw $e;
        }
    }

    public function testIneligibleTenantDoesNotRotatePasswordOrLogSent(): void
    {
        $userId = $this->insertOnboardedTenant();
        $before = Database::fetch("SELECT password FROM users WHERE id = ?", [$userId]);

        $url = $this->postOnboarding('tenant@example.test');

        $after = Database::fetch("SELECT password FROM users WHERE id = ?", [$userId]);
        self::assertSame($before['password'], $after['password'], 'Password must not be rotated for non-pending tenant.');
        self::assertSame('/login', $url);

        $sentLog = Database::fetch(
            "SELECT id FROM activity_logs WHERE action = 'auth.welcome_sent' AND description LIKE ?",
            ['%tenant@example.test%']
        );
        self::assertNull($sentLog, 'Must not log welcome-sent when no email was sent.');

        $mailLog = Database::fetch(
            "SELECT id FROM activity_logs WHERE action = 'notifications.email_sent' AND description LIKE ?",
            ['%tenant@example.test%']
        );
        self::assertNull($mailLog, 'Must not log email-sent when no email was sent.');

        self::assertSame(
            'If an invitation is pending, a welcome email has been sent.',
            $_SESSION['_flash']['success'] ?? null
        );
    }

    public function testUnknownEmailDoesNotLeakOrSend(): void
    {
        $url = $this->postOnboarding('nobody@example.test');

        self::assertSame('/login', $url);
        self::assertSame(
            'If an invitation is pending, a welcome email has been sent.',
            $_SESSION['_flash']['success'] ?? null
        );
        $mailLog = Database::fetch(
            "SELECT id FROM activity_logs WHERE action = 'notifications.email_sent' AND description LIKE ?",
            ['%nobody@example.test%']
        );
        self::assertNull($mailLog);
    }

    public function testFailedSendDoesNotRotatePasswordOrClaimSuccess(): void
    {
        $userId = $this->insertPendingTenant();
        $before = Database::fetch("SELECT password FROM users WHERE id = ?", [$userId]);

        $url = $this->postOnboarding('tenant@example.test');

        $after = Database::fetch("SELECT password FROM users WHERE id = ?", [$userId]);
        self::assertSame(
            $before['password'],
            $after['password'],
            'Password must not be rotated when onboarding email fails to send.'
        );

        $sentLog = Database::fetch(
            "SELECT id FROM activity_logs WHERE action = 'auth.welcome_sent' AND description LIKE ?",
            ['%tenant@example.test%']
        );
        self::assertNull($sentLog, 'Must not log welcome-sent when delivery failed.');

        $mailLog = Database::fetch(
            "SELECT id FROM activity_logs WHERE action = 'notifications.email_sent' AND description LIKE ?",
            ['%tenant@example.test%']
        );
        self::assertNull($mailLog, 'Must not log email-sent when delivery failed.');

        self::assertArrayNotHasKey('success', $_SESSION['_flash'] ?? []);
        self::assertNotEmpty($_SESSION['_flash']['error'] ?? null, 'User should see an error when send fails.');
        self::assertSame('/onboarding', $url);
    }

    public function testPendingTenantReceivesOnboardingEmailAndPasswordIsRotated(): void
    {
        $this->useMailpit();
        $userId = $this->insertPendingTenant();
        $before = Database::fetch("SELECT password FROM users WHERE id = ?", [$userId]);

        $url = $this->postOnboarding('tenant@example.test');

        $after = Database::fetch("SELECT password, must_change_password FROM users WHERE id = ?", [$userId]);
        self::assertNotSame($before['password'], $after['password'], 'Password should be rotated when onboarding email is sent.');
        self::assertSame(1, (int)$after['must_change_password']);

        self::assertSame('/login', $url);
        self::assertSame(
            'If an invitation is pending, a welcome email has been sent.',
            $_SESSION['_flash']['success'] ?? null
        );

        $sentLog = Database::fetch(
            "SELECT id FROM activity_logs WHERE action = 'auth.welcome_sent' AND description LIKE ?",
            ['%tenant@example.test%']
        );
        self::assertNotNull($sentLog, 'Should log welcome-sent when email was delivered.');

        $mailLog = Database::fetch(
            "SELECT id FROM activity_logs WHERE action = 'notifications.email_sent' AND description LIKE ?",
            ['%tenant@example.test%']
        );
        self::assertNotNull($mailLog, 'Should log email-sent when email was delivered.');

        $messages = $this->mailpitMessages();
        self::assertNotEmpty($messages, 'Mailpit should have received the onboarding email.');
        $subjects = array_map(static fn($m) => $m['Subject'] ?? '', $messages);
        self::assertTrue(
            (bool)array_filter($subjects, static fn($s) => str_contains((string)$s, 'Complete Your Onboarding')),
            'Expected onboarding email subject in Mailpit.'
        );
    }
}
