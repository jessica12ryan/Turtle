<?php

namespace Tests\Unit;

use App\Controllers\UpdateController;
use Tests\TestCase;

final class UpdateCheckTest extends TestCase
{
    public function testMissingTimestampIsStale(): void
    {
        self::assertTrue(UpdateController::shouldCheckUpdates('', time()));
    }

    public function testRecentTimestampIsNotStale(): void
    {
        $now = (int)strtotime('2026-01-01 12:00:00 UTC');
        self::assertFalse(UpdateController::shouldCheckUpdates('2026-01-01 11:30:00', $now));
    }

    public function testOldTimestampIsStale(): void
    {
        $now = (int)strtotime('2026-01-01 12:00:00 UTC');
        self::assertTrue(UpdateController::shouldCheckUpdates('2026-01-01 05:00:00', $now));
    }

    public function testMalformedTimestampIsStale(): void
    {
        self::assertTrue(UpdateController::shouldCheckUpdates('not-a-date', time()));
    }

    public function testSafeBranchAllowsExpectedNames(): void
    {
        self::assertSame('master', UpdateController::safeBranch('master'));
        self::assertSame('feature/foo', UpdateController::safeBranch('feature/foo'));
        self::assertSame('release-1.2.3', UpdateController::safeBranch('release-1.2.3'));
    }

    public function testSafeBranchRejectsMaliciousNames(): void
    {
        self::assertSame('master', UpdateController::safeBranch('master; rm -rf /'));
        self::assertSame('master', UpdateController::safeBranch('foo$(whoami)'));
        self::assertSame('master', UpdateController::safeBranch('../evil'));
        self::assertSame('master', UpdateController::safeBranch(''));
    }

    public function testQuotedOriginRefEscapesBranch(): void
    {
        $ref = UpdateController::quotedOriginRef('feature/foo');
        self::assertSame(escapeshellarg('origin/feature/foo'), $ref);
        $malicious = UpdateController::quotedOriginRef('master; rm -rf /');
        self::assertSame(escapeshellarg('origin/master'), $malicious);
    }
}
