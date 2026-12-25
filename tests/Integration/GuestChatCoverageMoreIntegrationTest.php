<?php

namespace Tests\Integration;

use App\Core\Database;
use App\Core\GuestChat;

final class GuestChatCoverageMoreIntegrationTest extends IntegrationTestCase
{
    private function makeChat(string $email = 'guest@example.com', string $name = 'Guest'): array
    {
        $landlord = $this->insertUser('gc-landlord@example.com', 'landlord');
        $companyId = $this->insertCompany('GC Co');
        $propId = $this->insertProperty($companyId, $landlord, 'GC Prop');
        $chatId = Database::insert(
            "INSERT INTO guest_chats (property_id, guest_name, guest_email, last_activity, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW(), NOW())",
            [$propId, $name, strtolower($email)]
        );
        $token = GuestChat::generateToken();
        GuestChat::registerToken($chatId, $token);
        return ['chat_id' => $chatId, 'property_id' => $propId, 'token' => $token, 'landlord_id' => $landlord, 'company_id' => $companyId];
    }

    public function testTokenHelpersAndFindByTokenAndId(): void
    {
        $chat = $this->makeChat();
        self::assertTrue(GuestChat::isValidToken($chat['token']));
        self::assertFalse(GuestChat::isValidToken('nope'));
        self::assertSame(hash('sha256', $chat['token']), GuestChat::hashToken($chat['token']));

        $found = GuestChat::findByToken($chat['token']);
        self::assertIsArray($found);
        self::assertSame($chat['chat_id'], (int)$found['id']);

        self::assertNull(GuestChat::findByToken(str_repeat('a', 64))); // valid format but unknown

        $byId = GuestChat::findById($chat['chat_id']);
        self::assertIsArray($byId);
        self::assertSame('GC Prop', $byId['property_name']);
        self::assertNull(GuestChat::findById(999999));
    }

    public function testVisitorHubAndChatFlow(): void
    {
        $chat = $this->makeChat('visitor@example.com', 'Visitor One');
        $guestId = GuestChat::findOrCreateVisitor('visitor@example.com', 'Visitor One');
        self::assertGreaterThan(0, $guestId);

        $visitor = GuestChat::findVisitorByEmail('visitor@example.com');
        self::assertIsArray($visitor);
        self::assertSame($guestId, $visitor['id']);

        $hubToken = GuestChat::issueHubToken($guestId);
        self::assertTrue(GuestChat::isValidToken($hubToken));

        $hubVisitor = GuestChat::findVisitorByHubToken($hubToken);
        self::assertIsArray($hubVisitor);
        self::assertSame($guestId, $hubVisitor['id']);

        // cookie-based hub visitor lookup
        $_COOKIE[GuestChat::HUB_COOKIE_PREFIX . $guestId] = $hubToken;
        $fromCookie = GuestChat::hubVisitor();
        self::assertIsArray($fromCookie);
        self::assertSame($guestId, $fromCookie['id']);
        self::assertSame($hubToken, GuestChat::hubTokenFor($guestId));
        unset($_COOKIE[GuestChat::HUB_COOKIE_PREFIX . $guestId]);

        $chats = GuestChat::chatsForVisitor($guestId);
        self::assertNotEmpty($chats);
        $foundChat = GuestChat::findChatForVisitorProperty($guestId, $chat['property_id']);
        self::assertIsArray($foundChat);
        self::assertSame($chat['chat_id'], $foundChat['id']);

        // append message and register/issue token
        GuestChat::appendMessage($chat['chat_id'], 'Hello there');
        $newToken = GuestChat::issueToken($chat['chat_id']);
        self::assertTrue(GuestChat::isValidToken($newToken));
        self::assertNotNull(GuestChat::findByToken($newToken));

        // invalid token register is no-op
        GuestChat::registerToken($chat['chat_id'], 'bad');
    }

    public function testCookieChatsAndChatTokenFromCookie(): void
    {
        $chat = $this->makeChat('cookie@example.com', 'Cookie User');
        $_COOKIE[GuestChat::COOKIE_PREFIX . $chat['chat_id']] = $chat['token'];

        $token = GuestChat::chatTokenFromCookie($chat['chat_id']);
        self::assertSame($chat['token'], $token);

        $cookieChats = GuestChat::cookieChats();
        self::assertNotEmpty($cookieChats);
        $ids = array_map(static fn($c) => (int)$c['id'], $cookieChats);
        self::assertContains($chat['chat_id'], $ids);

        unset($_COOKIE[GuestChat::COOKIE_PREFIX . $chat['chat_id']]);
        self::assertNull(GuestChat::chatTokenFromCookie($chat['chat_id']));
        self::assertSame([], GuestChat::cookieChats());
    }

    public function testScopedChatsAndUnreadCount(): void
    {
        $chat = $this->makeChat('scoped@example.com', 'Scoped');
        $admin = Database::fetch("SELECT * FROM users WHERE role = 'admin' LIMIT 1");
        if (!$admin) {
            $adminId = $this->insertUser('gc-admin@example.com', 'admin');
            $admin = Database::fetch("SELECT * FROM users WHERE id = ?", [$adminId]);
        }
        self::assertIsArray($admin);

        Database::insert("INSERT INTO guest_chat_messages (chat_id, sender_type, body, created_at) VALUES (?, 'guest', 'hi', NOW())", [$chat['chat_id']]);

        $chats = GuestChat::scopedChats($admin, false);
        $ids = array_map(static fn($c) => (int)$c['id'], $chats);
        self::assertContains($chat['chat_id'], $ids);

        $unread = GuestChat::unreadCount($admin);
        self::assertGreaterThanOrEqual(1, $unread);
    }

    public function testEmailLinks(): void
    {
        $chat = $this->makeChat('mail@example.com', 'Mailer');
        $token = $chat['token'];
        $hubToken = GuestChat::generateToken();

        self::assertTrue(GuestChat::emailLink('mail@example.com', $token, 'GC Prop', $hubToken));
        self::assertTrue(GuestChat::emailHubLink('mail@example.com', $hubToken, 2));
        self::assertTrue(GuestChat::emailHubLink('mail@example.com', $hubToken, 1));

        $chatRow = GuestChat::findById($chat['chat_id']);
        self::assertIsArray($chatRow);
        self::assertTrue(GuestChat::emailStaffReply($chatRow, 'Reply body', $token));

        // invalid cases
        self::assertFalse(GuestChat::emailLink('bad', $token, 'GC Prop'));
        self::assertFalse(GuestChat::emailHubLink('bad', $hubToken, 1));
    }

    public function testEmailKeyAndInvalidVisitorInputs(): void
    {
        self::assertSame(hash('sha256', 'a@b.com'), GuestChat::emailKey('  A@B.COM  '));
        self::assertSame(0, GuestChat::findOrCreateVisitor('', 'Name'));
        self::assertSame(0, GuestChat::findOrCreateVisitor('bad', 'Name'));
        self::assertNull(GuestChat::findVisitorByEmail('bad'));
        self::assertNull(GuestChat::findVisitorByHubToken('bad'));
    }
}
