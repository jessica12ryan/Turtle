<?php

namespace Tests\Unit;

use App\Core\Logger;
use Tests\TestCase;

final class LoggerTest extends TestCase
{
    private string $tmpLog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetLevel();
        $this->tmpLog = sys_get_temp_dir() . '/turtle-logger-' . bin2hex(random_bytes(4)) . '.log';
    }

    protected function tearDown(): void
    {
        $this->resetLevel();
        if (is_file($this->tmpLog)) {
            @unlink($this->tmpLog);
        }
        parent::tearDown();
    }

    private function resetLevel(?string $level = null): void
    {
        $ref = new \ReflectionProperty(Logger::class, 'level');
        $ref->setValue(null, $level);
    }

    private function setLevel(string $level): void
    {
        $this->resetLevel($level);
    }

    public function testSeverityMappingDoesNotUseDeprecatedConstants(): void
    {
        $deprecations = [];
        set_error_handler(function (int $errno, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;
            return true;
        }, E_DEPRECATED);

        try {
            self::assertSame('debug', Logger::levelForPhpSeverity(E_DEPRECATED));
            self::assertSame('error', Logger::levelForPhpSeverity(E_ERROR));
            Logger::errorReporting();
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $deprecations, 'referencing removed constants must not emit deprecations');
    }

    public function testLevelForPhpSeverityMapsAllGroups(): void
    {
        self::assertSame('error', Logger::levelForPhpSeverity(E_PARSE));
        self::assertSame('error', Logger::levelForPhpSeverity(E_CORE_ERROR));
        self::assertSame('error', Logger::levelForPhpSeverity(E_COMPILE_ERROR));
        self::assertSame('error', Logger::levelForPhpSeverity(E_USER_ERROR));
        self::assertSame('error', Logger::levelForPhpSeverity(E_RECOVERABLE_ERROR));
        self::assertSame('warning', Logger::levelForPhpSeverity(E_WARNING));
        self::assertSame('warning', Logger::levelForPhpSeverity(E_CORE_WARNING));
        self::assertSame('warning', Logger::levelForPhpSeverity(E_COMPILE_WARNING));
        self::assertSame('warning', Logger::levelForPhpSeverity(E_USER_WARNING));
        self::assertSame('notice', Logger::levelForPhpSeverity(E_NOTICE));
        self::assertSame('notice', Logger::levelForPhpSeverity(E_USER_NOTICE));
        self::assertSame('debug', Logger::levelForPhpSeverity(E_USER_DEPRECATED));
        self::assertSame('error', Logger::levelForPhpSeverity(0));
    }

    public function testEnabledRespectsConfiguredLevel(): void
    {
        $this->setLevel('warning');
        self::assertFalse(Logger::enabled('debug'));
        self::assertFalse(Logger::enabled('info'));
        self::assertFalse(Logger::enabled('notice'));
        self::assertTrue(Logger::enabled('warning'));
        self::assertTrue(Logger::enabled('error'));
    }

    public function testEnabledTreatsUnknownWantedLevelAsError(): void
    {
        $this->setLevel('error');
        self::assertTrue(Logger::enabled('bogus'));
        $this->setLevel('debug');
        self::assertTrue(Logger::enabled('bogus'));
    }

    public function testLogWritesWhenEnabledAndSkipsWhenDisabled(): void
    {
        $old = ini_get('error_log');
        ini_set('error_log', $this->tmpLog);
        try {
            $this->setLevel('error');
            Logger::warning('should-not-appear');
            Logger::error('should-appear');
        } finally {
            ini_set('error_log', (string) $old);
        }

        $contents = is_file($this->tmpLog) ? (string) file_get_contents($this->tmpLog) : '';
        self::assertStringNotContainsString('should-not-appear', $contents);
        self::assertStringContainsString('[ERROR] should-appear', $contents);
    }

    public function testConvenienceMethodsLogAtExpectedLevels(): void
    {
        $old = ini_get('error_log');
        ini_set('error_log', $this->tmpLog);
        try {
            $this->setLevel('debug');
            Logger::debug('d');
            Logger::info('i');
            Logger::notice('n');
            Logger::warning('w');
            Logger::error('e');
        } finally {
            ini_set('error_log', (string) $old);
        }

        $contents = (string) file_get_contents($this->tmpLog);
        self::assertStringContainsString('[DEBUG] d', $contents);
        self::assertStringContainsString('[INFO] i', $contents);
        self::assertStringContainsString('[NOTICE] n', $contents);
        self::assertStringContainsString('[WARNING] w', $contents);
        self::assertStringContainsString('[ERROR] e', $contents);
    }

    public function testErrorReportingMatchesConfiguredLevel(): void
    {
        $this->setLevel('debug');
        self::assertSame(E_ALL, Logger::errorReporting());

        $this->setLevel('info');
        self::assertSame(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED, Logger::errorReporting());

        $this->setLevel('notice');
        self::assertSame(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED, Logger::errorReporting());

        $this->setLevel('warning');
        self::assertSame(
            E_ERROR | E_WARNING | E_PARSE | E_CORE_ERROR | E_CORE_WARNING
                | E_COMPILE_ERROR | E_COMPILE_WARNING | E_USER_ERROR | E_USER_WARNING
                | E_RECOVERABLE_ERROR,
            Logger::errorReporting()
        );

        $this->setLevel('error');
        self::assertSame(
            E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR,
            Logger::errorReporting()
        );
    }

    public function testApplySetsErrorReportingAndDisablesDisplay(): void
    {
        $oldReporting = error_reporting();
        $oldDisplay = ini_get('display_errors');
        $oldLogErrors = ini_get('log_errors');
        try {
            $this->setLevel('warning');
            ini_set('display_errors', '1');
            Logger::apply();
            self::assertSame(Logger::errorReporting(), error_reporting());
            self::assertSame('0', ini_get('display_errors'));
            self::assertSame('1', ini_get('log_errors'));
        } finally {
            error_reporting($oldReporting);
            ini_set('display_errors', (string) $oldDisplay);
            ini_set('log_errors', (string) $oldLogErrors);
        }
    }

    public function testLevelFallsBackToDebugWhenDatabaseUnavailable(): void
    {
        $this->resetLevel(null);
        // No DB configured in unit test context; Database::fetch will throw.
        self::assertSame('debug', Logger::level());
    }
}
