<?php

namespace Tests\Unit;

use App\Core\LogReader;
use Tests\TestCase;

final class LogReaderCoverageMoreTest extends TestCase
{
    public function testReadAllSkipsDeviceFilesAndMissing(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'log');
        file_put_contents($tmp, "line1\nline2\n");
        $out = LogReader::contents([$tmp, '/dev/null', '/no/such/file.log']);
        self::assertStringContainsString('line1', $out);
        self::assertStringContainsString('line2', $out);
        @unlink($tmp);
    }

    public function testTailOnEmptyAndMissing(): void
    {
        self::assertSame([], LogReader::tail('/no/such/file.log'));
        $tmp = tempnam(sys_get_temp_dir(), 'log');
        file_put_contents($tmp, '');
        // empty file => isReadableFile false (filesize 0)
        self::assertSame([], LogReader::tail($tmp));
        @unlink($tmp);
    }
}
