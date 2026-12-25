<?php

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Telemetry;

final class TelemetryCoverageIntegrationTest extends IntegrationTestCase
{
    public function testEnableDisableAndIds(): void
    {
        Telemetry::setEnabled(false);
        self::assertFalse(Telemetry::isEnabled());
        Telemetry::setEnabled(true);
        self::assertTrue(Telemetry::isEnabled());

        $id = Telemetry::installId();
        self::assertNotSame('', $id);
        $id2 = Telemetry::installId();
        self::assertSame($id, $id2);

        self::assertNotSame('', Telemetry::captureHost());
        self::assertNotSame('', Telemetry::captureKey());
        self::assertSame(Telemetry::DEFAULT_REPO, Telemetry::repo());
        self::assertSame('', Telemetry::token());
    }

    public function testDueForSendMarkSentAndPendingPing(): void
    {
        $due = new \ReflectionMethod(Telemetry::class, 'dueForSend');
        $mark = new \ReflectionMethod(Telemetry::class, 'markSent');
        $hasPending = new \ReflectionMethod(Telemetry::class, 'hasPendingPostUpdatePing');
        $clear = new \ReflectionMethod(Telemetry::class, 'clearPendingPostUpdatePing');

        Database::execute("DELETE FROM settings WHERE `key` = 'last_telemetry_sent'");
        self::assertTrue($due->invoke(null));

        $mark->invoke(null);
        self::assertFalse($due->invoke(null));

        Database::execute("UPDATE settings SET `value` = '2000-01-01 00:00:00' WHERE `key` = 'last_telemetry_sent'");
        self::assertTrue($due->invoke(null));

        Database::execute("UPDATE settings SET `value` = 'not-a-date' WHERE `key` = 'last_telemetry_sent'");
        self::assertTrue($due->invoke(null));

        Telemetry::flagPostUpdatePing();
        self::assertTrue($hasPending->invoke(null));
        $clear->invoke(null);
        self::assertFalse($hasPending->invoke(null));
    }

    public function testRuntimeAndCaptureHostEnvOverrides(): void
    {
        $runtime = Telemetry::runtime();
        self::assertContains($runtime, ['ha-addon', 'docker', 'unknown']);

        $prevHost = getenv('POSTHOG_HOST');
        putenv('POSTHOG_HOST=https://eu.i.posthog.com');
        self::assertSame('https://eu.i.posthog.com', Telemetry::captureHost());
        if ($prevHost === false) {
            putenv('POSTHOG_HOST');
        } else {
            putenv('POSTHOG_HOST=' . $prevHost);
        }

        $prevKey = getenv('POSTHOG_KEY');
        putenv('POSTHOG_KEY=not-valid');
        self::assertSame(Telemetry::POSTHOG_KEY, Telemetry::captureKey());
        if ($prevKey === false) {
            putenv('POSTHOG_KEY');
        } else {
            putenv('POSTHOG_KEY=' . $prevKey);
        }
    }
}
