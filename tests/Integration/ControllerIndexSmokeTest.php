<?php

namespace Tests\Integration;

use App\Controllers\ApplicationController;
use App\Controllers\DoNotRentController;
use App\Controllers\LeaseController;
use App\Controllers\PreventiveMaintenanceController;
use App\Controllers\PropertyController;
use App\Controllers\RentController;
use App\Controllers\ResourceController;
use App\Controllers\SettingsController;
use App\Controllers\StaffController;
use App\Controllers\TenantController;
use App\Controllers\TicketController;

final class ControllerIndexSmokeTest extends IntegrationTestCase
{
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = $this->insertUser('admin-index@example.com', 'admin');
        $_SESSION['user_id'] = $this->adminId;
        $_SESSION['_csrf_token'] = 'test-csrf-token';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit';
    }

    private function assertRenders(callable $fn, string $expected = '<'): void
    {
        ob_start();
        try {
            $fn();
        } finally {
            $html = (string) ob_get_clean();
        }
        self::assertStringContainsString($expected, $html);
        self::assertGreaterThan(100, strlen($html));
    }

    public function testAdminIndexPagesRender(): void
    {
        $this->assertRenders(fn() => (new SettingsController())->index(), 'Settings');
        $this->assertRenders(fn() => (new TenantController())->index(), 'Tenant');
        $this->assertRenders(fn() => (new PropertyController())->index(), 'Propert');
        $this->assertRenders(fn() => (new TicketController())->index(), 'Ticket');
        $this->assertRenders(fn() => (new StaffController())->index(), 'Staff');
        $this->assertRenders(fn() => (new LeaseController())->index(), 'Lease');
        $this->assertRenders(fn() => (new ResourceController())->index(), 'Resource');
        $this->assertRenders(fn() => (new DoNotRentController())->index(), 'Do Not Rent');
        $this->assertRenders(fn() => (new RentController())->index(), 'Rent');
        $this->assertRenders(fn() => (new PreventiveMaintenanceController())->index(), 'Maintenance');
        $this->assertRenders(fn() => (new ApplicationController())->index(), 'Application');
    }
}
