<?php

namespace Tests\Unit;

use Tests\TestCase;

final class FunctionsCoverageBoost2Test extends TestCase
{
    public function testCspNonceAndAssetBasePath(): void
    {
        $GLOBALS['turtle_csp_nonce'] = 'abc123';
        self::assertSame('abc123', csp_nonce());
        unset($GLOBALS['turtle_csp_nonce']);
        self::assertSame('', csp_nonce());

        $root = base_path();
        self::assertDirectoryExists($root);
        self::assertStringEndsWith('www', str_replace('\\', '/', base_path('www')));
        self::assertStringContainsString('assets/x.css', asset('assets/x.css'));
    }

    public function testSafeOldInputAndErrorFlash(): void
    {
        $in = ['name' => 'A', 'password' => 'secret', 'new_password_confirmation' => 'x', 'api_key' => 'k'];
        $out = safe_old_input($in);
        self::assertSame(['name' => 'A'], $out);

        $_SESSION['_errors'] = ['name' => 'Required'];
        self::assertSame('Required', error('name'));
        self::assertSame('', error('missing'));

        $_SESSION['_flash'] = ['ok' => 'Yes'];
        self::assertSame('Yes', flash('ok'));
        self::assertNull(flash('ok'));
        flash('msg', 'Hi');
        self::assertSame('Hi', $_SESSION['_flash']['msg'] ?? null);
    }

    public function testCsrfAndVerify(): void
    {
        unset($_SESSION['_csrf_token']);
        $t1 = csrf_token();
        self::assertSame($t1, csrf_token());
        self::assertTrue(verify_csrf($t1));
        self::assertFalse(verify_csrf('wrong'));
        self::assertFalse(verify_csrf(''));
    }

    public function testAuthRateLimitClearDoesNotThrow(): void
    {
        // auth_rate_limit may be DB-backed; just ensure clear doesn't throw on unknown key.
        $key = 'test-' . bin2hex(random_bytes(4));
        auth_rate_limit_clear($key);
        self::addToAssertionCount(1);
    }

    public function testRedirectThrowsInTests(): void
    {
        $this->expectException(\Tests\RedirectException::class);
        redirect('/home');
    }

    public function testRedirectBackThrowsInTests(): void
    {
        $_SERVER['HTTP_REFERER'] = '/settings?tab=mail';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $this->expectException(\Tests\RedirectException::class);
        redirectBack();
    }

    public function testLoadEnvFile(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'env-');
        self::assertIsString($tmp);
        file_put_contents($tmp, "# comment\nFOO=bar\nBAZ=\"quoted\"\nSPACED = hello\nINVALID\n");
        $beforeFoo = getenv('FOO');
        loadEnvFile($tmp);
        self::assertSame('bar', getenv('FOO'));
        self::assertSame('quoted', getenv('BAZ'));
        self::assertSame('hello', getenv('SPACED'));
        // cleanup
        if ($beforeFoo === false) {
            putenv('FOO');
            unset($_ENV['FOO'], $_SERVER['FOO']);
        }
        putenv('BAZ');
        unset($_ENV['BAZ'], $_SERVER['BAZ']);
        putenv('SPACED');
        unset($_ENV['SPACED'], $_SERVER['SPACED']);
        @unlink($tmp);
    }

    public function testBackupArchiveContainsEnv(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zip-');
        self::assertIsString($tmp);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp, \ZipArchive::OVERWRITE));
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->close();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp));
        self::assertFalse(backup_archive_contains_env($zip));
        $zip->close();

        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp, \ZipArchive::OVERWRITE));
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->addFromString('.env', 'X=1');
        $zip->close();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp));
        self::assertTrue(backup_archive_contains_env($zip));
        $zip->close();
        @unlink($tmp);
    }

    public function testHttpParseResponseHeaders(): void
    {
        $out = httpParseResponseHeaders(["HTTP/1.1 200 OK\r\n", "Date: Wed, 21 Oct 2015 07:28:00 GMT\r\n", "Location: https://x.test/a\r\n"]);
        self::assertSame(200, $out[0]);
        self::assertSame('https://x.test/a', $out[1]);

        $out2 = httpParseResponseHeaders([]);
        self::assertSame(0, $out2[0]);
        self::assertSame('', $out2[1]);
    }

    public function testMorePureHelpers(): void
    {
        self::assertSame('ab.txt', sanitize_filename('../a/b.txt'));
        self::assertSame('file.txt', sanitize_filename('file.txt'));
        $name = sanitize_filename(str_repeat('x', 300) . '.txt');
        self::assertLessThanOrEqual(255, strlen($name));

        $prop = ['ad_description' => 'Hi {{name}} {{missing}}', 'name' => 'Pines'];
        $out = render_ad_description($prop);
        self::assertStringContainsString('Hi Pines', $out);
        self::assertStringNotContainsString('{{name}}', $out);
    }
}
