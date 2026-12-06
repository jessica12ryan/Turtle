<?php

namespace Tests\Unit;

use Tests\TestCase;

final class FunctionsRedirectAndZipTest extends TestCase
{
    public function testRedirectThrowsInTests(): void
    {
        $this->expectException(\Tests\RedirectException::class);
        redirect('/home');
    }

    public function testRedirectBackUsesReferer(): void
    {
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['HTTP_REFERER'] = 'http://localhost/prev?page=1';
        try {
            redirectBack();
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            self::assertStringContainsString('/prev?page=1', $e->url);
        }
    }

    public function testRedirectBackFallsBackToHome(): void
    {
        $_SERVER['HTTP_HOST'] = 'localhost';
        unset($_SERVER['HTTP_REFERER']);
        try {
            redirectBack();
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            // no referer defaults to '/', which redirect() normalizes/prefixes
            self::assertSame('/', $e->url);
        }
    }

    public function testCspNonceReadsGlobal(): void
    {
        $GLOBALS['turtle_csp_nonce'] = 'abc123';
        self::assertSame('abc123', csp_nonce());
        unset($GLOBALS['turtle_csp_nonce']);
        self::assertSame('', csp_nonce());
    }

    public function testBackupArchiveValidation(): void
    {
        $path = sys_get_temp_dir() . '/turtle-backup-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('database.sql', '-- schema');
        $zip->addFromString('uploads/test.txt', 'ok');
        $zip->close();

        $zip = new \ZipArchive();
        $zip->open($path);
        self::assertFalse(backup_archive_contains_env($zip));
        self::assertNull(backup_archive_validate($zip));
        $zip->close();

        $path2 = sys_get_temp_dir() . '/turtle-backup-env-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($path2, \ZipArchive::CREATE);
        $zip->addFromString('database.sql', '-- schema');
        $zip->addFromString('.env', 'SECRET=1');
        $zip->close();

        $zip = new \ZipArchive();
        $zip->open($path2);
        self::assertTrue(backup_archive_contains_env($zip));
        $err = backup_archive_validate($zip);
        self::assertIsString($err);
        $zip->close();

        $path3 = sys_get_temp_dir() . '/turtle-backup-bad-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($path3, \ZipArchive::CREATE);
        $zip->addFromString('uploads/ok.txt', 'ok');
        $zip->close();
        $zip = new \ZipArchive();
        $zip->open($path3);
        $err = backup_archive_validate($zip);
        self::assertIsString($err); // missing database.sql
        $zip->close();

        @unlink($path);
        @unlink($path2);
        @unlink($path3);
    }

    public function testBackupRestoreTargetIsSafe(): void
    {
        $base = sys_get_temp_dir() . '/turtle-safe-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);
        try {
            self::assertTrue(backup_restore_target_is_safe($base, 'uploads/a.txt'));
            self::assertFalse(backup_restore_target_is_safe($base, '../evil.txt'));
            self::assertFalse(backup_restore_target_is_safe($base, '/abs.txt'));
            self::assertFalse(backup_restore_target_is_safe($base, ''));
        } finally {
            @rmdir($base);
        }
    }
}
