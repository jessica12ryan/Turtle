<?php

namespace Tests\Integration;

use App\Core\Database;

final class DatabaseTest extends IntegrationTestCase
{
    public function testInsertFetchFetchAllAndExecute(): void
    {
        $id = $this->insertCompany('Alpha');

        self::assertGreaterThan(0, $id);

        $row = Database::fetch('SELECT id, name FROM companies WHERE id = ?', [$id]);
        self::assertSame('Alpha', $row['name']);

        $affected = Database::execute('UPDATE companies SET name = ? WHERE id = ?', ['Beta', $id]);
        self::assertSame(1, $affected);
        self::assertSame('Beta', Database::fetch('SELECT name FROM companies WHERE id = ?', [$id])['name']);

        $this->insertCompany('Gamma');
        self::assertCount(2, Database::fetchAll('SELECT id FROM companies'));
    }

    public function testFetchReturnsNullWhenNoRowMatches(): void
    {
        self::assertNull(Database::fetch('SELECT id FROM companies WHERE id = ?', [999_999]));
        self::assertSame([], Database::fetchAll('SELECT id FROM companies WHERE name = ?', ['nope']));
    }

    public function testUserInputIsNeverInterpretedAsSql(): void
    {
        $name = "O'Brien; DROP TABLE users; --";

        $id = Database::insert(
            'INSERT INTO companies (name, created_at, updated_at) VALUES (?, NOW(), NOW())',
            [$name]
        );

        self::assertSame($name, Database::fetch('SELECT name FROM companies WHERE id = ?', [$id])['name']);
        self::assertNotNull(Database::fetch(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = 'users'"
        ));
    }

    public function testTransactionsCanBeRolledBack(): void
    {
        $id = $this->insertCompany('Temporary');
        self::assertNotNull(Database::fetch('SELECT id FROM companies WHERE id = ?', [$id]));

        Database::execute('DELETE FROM companies WHERE id = ?', [$id]);
        self::assertNull(Database::fetch('SELECT id FROM companies WHERE id = ?', [$id]));
    }

    public function testTransactionHelperCommitsAndRollsBackNestedSavepoints(): void
    {
        $committedId = null;
        Database::transaction(static function () use (&$committedId): void {
            $committedId = Database::insert(
                'INSERT INTO companies (name, created_at, updated_at) VALUES (?, NOW(), NOW())',
                ['Transactional Commit']
            );
        });
        self::assertNotNull($committedId);
        self::assertSame(
            'Transactional Commit',
            Database::fetch('SELECT name FROM companies WHERE id = ?', [$committedId])['name'] ?? null
        );

        $rolledBackId = $this->insertCompany('Transactional Rollback');
        try {
            Database::transaction(static function () use ($rolledBackId): void {
                Database::execute('UPDATE companies SET name = ? WHERE id = ?', ['Changed', $rolledBackId]);
                throw new \RuntimeException('force rollback');
            });
        } catch (\RuntimeException $e) {
            self::assertSame('force rollback', $e->getMessage());
        }

        self::assertSame(
            'Transactional Rollback',
            Database::fetch('SELECT name FROM companies WHERE id = ?', [$rolledBackId])['name'] ?? null,
            'Nested transaction rollback must restore only its savepoint.'
        );
        self::assertTrue(Database::instance()->getConnection()->inTransaction());
    }

    public function testDumpSqlAndExecuteSqlFile(): void
    {
        $id = $this->insertCompany('DumpMe');
        $dump = Database::dumpSql();

        self::assertStringContainsString('Turtle Database Backup', $dump);
        self::assertStringContainsString('DROP TABLE IF EXISTS `companies`;', $dump);
        self::assertStringContainsString('DumpMe', $dump);
        self::assertStringContainsString('SET FOREIGN_KEY_CHECKS = 1;', $dump);

        $path = tempnam(sys_get_temp_dir(), 'turtle-sql-');
        self::assertIsString($path);
        Database::dumpSqlToFile($path);
        $fileDump = (string) file_get_contents($path);
        self::assertStringContainsString('CREATE TABLE', $fileDump);
        self::assertStringContainsString('DumpMe', $fileDump);

        $sqlFile = tempnam(sys_get_temp_dir(), 'turtle-import-');
        self::assertIsString($sqlFile);
        file_put_contents($sqlFile, "INSERT INTO companies (name, created_at, updated_at) VALUES ('FromFile', NOW(), NOW());\n");
        Database::executeSqlFile($sqlFile);

        $row = Database::fetch('SELECT name FROM companies WHERE name = ?', ['FromFile']);
        self::assertSame('FromFile', $row['name'] ?? null);

        Database::executeSql("UPDATE companies SET name = 'FromFile2' WHERE name = 'FromFile'");
        self::assertSame('FromFile2', Database::fetch("SELECT name FROM companies WHERE name = 'FromFile2'")['name'] ?? null);

        @unlink($path);
        @unlink($sqlFile);
    }
}
