<?php

namespace Tests\Integration;

use App\Controllers\LeaseController;
use App\Controllers\PreventiveMaintenanceController;
use App\Controllers\PropertyController;
use App\Controllers\ResourceController;
use App\Controllers\StaffController;
use App\Controllers\TenantController;
use App\Controllers\TicketController;

final class ControllerCreatePageSmokeTest extends IntegrationTestCase
{
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = $this->insertUser('admin-create@example.com', 'admin');
        $_SESSION['user_id'] = $this->adminId;
        $_SESSION['_csrf_token'] = 'csrf-test';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    private function assertRenders(callable $fn, string $needle): void
    {
        ob_start();
        try {
            $fn();
        } finally {
            $html = (string) ob_get_clean();
        }
        self::assertStringContainsString($needle, $html);
    }

    public function testCreatePagesRender(): void
    {
        $this->assertRenders(fn() => (new PropertyController())->create(), 'Property');
        $this->assertRenders(fn() => (new StaffController())->create(), 'Staff');
        $this->assertRenders(fn() => (new TenantController())->create(), 'Tenant');
        $this->assertRenders(fn() => (new ResourceController())->create(), 'Resource');
        $this->assertRenders(fn() => (new PreventiveMaintenanceController())->create(), 'Maintenance');
        $this->assertRenders(fn() => (new LeaseController())->create(), 'Document');
        $this->assertRenders(fn() => (new TicketController())->create(), 'Ticket');
    }
}
