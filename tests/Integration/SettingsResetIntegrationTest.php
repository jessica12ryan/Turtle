<?php

namespace Tests\Integration;

use App\Controllers\SettingsController;
use App\Core\Database;

final class SettingsResetIntegrationTest extends IntegrationTestCase
{
    private function makeController(array $uploadRoots = []): SettingsController
    {
        return new class ($uploadRoots) extends SettingsController {
            /** @param list<string> $uploadRoots */
            public function __construct(private array $uploadRoots)
            {
            }

            protected function resetUploadRoots(): array
            {
                return $this->uploadRoots;
            }
        };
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
        } catch (\Tests\RedirectException $e) {
            return $e->url;
        } catch (\RuntimeException $e) {
            $prefix = 'redirect:';
            if (str_starts_with($e->getMessage(), $prefix)) {
                return substr($e->getMessage(), strlen($prefix));
            }
            throw $e;
        }
        self::fail('Expected redirect.');
    }

    public function testResetEverythingDeletesAllSavedDataAndReturnsToSetup(): void
    {
        $adminId = $this->insertUser('admin-reset@example.test', 'admin');
        $_SESSION['user_id'] = $adminId;

        $companyId = $this->insertCompany('Reset Co');
        $propertyId = $this->insertProperty($companyId, $adminId, 'Reset Property');
        $tenantId = $this->insertUser('tenant-reset@example.test', 'tenant');

        Database::execute(
            "INSERT INTO property_tenant (property_id, tenant_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
            [$propertyId, $tenantId]
        );
        Database::execute(
            "INSERT INTO do_not_rent_entries (name, comment, created_by, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())",
            ['Blocked Person', 'reason', $adminId]
        );
        Database::execute(
            "INSERT INTO notifications (user_id, type, data, created_at) VALUES (?, 'system', ?, NOW())",
            [$adminId, '{"message":"test"}']
        );
        Database::execute(
            "INSERT INTO settings (`key`, `value`) VALUES ('site_name', 'My Site') ON DUPLICATE KEY UPDATE `value` = 'My Site'",
            []
        );

        $uploadRoot = sys_get_temp_dir() . '/turtle-reset-test-' . bin2hex(random_bytes(4));
        $nested = $uploadRoot . '/property_photos/1';
        mkdir($nested, 0777, true);
        file_put_contents($nested . '/photo.jpg', 'fake-image');
        self::assertFileExists($nested . '/photo.jpg');

        $csrf = $this->setCsrf();
        try {
            $_POST = ['_csrf' => $csrf, 'reset_all' => '1'];
            $url = $this->captureRedirect(fn() => $this->makeController([$uploadRoot])->reset());
        } finally {
            $_POST = [];
            if (is_dir($uploadRoot)) {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($uploadRoot, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($iterator as $file) {
                    $path = $file->getPathname();
                    if ($file->isDir()) {
                        @rmdir($path);
                    } else {
                        @unlink($path);
                    }
                }
                @rmdir($uploadRoot);
            }
        }

        self::assertSame('/setup', $url);
        self::assertFalse(setup_is_complete());
        self::assertNull(Database::fetch("SELECT id FROM users WHERE id = ?", [$adminId]));
        self::assertNull(Database::fetch("SELECT id FROM users WHERE id = ?", [$tenantId]));
        self::assertNull(Database::fetch("SELECT id FROM do_not_rent_entries LIMIT 1"));
        self::assertNull(Database::fetch("SELECT id FROM properties LIMIT 1"));
        self::assertNull(Database::fetch("SELECT id FROM companies LIMIT 1"));
        self::assertNull(Database::fetch("SELECT id FROM notifications LIMIT 1"));
        self::assertNull(Database::fetch("SELECT `key` FROM settings WHERE `key` = 'site_name'"));

        $versionRow = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'app_version'");
        $detected = detect_app_version();
        if ($detected !== '0.0.0') {
            self::assertSame($detected, $versionRow['value'] ?? null);
        } else {
            self::assertNull($versionRow);
        }
        self::assertFalse(is_dir($uploadRoot));
    }
}
