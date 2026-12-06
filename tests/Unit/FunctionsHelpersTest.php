<?php

namespace Tests\Unit;

use Tests\TestCase;

final class FunctionsHelpersTest extends TestCase
{
    public function testFlashStoresAndConsumesMessage(): void
    {
        self::assertNull(flash('notice'));
        flash('notice', 'Saved');
        self::assertSame('Saved', flash('notice'));
        self::assertNull(flash('notice'));
    }

    public function testErrorReadsSessionErrors(): void
    {
        $_SESSION['_errors'] = ['name' => 'Required'];
        self::assertSame('Required', error('name'));
        self::assertSame('', error('missing'));
    }

    public function testOldReturnsDefaultAndEscapesValue(): void
    {
        $_SESSION['_old'] = ['name' => '<Alice>'];
        self::assertSame('&lt;Alice&gt;', old('name'));
        self::assertSame('fallback', old('missing', 'fallback'));
        self::assertSame('', old('missing'));
    }

    public function testSafeOldInputRemovesSensitiveKeys(): void
    {
        $out = safe_old_input([
            'name' => 'A',
            'password' => 'secret',
            'password_confirmation' => 'secret',
            'current_password' => 'x',
            'new_password' => 'y',
            'new_password_confirmation' => 'y',
            'mail_password' => 'm',
            'smtp_password' => 's',
            'api_key' => 'k',
            'secret' => 'z',
            'email' => 'a@example.com',
        ]);

        self::assertSame(['name' => 'A', 'email' => 'a@example.com'], $out);
    }

    public function testCsrfTokenAndVerify(): void
    {
        unset($_SESSION['_csrf_token']);
        $token = csrf_token();
        self::assertNotSame('', $token);
        self::assertSame($token, csrf_token());
        self::assertTrue(verify_csrf($token));
        self::assertFalse(verify_csrf('wrong'));
        self::assertFalse(verify_csrf(''));
    }

    public function testVerifyCsrfRejectsEmptySessionToken(): void
    {
        $_SESSION['_csrf_token'] = '';
        self::assertFalse(verify_csrf(''));
    }

    public function testSanitizeRedirectUrlBlocksExternalAndNormalizes(): void
    {
        self::assertSame(base_url() . '/home', sanitize_redirect_url('/home'));
        self::assertSame('/', sanitize_redirect_url('https://evil.com'));
        self::assertSame('/', sanitize_redirect_url('//evil.com'));
        self::assertSame('/', sanitize_redirect_url("/\\evil.com"));
        self::assertSame(base_url() . '/path', sanitize_redirect_url(" /\npath "));
    }

    public function testSafeRefererPath(): void
    {
        self::assertSame('/', safe_referer_path('', 'example.com'));
        self::assertSame('/', safe_referer_path('https://evil.com/foo', 'example.com'));
        self::assertSame('/foo?x=1', safe_referer_path('https://example.com/foo?x=1', 'example.com'));
        self::assertSame('/foo', safe_referer_path('https://example.com/base/foo', 'example.com', '/base'));
        self::assertSame('/', safe_referer_path('javascript:alert(1)', 'example.com'));
        self::assertSame('/', safe_referer_path('//evil.com', 'example.com'));
    }

    public function testLoadEnvFileSetsValues(): void
    {
        $path = sys_get_temp_dir() . '/turtle-env-' . bin2hex(random_bytes(4)) . '.env';
        file_put_contents($path, "# comment\nFOO=bar\nQUOTED=\"hello\"\nSINGLE='world'\nINVALID\n");
        try {
            loadEnvFile($path);
            self::assertSame('bar', $_ENV['FOO'] ?? null);
            self::assertSame('hello', $_ENV['QUOTED'] ?? null);
            self::assertSame('world', $_ENV['SINGLE'] ?? null);
        } finally {
            @unlink($path);
        }
    }

    public function testLoadEnvFileMissingIsNoop(): void
    {
        $before = $_ENV;
        loadEnvFile('/tmp/no-such-turtle-env-file.env');
        self::assertSame($before, $_ENV);
    }
}
