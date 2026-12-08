<?php

namespace Tests\Unit;

use App\Core\Logger;
use App\Core\RentPeriod;
use Tests\TestCase;

final class FunctionsCoverageBoost4Test extends TestCase
{
    public function testRentPeriodHelpers(): void
    {
        $start = RentPeriod::start(2026, 2, 1);
        self::assertSame('2026-02-01', $start);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', RentPeriod::end($start, 1));
        self::assertNotSame('', RentPeriod::label($start, 1));
        self::assertSame('2026-02-01', RentPeriod::forDate('2026-02-15', 1));
        self::assertSame('2026-03-01', RentPeriod::offset($start, 1, 1));
        $starts = RentPeriod::starts('2026-01-01', '2026-03-01', 1);
        self::assertContains('2026-01-01', $starts);
    }

    public function testHttpParseResponseHeaders(): void
    {
        [$code, $loc] = httpParseResponseHeaders([
            'HTTP/1.1 302 Found',
            'Location: https://example.com/next',
        ]);
        self::assertSame(302, $code);
        self::assertSame('https://example.com/next', $loc);

        [$code2, $loc2] = httpParseResponseHeaders(['HTTP/1.1 200 OK']);
        self::assertSame(200, $code2);
        self::assertSame('', $loc2);
    }

    public function testParseHttpDateHeaderMissing(): void
    {
        self::assertNull(parseHttpDateHeader("X-Date: Wed, 21 Oct 2015 07:28:00 GMT\r\n"));
    }

    public function testIsPublicHttpsUrlRejectsUserinfoAndPorts(): void
    {
        self::assertFalse(isPublicHttpsUrl('https://user@example.com/'));
        self::assertFalse(isPublicHttpsUrl('https://example.com:444/'));
        self::assertFalse(isPublicHttpsUrl('http://example.com/'));
        self::assertFalse(isPublicHttpsUrl('https://127.0.0.1/'));
    }

    public function testSafeRefererPath(): void
    {
        self::assertSame('/', safe_referer_path('https://evil.com/x', 'example.com'));
        self::assertSame('/ok', safe_referer_path('https://example.com/ok', 'example.com'));
    }

    public function testMiscHelpers(): void
    {
        self::assertFalse(isPublicIpv6('not-an-ip'));
        self::assertFalse(isPublicIpv6('::ffff:127.0.0.1'));
    }
}
