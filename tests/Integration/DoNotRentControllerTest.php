<?php

namespace Tests\Integration;

use App\Controllers\DoNotRentController;
use App\Core\Database;

final class DoNotRentControllerTest extends IntegrationTestCase
{
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = $this->insertUser('dnr-admin@example.com', 'admin');
        $_SESSION['user_id'] = $this->adminId;
        $_SESSION['_csrf_token'] = 'csrf-test';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['REQUEST_URI'] = '/do-not-rent';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    public function testCreateStoreEditUpdateDestroy(): void
    {
        $c = new DoNotRentController();

        ob_start();
        $c->create();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('Do Not Rent', $html);

        $_POST = ['_csrf' => 'csrf-test', 'name' => 'Bad Tenant', 'comment' => 'Late payments'];
        try {
            $c->store();
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            self::assertStringContainsString('/do-not-rent', $e->url);
        }

        $row = Database::fetch("SELECT * FROM do_not_rent_entries WHERE name = ?", ['Bad Tenant']);
        self::assertNotNull($row);
        $id = (int) $row['id'];

        ob_start();
        $c->edit($id);
        $editHtml = (string) ob_get_clean();
        self::assertStringContainsString('Bad Tenant', $editHtml);

        $_POST = ['_csrf' => 'csrf-test', 'name' => 'Bad Tenant Updated', 'comment' => 'Updated'];
        try {
            $c->update($id);
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            self::assertStringContainsString('/do-not-rent', $e->url);
        }
        $updated = Database::fetch("SELECT * FROM do_not_rent_entries WHERE id = ?", [$id]);
        self::assertSame('Bad Tenant Updated', $updated['name'] ?? null);

        $_POST = ['_csrf' => 'csrf-test'];
        try {
            $c->destroy($id);
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            self::assertStringContainsString('/do-not-rent', $e->url);
        }
        $deleted = Database::fetch("SELECT * FROM do_not_rent_entries WHERE id = ?", [$id]);
        self::assertNull($deleted);
    }

    public function testStoreInvalidRedirectsBack(): void
    {
        $c = new DoNotRentController();
        $_POST = ['_csrf' => 'csrf-test', 'name' => '', 'comment' => 'x'];
        $_SERVER['HTTP_REFERER'] = 'http://localhost/do-not-rent/create';
        try {
            $c->store();
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            self::assertStringContainsString('/do-not-rent', $e->url);
        }
    }
}
