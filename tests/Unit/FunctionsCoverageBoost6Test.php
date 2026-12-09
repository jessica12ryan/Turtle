<?php

namespace Tests\Unit;

use Tests\TestCase;

class FunctionsCoverageBoost6Test extends TestCase
{
    public function testTenantNeverPermissionsContainsExpectedKeys(): void
    {
        $perms = tenantNeverPermissions();
        $this->assertContains('properties.create', $perms);
        $this->assertContains('tickets.internal_comment', $perms);
        $this->assertContains('guest_chats.delete', $perms);
        $this->assertNotContains('home.access', $perms);
        $this->assertNotContains('tickets.create', $perms);
    }

    public function testSanitizeFilenameStripsUnsafeCharacters(): void
    {
        $this->assertSame('file.txt', sanitize_filename("../fi\0le\t.txt"));
        $this->assertSame('abc', sanitize_filename('a:b/c'));
        $this->assertSame('', sanitize_filename(".."));
    }

    public function testResolveSecurePathAcceptsChildAndRejectsEscape(): void
    {
        $base = sys_get_temp_dir() . '/turtle-test-' . uniqid();
        mkdir($base . '/sub', 0777, true);
        $file = $base . '/sub/file.txt';
        file_put_contents($file, 'ok');

        $this->assertSame(realpath($file), resolve_secure_path($file, $base));
        $this->assertNull(resolve_secure_path($base . '/../etc/passwd', $base));

        unlink($file);
        rmdir($base . '/sub');
        rmdir($base);
    }

    public function testSafeRefererPath(): void
    {
        $this->assertSame('/tickets?x=1', safe_referer_path('https://example.com/tickets?x=1', 'example.com', ''));
        $this->assertSame('/home', safe_referer_path('https://example.com/turtle/home', 'example.com', '/turtle'));
        $this->assertSame('/', safe_referer_path('https://evil.com/home', 'example.com', ''));
        $this->assertSame('/', safe_referer_path('not a url', 'example.com', ''));
    }

    public function testHasAvailableUpdate(): void
    {
        $this->assertTrue(has_available_update(['update_available' => '1']));
        $this->assertFalse(has_available_update(['update_available' => '0']));
        $this->assertFalse(has_available_update([]));
    }

    public function testIngressPrefixAndBaseHelpers(): void
    {
        // ingress_prefix() is statically cached; assert stable behavior.
        $prefix = ingress_prefix();
        $this->assertSame($prefix, base_url());
        $this->assertSame($prefix . '/assets/app.js', asset('/assets/app.js'));
        $this->assertStringStartsWith('/', base_path('www'));
    }

    public function testSanitizeRedirectUrl(): void
    {
        $prefix = base_url();
        $this->assertSame($prefix . '/home', sanitize_redirect_url('/home'));
        $this->assertSame($prefix . '/', sanitize_redirect_url('https://evil.com/home'));
        $this->assertSame($prefix . '/', sanitize_redirect_url('//evil.com'));
        $this->assertSame($prefix . '', sanitize_redirect_url(''));
    }

    public function testIsHeicMimeAndImageUploadMimes(): void
    {
        $this->assertTrue(is_heic_mime('image/heic'));
        $this->assertTrue(is_heic_mime('IMAGE/HEIF'));
        $this->assertFalse(is_heic_mime('image/jpeg'));
        $mimes = image_upload_mimes();
        $this->assertSame('jpg', $mimes['image/jpeg']);
        $this->assertArrayHasKey('image/heic', $mimes);
    }

    public function testCsrfTokenAndVerify(): void
    {
        $token = csrf_token();
        $this->assertNotSame('', $token);
        $this->assertTrue(verify_csrf($token));
        $this->assertFalse(verify_csrf('wrong'));
        $this->assertSame($token, csrf_token());
    }

