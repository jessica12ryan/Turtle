<?php

namespace Tests\Integration;

use App\Controllers\ApplicationController;
use App\Controllers\LeaseController;
use App\Controllers\PropertyController;
use App\Controllers\SettingsController;
use App\Controllers\StaffController;
use App\Controllers\TenantController;
use App\Controllers\TicketController;
use App\Core\Database;

final class PaginationIntegrationTest extends IntegrationTestCase
{
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = $this->insertUser('admin-pagination-' . bin2hex(random_bytes(4)) . '@example.com', 'admin');
        $_SESSION['user_id'] = $this->adminId;
        $_SESSION['_csrf_token'] = 'test-csrf-token';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit';
    }

    private function render(callable $fn): string
    {
        ob_start();
        try {
            $fn();
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    public function testStaffListPaginatesAndNormalizesBounds(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->insertUser(sprintf('staff-page-%02d@example.com', $i), 'property_manager');
        }

        $_GET = ['page' => '2', 'per_page' => '10'];
        $html = $this->render(fn() => (new StaffController())->index());

        self::assertStringContainsString('Per page', $html);
        self::assertStringContainsString('Previous', $html);
        self::assertStringContainsString('staff-page-12@example.com', $html);
        self::assertStringNotContainsString('staff-page-01@example.com', $html);

        $_GET = ['page' => '999', 'per_page' => '999'];
        $html = $this->render(fn() => (new StaffController())->index());
        self::assertStringNotContainsString('Per page', $html);
        self::assertStringContainsString('staff-page-01@example.com', $html);
        $_GET = [];
    }

    public function testTenantPropertyLeaseApplicationAndTicketListsPaginate(): void
    {
        $companyId = $this->insertCompany();
        $landlordId = $this->insertUser('pagination-landlord@example.com', 'landlord');

        $properties = [];
        for ($i = 1; $i <= 11; $i++) {
            $properties[$i] = $this->insertProperty($companyId, $landlordId, sprintf('Property %02d', $i));
        }

        for ($i = 1; $i <= 11; $i++) {
            $tenantId = $this->insertUser(sprintf('tenant-%02d@example.com', $i), 'tenant');
            Database::execute(
                "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
                [$properties[$i], $tenantId]
            );
            Database::execute(
                "INSERT INTO leases (property_id, title, document_type, uploaded_by, created_at) VALUES (?, ?, 'lease_agreement', ?, ?)",
                [$properties[$i], sprintf('Lease %02d', $i), $this->adminId, sprintf('2026-01-%02d 00:00:00', $i)]
            );
            Database::execute(
                "INSERT INTO tenant_applications (property_id, status, data, notes, created_at, updated_at) VALUES (?, 'new', ?, '', ?, ?)",
                [
                    $properties[$i],
                    json_encode(['primary_applicant' => ['first_name' => 'App', 'last_name' => sprintf('%02d', $i)]], JSON_THROW_ON_ERROR),
                    sprintf('2026-01-%02d 00:00:00', $i),
                    sprintf('2026-01-%02d 00:00:00', $i),
                ]
            );
            Database::execute(
                "INSERT INTO tickets (property_id, tenant_id, subject, description, category, status, priority, created_at, updated_at) VALUES (?, ?, ?, 'd', 'general', 'open', 'medium', ?, NOW())",
                [$properties[$i], $tenantId, sprintf('Ticket %02d', $i), sprintf('2026-01-%02d 00:00:00', $i)]
            );
        }

        $_GET = ['page' => '2', 'per_page' => '10'];
        $tenantsHtml = $this->render(fn() => (new TenantController())->index());
        $propertiesHtml = $this->render(fn() => (new PropertyController())->index());
        $leasesHtml = $this->render(fn() => (new LeaseController())->index());
        $applicationsHtml = $this->render(fn() => (new ApplicationController())->index());
        $ticketsHtml = $this->render(fn() => (new TicketController())->index());
        $_GET = [];

        foreach ([$tenantsHtml, $propertiesHtml, $leasesHtml, $applicationsHtml, $ticketsHtml] as $html) {
            self::assertStringContainsString('Per page', $html);
            self::assertStringContainsString('Previous', $html);
            self::assertStringContainsString('per_page=10', $html);
        }

        // Tenants/properties are name-ascending; leases/applications/tickets are created-desc.
        self::assertStringContainsString('tenant-11@example.com', $tenantsHtml);
        self::assertStringNotContainsString('tenant-01@example.com', $tenantsHtml);

        self::assertStringContainsString('Property 11', $propertiesHtml);
        self::assertStringNotContainsString('Property 01', $propertiesHtml);

        self::assertStringContainsString('Lease 01', $leasesHtml);
        self::assertStringNotContainsString('Lease 11', $leasesHtml);

        self::assertStringContainsString('App 01', $applicationsHtml);
        self::assertStringNotContainsString('App 11', $applicationsHtml);

        self::assertStringContainsString('Ticket 01', $ticketsHtml);
        self::assertStringNotContainsString('Ticket 11', $ticketsHtml);
    }

    public function testNewListPagesPaginateAndHideControlsWhenSinglePage(): void
    {
        $companyId = $this->insertCompany();
        $landlordId = $this->insertUser('page-landlord@example.com', 'landlord');
        $propertyId = $this->insertProperty($companyId, $landlordId, 'Rent Property');
        $tenantId = $this->insertUser('rent-tenant@example.com', 'tenant');
        \App\Core\Database::execute("INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$propertyId, $tenantId]);
        \App\Core\Database::execute("UPDATE properties SET rent_amount = 1200, rent_due_day = 1 WHERE id = ?", [$propertyId]);

        // Single-page rent list should not show controls.
        $_GET = [];
        $rentHtml = $this->render(fn() => (new \App\Controllers\RentController())->index());
        self::assertStringContainsString('Rent Property', $rentHtml);
        self::assertStringNotContainsString('Per page', $rentHtml);

        // DNR paginates.
        for ($i = 1; $i <= 11; $i++) {
            \App\Core\Database::execute("INSERT INTO do_not_rent_entries (name, comment, created_by, created_at, updated_at) VALUES (?, '', ?, NOW(), NOW())", [sprintf('DNR %02d', $i), $this->adminId]);
        }
        $_GET = ['page' => '2', 'per_page' => '10'];
        $dnrHtml = $this->render(fn() => (new \App\Controllers\DoNotRentController())->index());
        self::assertStringContainsString('Per page', $dnrHtml);
        self::assertStringContainsString('Previous', $dnrHtml);
        $_GET = [];
    }

    public function testMessengerUsersPaginateInsteadOfFixedLimit(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->insertUser(sprintf('messenger-user-%02d@example.com', $i), 'tenant');
        }

        $_GET = ['tab' => 'messenger', 'users_page' => '2', 'users_per_page' => '10'];
        $html = $this->render(fn() => (new SettingsController())->index());
        $_GET = [];

        self::assertStringContainsString('messenger-user-12@example.com', $html);
        self::assertStringNotContainsString('messenger-user-01@example.com', $html);
        self::assertStringContainsString('Per page', $html);
        self::assertStringContainsString('users_per_page=10', $html);
        self::assertStringContainsString('Previous', $html);
    }
}
