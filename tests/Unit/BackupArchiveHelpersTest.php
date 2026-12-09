<?php

namespace Tests\Unit;

use Tests\TestCase;

class BackupArchiveHelpersTest extends TestCase
{
    private function makeZip(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'turtle-zip-');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return $path;
    }

    public function testBackupArchiveContainsEnv(): void
    {
        $path = $this->makeZip(['database.sql' => 'x']);
        $zip = new \ZipArchive();
        $zip->open($path);
        $this->assertFalse(backup_archive_contains_env($zip));
        $zip->close();
        @unlink($path);

        $path2 = $this->makeZip(['.env' => 'SECRET=1']);
        $zip2 = new \ZipArchive();
        $zip2->open($path2);
        $this->assertTrue(backup_archive_contains_env($zip2));
        $zip2->close();
        @unlink($path2);
    }

    public function testBackupArchiveValidateHappyPathAndFailures(): void
    {
        $path = $this->makeZip(['database.sql' => '-- ok', 'uploads/a.txt' => 'hi']);
        $zip = new \ZipArchive();
        $zip->open($path);
        $this->assertNull(backup_archive_validate($zip));
        $zip->close();
        @unlink($path);

        $bad = $this->makeZip(['uploads/a.txt' => 'hi']);
        $zip = new \ZipArchive();
        $zip->open($bad);
        $this->assertStringContainsString('database.sql', (string) backup_archive_validate($zip));
        $zip->close();
        @unlink($bad);

        $env = $this->makeZip(['database.sql' => 'x', '.env' => 'SECRET=1']);
        $zip = new \ZipArchive();
        $zip->open($env);
        $this->assertStringContainsString('.env', (string) backup_archive_validate($zip));
        $zip->close();
        @unlink($env);

        $traversal = $this->makeZip(['database.sql' => 'x', '../evil.txt' => 'x']);
        $zip = new \ZipArchive();
        $zip->open($traversal);
        $this->assertNotNull(backup_archive_validate($zip));
        $zip->close();
        @unlink($traversal);
    }

    public function testBackupRestoreTargetIsSafe(): void
    {
        $base = sys_get_temp_dir() . '/turtle-safe-' . uniqid();
        mkdir($base . '/uploads', 0777, true);
        file_put_contents($base . '/uploads/existing.txt', 'ok');

        $this->assertTrue(backup_restore_target_is_safe($base, 'uploads/existing.txt'));
        $this->assertTrue(backup_restore_target_is_safe($base, 'uploads/new.txt'));
        $this->assertFalse(backup_restore_target_is_safe($base, '../evil.txt'));
        $this->assertFalse(backup_restore_target_is_safe($base, '/abs/path.txt'));
        $this->assertFalse(backup_restore_target_is_safe($base, ''));

        unlink($base . '/uploads/existing.txt');
        rmdir($base . '/uploads');
        rmdir($base);
    }
}
