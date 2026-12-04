<?php

namespace Tests\Integration;

use App\Controllers\SettingsController;
use App\Core\Database;

final class MessengerSettingsIntegrationTest extends IntegrationTestCase
{
    private function makeController(): SettingsController
    {
        return new SettingsController();
    }

    private function setCsrf(): string
    {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(16));
        return (string)$_SESSION['_csrf_token'];
    }

    private function captureRedirect(callable $call): string
    {
        try {
            $call();
        } catch (\RuntimeException $e) {
            $prefix = 'redirect:';
            if (str_starts_with($e->getMessage(), $prefix)) {
                return substr($e->getMessage(), strlen($prefix));
            }
            throw $e;
        }
        self::fail('Expected redirect.');
    }

    public function testDeleteMessengerMessageRemovesMessageAndRedirectsToConversation(): void
    {
        $alice = $this->insertUser('alice@example.test', 'landlord');
        $bob = $this->insertUser('bob@example.test', 'tenant');
        $id = Database::insert(
            "INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, NOW())",
            [$alice, $bob, 'hello']
        );
        $csrf = $this->setCsrf();

        try {
            $_POST = ['_csrf' => $csrf, 'q' => 'hello', 'conversation' => 'ignored'];
            $url = $this->captureRedirect(fn() => $this->makeController()->deleteMessengerMessage($id));
        } finally {
            $_POST = [];
        }

        self::assertNull(Database::fetch("SELECT id FROM messages WHERE id = ?", [$id]));
        $expectedConversation = min($alice, $bob) . '-' . max($alice, $bob);
        self::assertStringContainsString('tab=messenger', $url);
        self::assertStringContainsString('conversation=' . $expectedConversation, $url);
        self::assertStringContainsString('q=hello', $url);
    }

    public function testDeleteMessengerMessageRejectsInvalidCsrf(): void
    {
        $alice = $this->insertUser('alice2@example.test', 'landlord');
        $bob = $this->insertUser('bob2@example.test', 'tenant');
        $id = Database::insert(
            "INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, NOW())",
            [$alice, $bob, 'secret']
        );
        $_SESSION['_csrf_token'] = 'valid-token';

        try {
            $_POST = ['_csrf' => 'wrong'];
            $url = $this->captureRedirect(fn() => $this->makeController()->deleteMessengerMessage($id));
        } finally {
            $_POST = [];
        }

        self::assertNotNull(Database::fetch("SELECT id FROM messages WHERE id = ?", [$id]));
        self::assertStringContainsString('tab=messenger', $url);
    }

    public function testClearMessengerHistoryDeletesAllMessagesForUser(): void
    {
        $alice = $this->insertUser('alice3@example.test', 'landlord');
        $bob = $this->insertUser('bob3@example.test', 'tenant');
        $carol = $this->insertUser('carol3@example.test', 'property_manager');
        Database::insert("INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, NOW())", [$alice, $bob, 'a']);
        Database::insert("INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, NOW())", [$bob, $alice, 'b']);
        Database::insert("INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, NOW())", [$carol, $bob, 'c']);
        Database::insert("INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, NOW())", [$alice, $carol, 'keep']);
        $csrf = $this->setCsrf();

        try {
            $_POST = ['_csrf' => $csrf, 'user_id' => $bob];
            $url = $this->captureRedirect(fn() => $this->makeController()->clearMessengerHistory());
        } finally {
            $_POST = [];
        }

        $bobMessages = Database::fetchAll(
            "SELECT id FROM messages WHERE sender_id = ? OR recipient_id = ?",
            [$bob, $bob]
        );
        self::assertSame([], $bobMessages);
        $remaining = Database::fetchAll("SELECT body FROM messages ORDER BY body", []);
        self::assertCount(1, $remaining);
        self::assertSame('keep', $remaining[0]['body']);
        self::assertStringContainsString('tab=messenger', $url);
    }

    public function testResetMessengerPresenceDeletesPresenceRow(): void
    {
        $user = $this->insertUser('presence@example.test', 'landlord');
        Database::execute(
            "INSERT INTO user_presence (user_id, last_seen) VALUES (?, NOW())
             ON DUPLICATE KEY UPDATE last_seen = NOW()",
            [$user]
        );
        self::assertNotNull(Database::fetch("SELECT user_id FROM user_presence WHERE user_id = ?", [$user]));
        $csrf = $this->setCsrf();

        try {
            $_POST = ['_csrf' => $csrf, 'user_id' => $user];
            $url = $this->captureRedirect(fn() => $this->makeController()->resetMessengerPresence());
        } finally {
            $_POST = [];
        }

        self::assertNull(Database::fetch("SELECT user_id FROM user_presence WHERE user_id = ?", [$user]));
        self::assertStringContainsString('tab=messenger', $url);
    }

    public function testResetMessengerPresenceRejectsUnknownUser(): void
    {
        $csrf = $this->setCsrf();
        try {
            $_POST = ['_csrf' => $csrf, 'user_id' => 999999];
            $url = $this->captureRedirect(fn() => $this->makeController()->resetMessengerPresence());
        } finally {
            $_POST = [];
        }

        self::assertStringContainsString('tab=messenger', $url);
        self::assertSame('User not found.', $_SESSION['_flash']['error'] ?? null);
    }

    public function testDeleteGroupMessengerMessageRemovesMessageAndRedirects(): void
    {
        $alice = $this->insertUser('groupalice@example.test', 'property_manager');
        $id = Database::insert(
            "INSERT INTO group_messages (group_key, sender_id, body, created_at) VALUES (?, ?, ?, NOW())",
            ['staff', $alice, 'hello staff']
        );
        $csrf = $this->setCsrf();

        try {
            $_POST = ['_csrf' => $csrf, 'q' => 'hello', 'source' => 'group'];
            $url = $this->captureRedirect(fn() => $this->makeController()->deleteMessengerMessage($id));
        } finally {
            $_POST = [];
        }

        self::assertNull(Database::fetch("SELECT id FROM group_messages WHERE id = ?", [$id]));
        self::assertStringContainsString('tab=messenger', $url);
        self::assertStringContainsString('conversation=group%3Astaff', $url);
        self::assertStringContainsString('q=hello', $url);
    }
}

namespace App\Controllers;

function redirect(string $url): never
{
    throw new \RuntimeException('redirect:' . $url);
}
