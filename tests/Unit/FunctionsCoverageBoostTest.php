<?php

namespace Tests\Unit;

use Tests\TestCase;

final class FunctionsCoverageBoostTest extends TestCase
{
    public function testSanitizePrivacyPolicyHtmlConvertsWordHeadingsAndLineHeight(): void
    {
        $html = '<p class="MsoTitle" style="line-height:150%;color:red"><b><span style="font-size:28pt">Big</span></b></p>'
            . '<p style="line-height:200%">Line one</p>'
            . '<p style="line-height:95%">Line two</p>'
            . '<p style="line-height:400%">Too much</p>'
            . '<table><tr><td style="line-height:1.5">A</td></tr></table>';
        $out = sanitize_privacy_policy_html($html);
        self::assertStringContainsString('<h1 style="line-height:150%"><strong>Big</strong></h1>', $out);
        self::assertStringContainsString('<p style="line-height:200%">Line one</p>', $out);
        self::assertStringContainsString('line-height:95%', $out);
        // 400% is out of range
        self::assertStringNotContainsString('line-height:400%', $out);
        self::assertStringContainsString('<table>', $out);
        self::assertStringContainsString('<td style="line-height:1.5">A</td>', $out);
        self::assertStringNotContainsString('color:red', $out);
        self::assertStringNotContainsString('font-size', $out);
    }

    public function testSanitizePrivacyPolicyHtmlDropsDangerousAndNormalizesLinks(): void
    {
        $html = '<p>Hello<script>alert(1)</script></p>'
            . '<p><a href="javascript:alert(1)">bad</a> <a href="https://example.com" target="_blank">ok</a></p>'
            . '<iframe src="https://evil.test"></iframe>';
        $out = sanitize_privacy_policy_html($html);
        self::assertStringNotContainsString('<script', strtolower($out));
        self::assertStringNotContainsString('javascript:', strtolower($out));
        self::assertStringNotContainsString('<iframe', strtolower($out));
        self::assertStringContainsString('href="https://example.com"', $out);
        self::assertStringContainsString('rel="noopener noreferrer"', $out);
    }

    public function testSanitizePrivacyPolicyHtmlHandlesPlainTextAndEmpty(): void
    {
        self::assertSame('', sanitize_privacy_policy_html(''));
        self::assertSame('', sanitize_privacy_policy_html('   '));
        $out = sanitize_privacy_policy_html("Line 1\n\nLine 2");
        self::assertNotSame('', $out);
        self::assertStringContainsString('Line 1', $out);
        self::assertStringContainsString('Line 2', $out);
    }

    public function testSanitizePrivacyPolicyHtmlPreservesAllowedStyles(): void
    {
        $html = '<p style="text-align:center;line-height:1.5">Centered</p>'
            . '<div class="MsoHeading2" style="text-align:right">Sub</div>'
            . '<p style="line-height:24px">Px</p>';
        $out = sanitize_privacy_policy_html($html);
        self::assertStringContainsString('text-align:center', $out);
        self::assertStringContainsString('line-height:1.5', $out);
        self::assertStringContainsString('<h2', $out);
        self::assertStringContainsString('text-align:right', $out);
        self::assertStringContainsString('line-height:24px', $out);
    }

    public function testRenderPrivacyPolicyHtml(): void
    {
        self::assertSame('', render_privacy_policy_html(''));
        $plain = render_privacy_policy_html("Hello\nWorld");
        self::assertStringContainsString('Hello', $plain);
        self::assertStringContainsString('World', $plain);
        $html = render_privacy_policy_html('<p><strong>Hi</strong></p>');
        self::assertStringContainsString('<strong>Hi</strong>', $html);
    }

    public function testPrivacyPolicyLooksLikeHtml(): void
    {
        self::assertFalse(privacy_policy_looks_like_html('plain text'));
        self::assertTrue(privacy_policy_looks_like_html('<p>x</p>'));
    }

    public function testHttpsOnlyUrlMoreCases(): void
    {
        self::assertNull(httpsOnlyUrl(''));
        self::assertNull(httpsOnlyUrl('   '));
        self::assertNull(httpsOnlyUrl('ftp://example.com'));
        self::assertNull(httpsOnlyUrl('not a url'));
        self::assertNull(httpsOnlyUrl('http:///nohost'));
        self::assertSame('https://example.com/path?q=1#f', httpsOnlyUrl('http://example.com/path?q=1#f'));
        self::assertSame('https://example.com/path', httpsOnlyUrl('http://example.com:80/path'));
        self::assertSame('https://user:pass@example.com:8443/x', httpsOnlyUrl('https://user:pass@example.com:8443/x'));
        self::assertSame('https://[2001:db8::1]/x', httpsOnlyUrl('http://[2001:db8::1]/x'));
    }

