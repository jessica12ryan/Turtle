<?php

namespace Tests\Unit;

use Tests\TestCase;

final class FilePathSecurityTest extends TestCase
{
    private string $base;
    private string $inside;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir() . '/turtle-path-test-' . bin2hex(random_bytes(4));
        mkdir($this->base . '/sub', 0777, true);
        $this->inside = $this->base . '/sub/file.txt';
        file_put_contents($this->inside, 'ok');
    }

    protected function tearDown(): void
    {
        @unlink($this->inside);
        @unlink($this->base . '/sub/outside.txt');
        @rmdir($this->base . '/sub');
        @rmdir($this->base);
        parent::tearDown();
    }

    public function testResolvesFileInsideBase(): void
    {
        $resolved = resolve_secure_path($this->inside, $this->base);
        self::assertSame(realpath($this->inside), $resolved);
    }

    public function testRejectsTraversalOutsideBase(): void
    {
        $outside = sys_get_temp_dir() . '/turtle-outside-' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($outside, 'secret');
        try {
            self::assertNull(resolve_secure_path($outside, $this->base));
            self::assertNull(resolve_secure_path($this->base . '/sub/../../' . basename($outside), $this->base));
        } finally {
            @unlink($outside);
        }
    }

    public function testRejectsMissingFile(): void
    {
        self::assertNull(resolve_secure_path($this->base . '/sub/nope.txt', $this->base));
    }

    public function testRejectsDirectory(): void
    {
        self::assertNull(resolve_secure_path($this->base . '/sub', $this->base));
    }

    public function testRejectsMissingBase(): void
    {
        self::assertNull(resolve_secure_path($this->inside, $this->base . '/missing'));
    }
}
