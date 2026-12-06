<?php

namespace Tests\Unit;

use App\Core\LogReader;
use Tests\TestCase;

final class LogReaderTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/turtle-logreader-' . bin2hex(random_bytes(4));
        mkdir($this->tmp, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmp);
        parent::tearDown();
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    public function testPrimaryPathReturnsFirstRealFile(): void
    {
        $missing = $this->tmp . '/missing.log';
        $real = $this->tmp . '/real.log';
        file_put_contents($real, "hello\n");

        self::assertSame($real, LogReader::primaryPath([$missing, $real]));
    }

    public function testPrimaryPathFallsBackToFirstNonGlobCandidate(): void
    {
        self::assertSame('/nope/a.log', LogReader::primaryPath(['/nope/a.log', 'glob:/nope/*.log']));
    }

    public function testPrimaryPathReturnsEmptyWhenOnlyGlobs(): void
    {
        self::assertSame('', LogReader::primaryPath(['glob:/nope/*.log']));
    }

    public function testReadReturnsTailForReadableFilesAndDedupes(): void
    {
        $a = $this->tmp . '/a.log';
        $b = $this->tmp . '/b.log';
        file_put_contents($a, "line1\nline2\nline3\n");
        file_put_contents($b, "b1\nb2\n");

        $entries = LogReader::read([$a, $b, $a], 2);

        self::assertCount(2, $entries);
        self::assertSame($a, $entries[0]['path']);
        self::assertSame('a.log', $entries[0]['name']);
        self::assertSame(['line2', 'line3'], $entries[0]['lines']);
        self::assertSame(['b1', 'b2'], $entries[1]['lines']);
    }

    public function testReadSkipsMissingEmptyAndUnreadableCandidates(): void
    {
        $empty = $this->tmp . '/empty.log';
        $missing = $this->tmp . '/missing.log';
        file_put_contents($empty, '');

        self::assertSame([], LogReader::read([$missing, $empty]));
    }

    public function testReadExpandsGlobCandidates(): void
    {
        $one = $this->tmp . '/php-one.log';
        $two = $this->tmp . '/php-two.log';
        file_put_contents($one, "one\n");
        file_put_contents($two, "two\n");

        $entries = LogReader::read(['glob:' . $this->tmp . '/php-*.log']);
        $names = array_column($entries, 'name');
        sort($names);

        self::assertSame(['php-one.log', 'php-two.log'], $names);
    }

    public function testContentsConcatenatesAvailableLogsWithHeaders(): void
    {
        $a = $this->tmp . '/a.log';
        $b = $this->tmp . '/b.log';
        file_put_contents($a, "alpha\n");
        file_put_contents($b, "beta\n");

        $out = LogReader::contents([$a, $this->tmp . '/missing.log', $b]);

        self::assertStringContainsString("=== {$a} ===", $out);
        self::assertStringContainsString("alpha", $out);
        self::assertStringContainsString("=== {$b} ===", $out);
        self::assertStringContainsString("beta", $out);
    }

    public function testContentsReturnsEmptyStringWhenNoReadableFiles(): void
    {
        self::assertSame('', LogReader::contents([$this->tmp . '/missing.log']));
    }

    public function testTailReturnsEmptyForMissingOrEmptyFile(): void
    {
        $empty = $this->tmp . '/empty.log';
        file_put_contents($empty, '');

        self::assertSame([], LogReader::tail($this->tmp . '/missing.log'));
        self::assertSame([], LogReader::tail($empty));
    }

    public function testTailReadsLastLinesAndHandlesTrailingNewline(): void
    {
        $path = $this->tmp . '/lines.log';
        file_put_contents($path, "1\n2\n3\n4\n5\n");

        self::assertSame(['3', '4', '5'], LogReader::tail($path, 3));
        self::assertSame(['1', '2', '3', '4', '5'], LogReader::tail($path, 100));
    }

    public function testTailHandlesLargeFileAcrossChunks(): void
    {
        $path = $this->tmp . '/big.log';
        $lines = [];
        for ($i = 1; $i <= 200; $i++) {
            $lines[] = str_repeat((string) $i, 80);
        }
        file_put_contents($path, implode("\n", $lines) . "\n");

        $tail = LogReader::tail($path, 5);
        self::assertCount(5, $tail);
        self::assertSame(str_repeat('196', 80), $tail[0]);
        self::assertSame(str_repeat('200', 80), $tail[4]);
    }

    public function testCandidateListsIncludeConfiguredAndDefaultPaths(): void
    {
        $php = LogReader::phpCandidates();
        $apache = LogReader::apacheCandidates();
        $mysql = LogReader::mysqlCandidates();

        self::assertContains(base_path('storage/logs/php-error.log'), $php);
        self::assertContains(base_path('storage/logs/apache_error.log'), $apache);
        self::assertContains('/var/lib/mysql/mysql-error.log', $mysql);
        self::assertContains('glob:' . base_path('storage/logs/mysql*.log'), $mysql);
    }
}