    public function testPreventiveMaintenanceNextDate(): void
    {
        self::assertNull(preventiveMaintenanceNextDate('', 'monthly'));
        self::assertNull(preventiveMaintenanceNextDate('2026-01-01', ''));
        self::assertNull(preventiveMaintenanceNextDate('not-a-date', 'monthly'));
        self::assertNull(preventiveMaintenanceNextDate('2026-01-01', 'weekly'));
        self::assertSame('2026-01-15', preventiveMaintenanceNextDate('2026-01-01', 'biweekly'));
        self::assertSame('2026-02-01', preventiveMaintenanceNextDate('2026-01-01', 'monthly'));
        self::assertSame('2026-04-01', preventiveMaintenanceNextDate('2026-01-01', '3_months'));
        self::assertSame('2026-07-01', preventiveMaintenanceNextDate('2026-01-01', '6_months'));
        self::assertSame('2027-01-01', preventiveMaintenanceNextDate('2026-01-01', 'annually'));
        self::assertSame('2028-01-01', preventiveMaintenanceNextDate('2026-01-01', 'biannually'));
    }

    public function testNotificationHelpers(): void
    {
        $events = propertyNotificationEvents();
        self::assertContains('new_application', $events);
        self::assertContains('new_guest_chat', $events);
        self::assertContains('guest_chat_reply', $events);

        $labels = notificationEventLabels();
        self::assertArrayHasKey('ticket_created', $labels);
        self::assertArrayHasKey('new_application', $labels);

        // notification_setting_hidden(event, role)
        self::assertTrue(notification_setting_hidden('staff_welcome', 'tenant'));
        self::assertFalse(notification_setting_hidden('staff_welcome', 'admin'));
        self::assertTrue(notification_setting_hidden('tenant_welcome', 'admin'));
        self::assertFalse(notification_setting_hidden('tenant_welcome', 'tenant'));
        self::assertTrue(notification_setting_hidden('new_application', 'tenant'));
        self::assertFalse(notification_setting_hidden('new_application', 'property_manager'));
        self::assertTrue(notification_setting_hidden('preventive_maintenance_scheduled', 'tenant'));
        self::assertTrue(notification_setting_hidden('preventive_maintenance_scheduled', 'admin'));
        self::assertTrue(notification_setting_hidden('preventive_maintenance_scheduled', 'landlord'));
        self::assertFalse(notification_setting_hidden('preventive_maintenance_scheduled', 'property_manager'));
        self::assertFalse(notification_setting_hidden('preventive_maintenance_scheduled', 'maintenance'));
        self::assertSame(['property_manager', 'maintenance'], notificationEventAllowedRoles('preventive_maintenance_scheduled'));
        self::assertSame(['tenant'], notificationEventAllowedRoles('tenant_welcome'));
        self::assertSame(['admin', 'landlord', 'property_manager', 'maintenance'], notificationEventAllowedRoles('staff_welcome'));
        self::assertTrue(notification_setting_hidden('ticket_internal_comment', 'tenant'));
        self::assertFalse(notification_setting_hidden('ticket_internal_comment', 'admin'));
        self::assertFalse(notification_setting_hidden('ticket_assigned', 'tenant'));
    }

    public function testApplicationDnrMatchFormatting(): void
    {
        self::assertSame([], application_dnr_match_lines([]));
        self::assertNull(application_dnr_match_summary([]));
        self::assertNull(application_dnr_highest_severity([]));

        $matches = [
            ['severity' => 'partial', 'role' => 'primary', 'person_name' => 'Jane Doe', 'dnr_name' => 'Jane D'],
            ['severity' => 'exact', 'role' => 'other_tenant', 'person_name' => 'John Smith', 'dnr_name' => 'John Smith'],
            // duplicate
            ['severity' => 'partial', 'role' => 'primary', 'person_name' => 'Jane Doe', 'dnr_name' => 'Jane D'],
        ];
        $lines = application_dnr_match_lines($matches);
        self::assertCount(2, $lines);
        self::assertSame('exact', application_dnr_highest_severity($matches));
        $summary = application_dnr_match_summary($matches);
        self::assertIsString($summary);
        self::assertStringContainsString('Jane Doe', $summary);
        self::assertStringContainsString('John Smith', $summary);
    }

    public function testHttpHelpersNoNetwork(): void
    {
        self::assertNull(httpGet('http://127.0.0.1/'));
        self::assertNull(httpGetWithHeaders('http://127.0.0.1/'));
        self::assertNull(httpPostJson('http://127.0.0.1/', '{}'));

        self::assertNull(httpRedirectTarget('https://example.com', 200, 'https://example.com/x', 3));
        self::assertNull(httpRedirectTarget('https://example.com', 302, '', 3));
        self::assertNull(httpRedirectTarget('https://example.com', 302, 'https://example.com/x', 0));
        self::assertNull(httpRedirectTarget('https://example.com', 302, 'http://127.0.0.1/x', 3));

        self::assertNull(parseHttpDateHeader("X-Test: nope\r\n"));
        self::assertNull(parseHttpDateHeader("Date: not-a-date\r\n"));
    }

