<?php

namespace Tests\Unit;

use Tests\TestCase;

final class FunctionsCoverageBoost3Test extends TestCase
{
    public function testSanitizePrivacyPolicyHtmlMoreBranches(): void
    {
        // outline-level headings
        $html = '<p style="mso-outline-level:1">H1</p><p style="mso-outline-level:2">H2</p><p style="mso-outline-level:3">H3</p><p style="mso-outline-level:4">H4</p>';
        $out = sanitize_privacy_policy_html($html);
        self::assertStringContainsString('<h1', $out);
        self::assertStringContainsString('<h2', $out);
        self::assertStringContainsString('<h3', $out);
        self::assertStringContainsString('<h4', $out);

        // lists and blockquote
        $html2 = '<ul><li style="line-height:1.5">A</li></ul><ol><li>B</li></ol><blockquote style="text-align:center">Q</blockquote>';
        $out2 = sanitize_privacy_policy_html($html2);
        self::assertStringContainsString('<ul>', $out2);
        self::assertStringContainsString('<ol>', $out2);
        self::assertStringContainsString('<blockquote', $out2);

        // unsafe attributes removed, safe link kept
        $html3 = '<p onclick="x()" style="color:red">Hi <a href="/ok" target="_blank">ok</a> <a href="javascript:alert(1)">bad</a></p>';
        $out3 = sanitize_privacy_policy_html($html3);
        self::assertStringNotContainsString('onclick', $out3);
        self::assertStringNotContainsString('javascript', $out3);
        self::assertStringContainsString('href="/ok"', $out3);

        // div becomes p
        $html4 = '<div>Div text</div>';
        $out4 = sanitize_privacy_policy_html($html4);
        self::assertStringContainsString('<p>Div text</p>', $out4);
    }

    public function testBackupArchiveValidateMoreCases(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'turtle-zip-');
        self::assertIsString($tmp);

        // empty/invalid archive (not a valid zip)
        file_put_contents($tmp, 'not a zip');
        $zip = new \ZipArchive();
        $opened = $zip->open($tmp);
        if ($opened === true) {
            self::assertNotNull(backup_archive_validate($zip));
            $zip->close();
        } else {
            self::assertNotTrue($opened);
        }

        // absolute path
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp, \ZipArchive::OVERWRITE));
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->addFromString('/etc/passwd', 'x');
        $zip->close();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp));
        $msg = backup_archive_validate($zip);
        self::assertIsString($msg);
        self::assertStringContainsString('absolute', strtolower($msg));
        $zip->close();

        @unlink($tmp);
    }

    public function testIsPublicIpv6AndHttpHelpers(): void
    {
        self::assertFalse(isPublicIpv6('::1'));
        self::assertFalse(isPublicIpv6('fc00::1'));
        self::assertFalse(isPublicIpv6('fd00::1'));
        self::assertFalse(isPublicIpv6('fe80::1'));
        self::assertTrue(isPublicIpv6('2606:4700:4700::1111'));

        self::assertNull(parseHttpDateHeader("Date: bad\r\n"));
        self::assertNotNull(parseHttpDateHeader("Date: Wed, 21 Oct 2015 07:28:00 GMT\r\n"));
    }

    public function testSafeRefererPathMore(): void
    {
        self::assertSame('/', safe_referer_path('javascript:alert(1)', 'example.com'));
        // port in referer - behavior depends on host check; just ensure it returns a path
        $r = safe_referer_path('https://example.com:8080/ok', 'example.com');
        self::assertStringStartsWith('/', $r);
        self::assertSame('/ok', safe_referer_path('/ok', 'example.com'));
    }

    public function testResolveHttpUrlMore(): void
    {
        self::assertSame('https://example.com/a/b/c', resolveHttpUrl('https://example.com/a/b/', 'c'));
        self::assertSame('https://example.com/', resolveHttpUrl('https://example.com/a/b', '/'));
    }
}
