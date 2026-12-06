<?php

namespace Tests\Unit;

use Tests\TestCase;

final class FunctionsMoreHelpersTest extends TestCase
{
    public function testSanitizeFilename(): void
    {
        self::assertSame('file.txt', sanitize_filename('file.txt'));
        // strips quotes/slashes/control chars/.. but keeps spaces and other chars
        self::assertSame('file name!.txt', sanitize_filename("file name!.txt"));
        self::assertSame('secret', sanitize_filename('..secret'));
        $long = str_repeat('a', 300);
        $out = sanitize_filename($long);
        self::assertLessThanOrEqual(255, strlen($out));
    }

    public function testResolveSecurePath(): void
    {
        $base = sys_get_temp_dir() . '/turtle-secure-' . bin2hex(random_bytes(4));
        mkdir($base . '/sub', 0777, true);
        $file = $base . '/sub/a.txt';
        file_put_contents($file, 'x');
        try {
            // resolve_secure_path expects app-relative or absolute path
            $resolved = resolve_secure_path($file, $base);
            self::assertNotNull($resolved);
            self::assertStringEndsWith('/sub/a.txt', str_replace('\\', '/', (string) $resolved));

            self::assertNull(resolve_secure_path($base . '/sub/../nope.txt', $base));
            self::assertNull(resolve_secure_path($base . '/sub/missing.txt', $base));
        } finally {
            @unlink($file);
            @rmdir($base . '/sub');
            @rmdir($base);
        }
    }

    public function testImageHelpers(): void
    {
        $mimes = image_upload_mimes();
        self::assertSame('jpg', $mimes['image/jpeg'] ?? null);
        self::assertSame('png', $mimes['image/png'] ?? null);
        self::assertTrue(is_heic_mime('image/heic'));
        self::assertTrue(is_heic_mime('image/heif'));
        self::assertFalse(is_heic_mime('image/jpeg'));
    }

    public function testOldRawHelpers(): void
    {
        $_SESSION['_old'] = ['arr' => ['a', 'b'], 'name' => 'Bob'];
        self::assertSame(['a', 'b'], old_raw('arr'));
        self::assertSame('Bob', old_raw_text('name'));
        self::assertSame('def', old_raw_text('missing', 'def'));
        $_SESSION['_old'] = ['arr' => ['a']];
        // non-scalar returns default
        self::assertSame('def', old_raw_text('arr', 'def'));
    }

    public function testIngressPrefixAndBaseUrl(): void
    {
        $prefix = ingress_prefix();
        self::assertSame($prefix, base_url());
        self::assertStringStartsWith('/', $prefix . '/');
    }

    public function testBasePathAndAsset(): void
    {
        $root = base_path();
        self::assertDirectoryExists($root);
        self::assertStringEndsWith('/www', str_replace('\\', '/', base_path('www')));
        self::assertSame(base_url() . '/assets/css/turtle.css', asset('/assets/css/turtle.css'));
    }

    public function testHasAvailableUpdate(): void
    {
        self::assertFalse(has_available_update([]));
        self::assertFalse(has_available_update(['update_available' => '0']));
        self::assertTrue(has_available_update(['update_available' => '1']));
        self::assertTrue(has_available_update(['update_available' => 1]));
    }

    public function testLanguagesAndCurrentLanguage(): void
    {
        $langs = languages();
        self::assertArrayHasKey('en', $langs);
        self::assertArrayHasKey('fr', $langs);
        self::assertContains(current_language(), array_keys($langs));
    }

    public function testSanitizeRedirectUrlMoreCases(): void
    {
        self::assertSame('', sanitize_redirect_url(''));
        self::assertSame('/', sanitize_redirect_url('http://example.com'));
        self::assertSame('/', sanitize_redirect_url('javascript:alert(1)'));
        self::assertSame(base_url() . '/foo?x=1', sanitize_redirect_url('/foo?x=1'));
    }

    public function testSafeRefererPathMoreCases(): void
    {
        self::assertSame('/relative', safe_referer_path('/relative', 'example.com'));
        self::assertSame('/', safe_referer_path('https://other.com/foo', 'example.com'));
        self::assertSame('/foo', safe_referer_path('https://example.com/foo#bar', 'example.com'));
    }

    public function testCsrfTokenFormat(): void
    {
        unset($_SESSION['_csrf_token']);
        $token = csrf_token();
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
    }
}