    public function testResolveHttpUrlEdgeCases(): void
    {
        self::assertSame('https://example.com/x', resolveHttpUrl('https://example.com/a/b', 'https://example.com/x'));
        self::assertSame('https://example.com/c', resolveHttpUrl('https://example.com/a/b', '/c'));
        self::assertSame('https://example.com/a/d', resolveHttpUrl('https://example.com/a/b', 'd'));
        // malformed base
        self::assertSame('', resolveHttpUrl('not-a-url', 'd'));
    }

    public function testSafeRefererPathAndRedirectUrl(): void
    {
        self::assertSame('/', safe_referer_path('', 'example.com'));
        self::assertSame('/', safe_referer_path('https://evil.com/x', 'example.com'));
        self::assertSame('/ok?q=1', safe_referer_path('https://example.com/ok?q=1#x', 'example.com'));

        self::assertSame('', sanitize_redirect_url(''));
        self::assertSame('/', sanitize_redirect_url('//evil.com'));
        $nl = sanitize_redirect_url("https://example.com/\nfoo");
        self::assertSame('/', $nl);
        self::assertSame(base_url() . '/x', sanitize_redirect_url('/x'));
    }

    public function testBackupRestoreTargetIsSafe(): void
    {
        $base = sys_get_temp_dir() . '/turtle-restore-' . bin2hex(random_bytes(4));
        mkdir($base . '/sub', 0777, true);
        file_put_contents($base . '/sub/a.txt', 'x');
        try {
            self::assertTrue(backup_restore_target_is_safe($base, 'sub/a.txt'));
            self::assertTrue(backup_restore_target_is_safe($base, 'sub/new.txt'));
            self::assertFalse(backup_restore_target_is_safe($base, '../evil.txt'));
            self::assertFalse(backup_restore_target_is_safe($base, '/etc/passwd'));
            self::assertFalse(backup_restore_target_is_safe($base, 'C:/x.txt'));
            self::assertFalse(backup_restore_target_is_safe($base, ''));
            self::assertFalse(backup_restore_target_is_safe($base, '.'));
        } finally {
            @unlink($base . '/sub/a.txt');
            @rmdir($base . '/sub');
            @rmdir($base);
        }
    }

    public function testBackupArchiveValidate(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'turtle-zip-');
        self::assertIsString($tmp);

        // valid archive
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp, \ZipArchive::OVERWRITE));
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->addFromString('uploads/a.txt', 'hi');
        $zip->close();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp));
        self::assertNull(backup_archive_validate($zip));
        $zip->close();

        // missing database.sql
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp, \ZipArchive::OVERWRITE));
        $zip->addFromString('uploads/a.txt', 'hi');
        $zip->close();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp));
        self::assertSame(__('Invalid backup file: database.sql not found.'), backup_archive_validate($zip));
        $zip->close();

        // contains .env
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp, \ZipArchive::OVERWRITE));
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->addFromString('.env', 'SECRET=x');
        $zip->close();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp));
        self::assertSame(__('Invalid backup file: archives must not contain .env.'), backup_archive_validate($zip));
        $zip->close();

        // path traversal
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp, \ZipArchive::OVERWRITE));
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->addFromString('../evil.txt', 'x');
        $zip->close();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp));
        self::assertSame(__('Invalid backup file: path traversal entry detected.'), backup_archive_validate($zip));
        $zip->close();

        @unlink($tmp);
    }

    public function testPrepareAndStoreImageUpload(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'img-');
        self::assertIsString($tmp);
        // create a tiny valid png
        $img = imagecreatetruecolor(1, 1);
        self::assertNotFalse($img);
        imagepng($img, $tmp);

        $prepared = prepare_image_upload(['tmp_name' => $tmp]);
        self::assertIsArray($prepared);
        self::assertSame('png', $prepared['ext']);
        self::assertSame('image/png', $prepared['mime']);
        self::assertFalse($prepared['converted']);

        $dest = sys_get_temp_dir() . '/turtle-test-' . bin2hex(random_bytes(4)) . '.png';
        // store_image_upload uses move_uploaded_file for non-converted; that fails for non-uploaded files.
        // For converted files it uses rename/copy. Simulate converted path.
        $prepared['converted'] = true;
        self::assertTrue(store_image_upload($prepared, $dest));
        self::assertFileExists($dest);
        @unlink($dest);
        @unlink($tmp);

        // invalid file
        self::assertNull(prepare_image_upload(['tmp_name' => '/nope/missing.png']));
        $bad = tempnam(sys_get_temp_dir(), 'bad-');
        self::assertIsString($bad);
        file_put_contents($bad, 'not an image');
        self::assertNull(prepare_image_upload(['tmp_name' => $bad]));
        @unlink($bad);
    }
}
