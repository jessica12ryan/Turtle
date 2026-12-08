<?php

namespace Tests\Integration;

use App\Controllers\PreventiveMaintenanceController;
use App\Core\Database;

final class PreventiveMaintenanceArchivedVisibilityTest extends IntegrationTestCase
{
    private int $landlordId;
    private int $pmId;
    private int $propertyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->landlordId = $this->insertUser('pm-landlord@example.com', 'landlord');
        $companyId = $this->insertCompany();
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $this->landlordId]);
        $this->propertyId = $this->insertProperty($companyId, $this->landlordId, 'PM Property');

        $this->pmId = $this->insertUser('pm-user@example.com', 'property_manager');
        Database::execute("INSERT INTO company_user (company_id, user_id) VALUES (?, ?)", [$companyId, $this->pmId]);
        // Give PM access to property
        Database::execute("UPDATE properties SET property_manager_id = ? WHERE id = ?", [$this->pmId, $this->propertyId]);

        $_SESSION['_csrf_token'] = 'test-csrf-token';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['REQUEST_URI'] = '/preventive-maintenance';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit';
    }

    private function insertPmItem(string $title, bool $archived = false): int
    {
        return Database::insert(
            "INSERT INTO preventive_maintenance_items
                (property_id, title, description, initial_service_date, next_service_date, service_interval, created_by, updated_by, archived_at, created_at, updated_at)
             VALUES (?, ?, NULL, '2026-01-01', '2026-02-01', 'monthly', ?, ?, " . ($archived ? "NOW()" : "NULL") . ", NOW(), NOW())",
            [$this->propertyId, $title, $this->landlordId, $this->landlordId]
        );
    }

    private function renderIndex(): string
    {
        ob_start();
        try {
            (new PreventiveMaintenanceController())->index();
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    public function testPropertyManagerWithoutArchiveRestoreCannotSeeArchivedItems(): void
    {
        $this->insertPmItem('Active PM Item', false);
        $this->insertPmItem('Archived PM Item', true);

        $_SESSION['user_id'] = $this->pmId;
        $_GET = ['show_archived' => '1'];

        $html = $this->renderIndex();

        self::assertStringContainsString('Active PM Item', $html);
        self::assertStringNotContainsString('Archived PM Item', $html);
        self::assertStringNotContainsString('Show archived', $html);
        self::assertStringNotContainsString('Showing archived', $html);
    }

    public function testAdminCanSeeArchivedItemsWhenRequested(): void
    {
        $adminId = $this->insertUser('pm-admin@example.com', 'admin');
        $this->insertPmItem('Active PM Item', false);
        $this->insertPmItem('Archived PM Item', true);

        $_SESSION['user_id'] = $adminId;
        $_GET = ['show_archived' => '1'];

        $html = $this->renderIndex();

        self::assertStringContainsString('Active PM Item', $html);
        self::assertStringContainsString('Archived PM Item', $html);
        self::assertStringContainsString('Showing archived', $html);
    }

    public function testShowArchivedIgnoredWithoutPermission(): void
    {
        $this->insertPmItem('Active PM Item', false);
        $this->insertPmItem('Archived PM Item', true);

        $_SESSION['user_id'] = $this->pmId;
        $_GET = [];

        $html = $this->renderIndex();

        self::assertStringContainsString('Active PM Item', $html);
        self::assertStringNotContainsString('Archived PM Item', $html);
    }
}
