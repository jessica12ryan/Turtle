<?php

namespace Tests\Unit;

use Tests\TestCase;

final class BackupArchiveTest extends TestCase
{
    public function testArchiveWithEnvIsRejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'turtle_zip_');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('.env', 'APP_KEY=secret');
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->close();

        try {
            $check = new \ZipArchive();
            $check->open($path);
            self::assertTrue(backup_archive_contains_env($check));
            $check->close();
        } finally {
            @unlink($path);
        }
    }

    public function testNormalBackupWithEnvExampleIsAccepted(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'turtle_zip_');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('.env.example', 'APP_KEY=');
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->close();

        try {
            $check = new \ZipArchive();
            $check->open($path);
            self::assertFalse(backup_archive_contains_env($check));
            $check->close();
        } finally {
            @unlink($path);
        }
    }

    public function testArchiveValidateRejectsEnv(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'turtle_zip_');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('.env', 'APP_KEY=secret');
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->close();

        try {
            $check = new \ZipArchive();
            $check->open($path);
            self::assertNotNull(backup_archive_validate($check));
            $check->close();
        } finally {
            @unlink($path);
        }
    }

    public function testArchiveValidateRejectsPathTraversal(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'turtle_zip_');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('../evil.php', '<?php');
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->close();

        try {
            $check = new \ZipArchive();
            $check->open($path);
            self::assertNotNull(backup_archive_validate($check));
            $check->close();
        } finally {
            @unlink($path);
        }
    }

    public function testArchiveValidateAcceptsNormalBackup(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'turtle_zip_');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->addFromString('uploads/logo/logo.png', 'png');
        $zip->close();

        try {
            $check = new \ZipArchive();
            $check->open($path);
            self::assertNull(backup_archive_validate($check));
            $check->close();
        } finally {
            @unlink($path);
        }
    }

    public function testBackupRestoreTargetIsSafeRejectsTraversal(): void
    {
        $base = sys_get_temp_dir() . '/turtle_restore_test_' . bin2hex(random_bytes(4));
        mkdir($base, 0755, true);
        try {
            self::assertFalse(backup_restore_target_is_safe($base, '../evil.php'));
            self::assertFalse(backup_restore_target_is_safe($base, '/etc/passwd'));
            self::assertTrue(backup_restore_target_is_safe($base, 'logo/logo.png'));
        } finally {
            @rmdir($base);
        }
    }
}
