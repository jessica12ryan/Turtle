<?php

namespace Tests\Integration;

use App\Controllers\DoNotRentController;
use App\Controllers\PreventiveMaintenanceController;
use App\Controllers\PropertyController;
use App\Controllers\ResourceController;
use App\Controllers\StaffController;
use App\Controllers\TenantController;
use App\Controllers\TicketController;

final class ControllerActionCoverageTest extends IntegrationTestCase
{
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = $this->insertUser('cov-admin@example.com', 'admin');
        $_SESSION['user_id'] = $this->adminId;
        $_SESSION['_csrf_token'] = 'csrf-test';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_REFERER'] = 'http://localhost/back';
    }

    private function assertRedirect(callable $fn): string
    {
        try {
            $fn();
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            return $e->url;
        }
    }

    public function testCsrfAndValidationBranches(): void
    {
        $cases = [
            [new ResourceController(), 'store'],
            [new DoNotRentController(), 'store'],
        ];

        foreach ($cases as $case) {
            $controller = $case[0];
            $method = $case[1];

            $_POST = ['_csrf' => 'bad'];
            $url = $this->assertRedirect(fn() => $controller->$method());
            self::assertNotSame('', $url);

            $_POST = ['_csrf' => 'csrf-test'];
            $url2 = $this->assertRedirect(fn() => $controller->$method());
            self::assertNotSame('', $url2);
        }
    }
}
