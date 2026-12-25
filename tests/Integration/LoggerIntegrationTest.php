<?php

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Logger;

final class LoggerIntegrationTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        $ref = new \ReflectionProperty(Logger::class, 'level');
        $ref->setValue(null, null);
        parent::tearDown();
    }

    public function testLevelReadsFromDatabase(): void
    {
        $ref = new \ReflectionProperty(Logger::class, 'level');
        $ref->setValue(null, null);

        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('log_level','warning') ON DUPLICATE KEY UPDATE `value`='warning'");
        self::assertSame('warning', Logger::level());
    }
}
