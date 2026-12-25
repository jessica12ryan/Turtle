<?php

namespace Tests\Unit;

use App\Core\Permissions;
use Tests\TestCase;

final class SmallCoverageBoostTest extends TestCase
{
    public function testPermissionsGroupOverridesAndLabels(): void
    {
        $overrides = Permissions::groupOverrides();
        self::assertSame('leases', $overrides['documents'] ?? null);

        $labels = Permissions::groupLabels();
        self::assertSame('AI Assistant', $labels['ai_assistant'] ?? null);
        self::assertSame('Guest Chats', $labels['guest_chats'] ?? null);
    }

    public function testCurrentLanguageAndHelpers(): void
    {
        $_SESSION['_language'] = 'en';
        self::assertSame('en', current_language());
        $_SESSION['_language'] = 'xx';
        self::assertSame('en', current_language()); // unsupported falls back
        unset($_SESSION['_language']);
        self::assertSame('en', current_language());
    }

    public function testGetCachedSettingFallbackAndClear(): void
    {
        // No DB in unit context: should return null without crashing.
        clearSettingCache();
        self::assertNull(getCachedSetting('nonexistent_key_coverage'));
        clearSettingCache('nonexistent_key_coverage');
        self::assertNull(getCachedSetting('nonexistent_key_coverage'));
    }

    public function testDisplayTimeAndSiteUrlFallback(): void
    {
        self::assertSame('', display_time(null));
        self::assertSame('', display_time(''));
        $out = display_time('2026-01-02 03:04:05', 'Y-m-d');
        self::assertNotSame('', $out);

        $url = site_url();
        self::assertIsString($url);
        self::assertNotSame('', $url);
    }
}