    public function testAuthRateLimitAndClear(): void
    {
        $prev = getenv('TURTLE_E2E_NO_RATE_LIMIT');
        putenv('TURTLE_E2E_NO_RATE_LIMIT=1');
        $key = 'test-' . uniqid();
        $this->assertTrue(auth_rate_limit($key, 1, 60));
        $this->assertTrue(auth_rate_limit($key, 1, 60));
        auth_rate_limit_clear($key);
        if ($prev === false) {
            putenv('TURTLE_E2E_NO_RATE_LIMIT');
        } else {
            putenv('TURTLE_E2E_NO_RATE_LIMIT=' . $prev);
        }
    }

    public function testOldInputHelpers(): void
    {
        $_SESSION['_old'] = ['name' => 'Alice', 'note' => "line1\r\nline2"];
        $this->assertSame('Alice', old('name'));
        $this->assertSame('default', old('missing', 'default'));
        $this->assertSame("line1\r\nline2", old_raw_text('note'));
        $this->assertSame('', old_raw_text('missing'));
        $this->assertSame(['a' => 1], safe_old_input(['a' => 1, 'password' => 'secret']));
        $this->assertSame([], safe_old_input([]));
    }

    public function testDnrNameHelpers(): void
    {
        $norm = dnr_normalize_person_name('  John   Smith ');
        $this->assertSame('john smith', $norm['norm']);
        $this->assertSame(['john', 'smith'], $norm['tokens']);
        $this->assertSame('exact', dnr_name_match_severity('John Smith', 'john smith'));
        $this->assertSame('exact', dnr_name_match_severity('John Smith', 'Smith John'));
        $this->assertSame('partial', dnr_name_match_severity('John Michael Smith', 'John Smith'));
        $this->assertNull(dnr_name_match_severity('John Smith', 'Jane Doe'));
        $this->assertNull(dnr_name_match_severity('J Smith', 'John Smith')); // single-token side
    }

    public function testPreventiveMaintenanceIntervalOptions(): void
    {
        $options = preventiveMaintenanceIntervalOptions();
        $this->assertArrayHasKey('monthly', $options);
        $this->assertArrayHasKey('annually', $options);
        $this->assertCount(6, $options);
    }

    public function testRenderAdDescription(): void
    {
        $property = [
            'name' => 'Unit 1',
            'address' => '1 Main St',
            'city' => 'Toronto',
            'province' => 'ON',
            'rent_amount' => 1200,
            'heating_type' => 'Gas',
            'security_deposit' => 600,
            'ad_description' => "Rent {{name}} at {{address}}\nCity {{city}} {{province}} for \${{rent}} ({{heating}}) deposit {{deposit}}",
        ];
        $out = render_ad_description($property);
        $this->assertStringContainsString('Unit 1', $out);
        $this->assertStringContainsString('1,200.00', $out);
        $this->assertStringContainsString('Gas', $out);
        $this->assertStringContainsString('<br', $out);
        $this->assertSame('', render_ad_description(['ad_description' => '']));
    }

    public function testBasePath(): void
    {
        $this->assertDirectoryExists(base_path('www'));
        $this->assertFileExists(base_path('www/functions.php'));
    }

    public function testPrivateAndPublicIpHelpers(): void
    {
        $this->assertTrue(isPrivateIpv4('127.0.0.1'));
        $this->assertTrue(isPrivateIpv4('10.0.0.5'));
        $this->assertTrue(isPrivateIpv4('192.168.1.1'));
        $this->assertFalse(isPrivateIpv4('8.8.8.8'));
        $this->assertTrue(isPrivateIpv4('not-an-ip'));

        $this->assertFalse(isPublicIpv6('::1'));
        $this->assertFalse(isPublicIpv6('fc00::1'));
        $this->assertFalse(isPublicIpv6('fe80::1'));
        $this->assertTrue(isPublicIpv6('2001:4860:4860::8888'));
        $this->assertFalse(isPublicIpv6('bad'));
    }

    public function testSiteUrlFallsBackWithoutDb(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['HTTP_HOST'] = 'example.test';
        $url = site_url();
        $this->assertStringContainsString('example.test', $url);
    }
}
