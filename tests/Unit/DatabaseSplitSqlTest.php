<?php

namespace Tests\Unit;

use App\Core\Database;
use Tests\TestCase;

class DatabaseSplitSqlTest extends TestCase
{
    public function testSplitsBasicStatements(): void
    {
        $sql = "CREATE TABLE t(id INT); INSERT INTO t VALUES (1);";
        $this->assertSame(['CREATE TABLE t(id INT)', 'INSERT INTO t VALUES (1)'], Database::splitSql($sql));
    }

    public function testIgnoresCommentsAndKeepsQuotedSemicolons(): void
    {
        $sql = "-- comment\nINSERT INTO t(v) VALUES ('a;b'); /* block;comment */\nUPDATE t SET v = \"x;y\";";
        $this->assertSame([
            "INSERT INTO t(v) VALUES ('a;b')",
            "UPDATE t SET v = \"x;y\"",
        ], Database::splitSql($sql));
    }

    public function testHandlesEscapesAndBackticks(): void
    {
        $sql = "INSERT INTO `t`(`v`) VALUES ('it\\'s'); INSERT INTO t(v) VALUES ('done')";
        $parts = Database::splitSql($sql);
        $this->assertCount(2, $parts);
        $this->assertStringContainsString("it\\'s", $parts[0]);
    }

    public function testEmptyInputReturnsNoStatements(): void
    {
        $this->assertSame([], Database::splitSql("   ;  \n-- only comment\n/* block */"));
    }
}
