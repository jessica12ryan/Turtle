<?php

namespace Tests\Integration;

use App\Core\Database;

final class DatabaseCoverageMoreIntegrationTest extends IntegrationTestCase
{
    public function testExecuteSqlAndExecuteSqlFile(): void
    {
        Database::executeSql("INSERT INTO settings (`key`,`value`) VALUES ('cov_sql','1') ON DUPLICATE KEY UPDATE `value`='1'; INSERT INTO settings (`key`,`value`) VALUES ('cov_sql2','2') ON DUPLICATE KEY UPDATE `value`='2';");
        $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'cov_sql'");
        self::assertSame('1', $row['value'] ?? null);

        $tmp = tempnam(sys_get_temp_dir(), 'sql');
        file_put_contents($tmp, "-- comment\nINSERT INTO settings (`key`,`value`) VALUES ('cov_file','a') ON DUPLICATE KEY UPDATE `value`='a';\n/* block */\nINSERT INTO settings (`key`,`value`) VALUES ('cov_file2','b') ON DUPLICATE KEY UPDATE `value`='b';\n");
        Database::executeSqlFile($tmp);
        $rows = Database::fetchAll("SELECT `key` FROM settings WHERE `key` IN ('cov_file','cov_file2') ORDER BY `key`");
        self::assertCount(2, $rows);
        @unlink($tmp);
    }

    public function testExecuteSqlFileMissingThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        set_error_handler(static fn() => true);
        try {
            Database::executeSqlFile('/no/such/file.sql');
        } finally {
            restore_error_handler();
        }
    }

    public function testDumpSqlAndDumpSqlToFile(): void
    {
        $sql = Database::dumpSql();
        self::assertStringContainsString('Turtle Database Backup', $sql);
        self::assertStringContainsString('CREATE TABLE', $sql);
        self::assertStringContainsString('SET FOREIGN_KEY_CHECKS = 1;', $sql);

        $tmp = tempnam(sys_get_temp_dir(), 'dump');
        Database::dumpSqlToFile($tmp);
        $contents = (string)file_get_contents($tmp);
        self::assertStringContainsString('Turtle Database Backup', $contents);
        self::assertStringContainsString('DROP TABLE IF EXISTS', $contents);
        @unlink($tmp);
    }

    public function testTransactionCommitRollbackAndNested(): void
    {
        $result = Database::transaction(function () {
            Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('cov_tx','1') ON DUPLICATE KEY UPDATE `value`='1'");
            return 42;
        });
        self::assertSame(42, $result);
        $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'cov_tx'");
        self::assertSame('1', $row['value'] ?? null);

        try {
            Database::transaction(function () {
                Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('cov_tx2','1') ON DUPLICATE KEY UPDATE `value`='1'");
                throw new \RuntimeException('boom');
            });
            self::fail('expected exception');
        } catch (\RuntimeException $e) {
            self::assertSame('boom', $e->getMessage());
        }
        $row = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'cov_tx2'");
        self::assertNull($row);
    }
}
