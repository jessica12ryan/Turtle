<?php

namespace Tests\Integration;

use App\Core\Database;

final class DoNotRentIntegrationTest extends IntegrationTestCase
{
    public function testDoNotRentTableExists(): void
    {
        $row = Database::fetch("SHOW TABLES LIKE 'do_not_rent_entries'");
        self::assertNotEmpty($row);
    }

    public function testStaffCanCreateAndReadEntries(): void
    {
        $staff = $this->insertUser('staff-dnr@test.local', 'landlord');
        $id = Database::insert(
            "INSERT INTO do_not_rent_entries (name, comment, created_by, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())",
            ['Jane Doe', 'Did not pay rent', $staff]
        );

        $entry = Database::fetch("SELECT * FROM do_not_rent_entries WHERE id = ?", [$id]);
        self::assertNotEmpty($entry);
        self::assertSame('Jane Doe', $entry['name']);
        self::assertSame('Did not pay rent', $entry['comment']);
        self::assertSame($staff, (int)$entry['created_by']);
    }

    public function testTenantIsNotStaffAccessUser(): void
    {
        $tenantId = $this->insertUser('tenant-dnr@test.local', 'tenant');
        $tenant = Database::fetch("SELECT * FROM users WHERE id = ?", [$tenantId]);
        self::assertFalse(is_staff_access_user($tenant));
    }

    public function testResolveSecurePathForDoNotRentDirectory(): void
    {
        $dir = base_path('storage/uploads/do_not_rent/test-' . bin2hex(random_bytes(4)));
        mkdir($dir, 0777, true);
        $file = $dir . '/id.txt';
        file_put_contents($file, 'id');

        try {
            $resolved = resolve_secure_path($file, base_path('storage/uploads/do_not_rent'));
            self::assertSame(realpath($file), $resolved);
            self::assertNull(resolve_secure_path(base_path('storage/uploads/resources/test.txt'), base_path('storage/uploads/do_not_rent')));
        } finally {
            @unlink($file);
            @rmdir($dir);
        }
    }
}
