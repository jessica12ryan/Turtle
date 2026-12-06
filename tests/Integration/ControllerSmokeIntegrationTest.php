<?php

namespace Tests\Integration;

use App\Controllers\CalendarController;
use App\Controllers\HomeController;
use App\Controllers\NotificationController;
use App\Controllers\ProfileController;
use App\Controllers\SettingsController;
use App\Core\Database;

final class ControllerSmokeIntegrationTest extends IntegrationTestCase
{
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = $this->insertUser('admin-smoke@example.com', 'admin');
        $_SESSION['user_id'] = $this->adminId;
        $_SESSION['_csrf_token'] = 'test-csrf-token';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit';
    }

    private function csrf(): string
    {
        return (string) ($_SESSION['_csrf_token'] ?? '');
    }

    public function testNotificationControllerEndpoints(): void
    {
        $n1 = Database::insert(
            "INSERT INTO notifications (user_id, type, data, created_at) VALUES (?, 'ticket.created', ?, NOW())",
            [$this->adminId, json_encode(['message' => 'hello'])]
        );
        $n2 = Database::insert(
            "INSERT INTO notifications (user_id, type, data, created_at, read_at) VALUES (?, 'ticket.created', ?, NOW(), NOW())",
            [$this->adminId, json_encode(['message' => 'read'])]
        );

        $c = new NotificationController();

        ob_start();
        $c->unread();
        $unread = json_decode((string) ob_get_clean(), true);
        self::assertSame(1, (int) ($unread['count'] ?? -1));

        $_GET['show_read'] = '1';
        ob_start();
        $c->list();
        $list = json_decode((string) ob_get_clean(), true);
        self::assertIsArray($list);
        self::assertGreaterThanOrEqual(2, count($list));
        unset($_GET['show_read']);

        ob_start();
        $c->index();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('Notifications', $html);

        $_POST = ['_csrf' => $this->csrf()];
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'xmlhttprequest';
        ob_start();
        $c->read((int) $n1);
        $readResp = json_decode((string) ob_get_clean(), true);
        self::assertTrue($readResp['success'] ?? false);
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);

        $_POST = ['_csrf' => $this->csrf()];
        try {
            $c->readAll();
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            self::assertStringContainsString('/', $e->url);
        }
    }

    public function testProfileEditAndUpdate(): void
    {
        $c = new ProfileController();

        ob_start();
        $c->edit();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('Profile', $html);

        $_POST = [
            '_csrf' => $this->csrf(),
            'name' => 'Admin Updated',
            'timezone' => 'UTC',
            'theme' => 'dark',
            'language' => 'en',
            'password' => '',
        ];
        try {
            $c->update();
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            self::assertStringContainsString('/profile', $e->url);
        }

        $row = Database::fetch("SELECT name, theme, language FROM users WHERE id = ?", [$this->adminId]);
        self::assertSame('Admin Updated', $row['name'] ?? null);
        self::assertSame('dark', $row['theme'] ?? null);
    }

    public function testCalendarIndexAndEvents(): void
    {
        $companyId = $this->insertCompany();
        $propertyId = $this->insertProperty($companyId, $this->adminId, 'Cal Property');
        Database::execute("UPDATE properties SET listed = 1 WHERE id = ?", [$propertyId]);

        $c = new CalendarController();
        ob_start();
        $c->index();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('Calendar', $html);

        $_GET = ['start' => date('Y-m-01'), 'end' => date('Y-m-t')];
        ob_start();
        $c->events();
        $json = (string) ob_get_clean();
        $decoded = json_decode($json, true);
        self::assertTrue(is_array($decoded));
    }

    public function testHomeIndexRendersForAdmin(): void
    {
        $c = new HomeController();
        ob_start();
        $c->index();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('Home', $html);
        self::assertStringContainsString('Turtle', $html);
    }
}
