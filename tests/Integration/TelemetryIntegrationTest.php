<?php

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Telemetry;

final class TelemetryIntegrationTest extends IntegrationTestCase
{
    private array $envBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->envBackup = [
            'TELEMETRY_ENABLED' => getenv('TELEMETRY_ENABLED'),
            'POSTHOG_HOST' => getenv('POSTHOG_HOST'),
            'POSTHOG_KEY' => getenv('POSTHOG_KEY'),
            'SUPERVISOR_TOKEN' => getenv('SUPERVISOR_TOKEN'),
            'HASSIO' => getenv('HASSIO'),
        ];
        Telemetry::$httpPost = null;
    }

    protected function tearDown(): void
    {
        Telemetry::$httpPost = null;
        foreach ($this->envBackup as $k => $v) {
            if ($v === false) {
                putenv($k);
            } else {
                putenv($k . '=' . $v);
            }
        }
        parent::tearDown();
    }

    private function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
        } else {
            putenv($key . '=' . $value);
        }
    }

    public function testIsEnabledDefaultsToTrueAndRespectsSettingAndEnv(): void
    {
        $this->setEnv('TELEMETRY_ENABLED', null);
        Database::execute("DELETE FROM settings WHERE `key` = 'telemetry_enabled'");
        self::assertTrue(Telemetry::isEnabled());

        Telemetry::setEnabled(false);
        self::assertFalse(Telemetry::isEnabled());

        Telemetry::setEnabled(true);
        self::assertTrue(Telemetry::isEnabled());

        $this->setEnv('TELEMETRY_ENABLED', '0');
        self::assertFalse(Telemetry::isEnabled());
    }

    public function testInstallIdGeneratesPersistsAndRepairsCorruptValue(): void
    {
        Database::execute("DELETE FROM settings WHERE `key` = 'telemetry_install_id'");
        $id = Telemetry::installId();
        self::assertMatchesRegularExpression('/^[A-Za-z0-9\-_]{8,64}$/', $id);
        self::assertSame($id, Telemetry::installId(), 'id should be stable');

        Database::execute("UPDATE settings SET `value` = 'bad id!' WHERE `key` = 'telemetry_install_id'");
        $repaired = Telemetry::installId();
        self::assertMatchesRegularExpression('/^[A-Za-z0-9\-_]{8,64}$/', $repaired);
        self::assertNotSame('bad id!', $repaired);
    }

    public function testCaptureHostAndKeyValidateEnvOverrides(): void
    {
        $this->setEnv('POSTHOG_HOST', 'https://eu.i.posthog.com');
        self::assertSame('https://eu.i.posthog.com', Telemetry::captureHost());
        $this->setEnv('POSTHOG_HOST', 'javascript:evil');
        self::assertSame(Telemetry::POSTHOG_HOST, Telemetry::captureHost());

        $this->setEnv('POSTHOG_KEY', 'phc_1234567890abcdef');
        self::assertSame('phc_1234567890abcdef', Telemetry::captureKey());
        $this->setEnv('POSTHOG_KEY', 'bad');
        self::assertSame(Telemetry::POSTHOG_KEY, Telemetry::captureKey());
    }

    public function testPayloadContainsExpectedShapeAndBandedValues(): void
    {
        $this->setEnv('TELEMETRY_ENABLED', null);
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('telemetry_enabled','1') ON DUPLICATE KEY UPDATE `value`='1'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('app_version','1.2.3') ON DUPLICATE KEY UPDATE `value`='1.2.3'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('update_channel','stable') ON DUPLICATE KEY UPDATE `value`='stable'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('default_country','US') ON DUPLICATE KEY UPDATE `value`='US'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('default_language','en') ON DUPLICATE KEY UPDATE `value`='en'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('timezone','America/Chicago') ON DUPLICATE KEY UPDATE `value`='America/Chicago'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_host','smtp.example.com') ON DUPLICATE KEY UPDATE `value`='smtp.example.com'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('openai_api_key','sk-test') ON DUPLICATE KEY UPDATE `value`='sk-test'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('applications_enabled','1') ON DUPLICATE KEY UPDATE `value`='1'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('permissions_mode','custom') ON DUPLICATE KEY UPDATE `value`='custom'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_ntp_status','5') ON DUPLICATE KEY UPDATE `value`='5'");
        Database::execute("DELETE FROM settings WHERE `key` = 'telemetry_install_id'");

        $payload = Telemetry::payload();

        self::assertMatchesRegularExpression('/^[A-Za-z0-9\-_]{8,64}$/', $payload['install_id']);
        self::assertSame('1.2.3', $payload['app_version']);
        self::assertSame('stable', $payload['channel']);
        self::assertSame('US', $payload['country']);
        self::assertSame('en', $payload['language']);
        self::assertSame('America/Chicago', $payload['timezone']);
        self::assertTrue($payload['mail_configured']);
        self::assertTrue($payload['ai_configured']);
        self::assertTrue($payload['applications_on']);
        self::assertSame('custom', $payload['permissions_mode']);
        self::assertSame('ok', $payload['ntp_bucket']);
        self::assertContains($payload['scale_bucket'], ['0', '1-5', '6-20', '21-100', '100+']);
        self::assertIsArray($payload['$set']);
        self::assertSame($payload['install_id'], $payload['$set_once']['install_id']);
        self::assertSame($payload['app_version'], $payload['$set']['app_version']);
    }

    public function testPayloadBandsNtpAndMailEdgeCases(): void
    {
        $this->setEnv('TELEMETRY_ENABLED', null);
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('telemetry_enabled','1') ON DUPLICATE KEY UPDATE `value`='1'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_host','127.0.0.1') ON DUPLICATE KEY UPDATE `value`='127.0.0.1'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_ntp_status','unreachable') ON DUPLICATE KEY UPDATE `value`='unreachable'");
        $payload = Telemetry::payload();
        self::assertFalse($payload['mail_configured']);
        self::assertSame('unreachable', $payload['ntp_bucket']);

        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_host','[::1]:587') ON DUPLICATE KEY UPDATE `value`='[::1]:587'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_ntp_status','999') ON DUPLICATE KEY UPDATE `value`='999'");
        $payload2 = Telemetry::payload();
        self::assertFalse($payload2['mail_configured']);
        self::assertSame('drifted', $payload2['ntp_bucket']);
    }

    public function testMaybeSendReturnsFalseWhenDisabled(): void
    {
        $this->setEnv('TELEMETRY_ENABLED', '0');
        self::assertFalse(Telemetry::maybeSend(true));
    }

    public function testMaybeSendReturnsFalseWhenNotDueAndNoPendingPing(): void
    {
        $this->setEnv('TELEMETRY_ENABLED', null);
        Telemetry::setEnabled(true);
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_telemetry_sent', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)", [gmdate('Y-m-d H:i:s')]);
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('pending_post_update_ping','0') ON DUPLICATE KEY UPDATE `value`='0'");

        $called = false;
        Telemetry::$httpPost = function () use (&$called) {
            $called = true;
            return ['http_code' => 200, 'body' => '{"status":1}'];
        };

        self::assertFalse(Telemetry::maybeSend(false));
        self::assertFalse($called);
    }

    public function testMaybeSendSendsWhenForcedAndMarksSent(): void
    {
        $this->setEnv('TELEMETRY_ENABLED', null);
        Telemetry::setEnabled(true);
        Database::execute("DELETE FROM settings WHERE `key` = 'last_telemetry_sent'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('pending_post_update_ping','1') ON DUPLICATE KEY UPDATE `value`='1'");
        Database::execute("DELETE FROM settings WHERE `key` = 'telemetry_install_id'");

        $captured = null;
        Telemetry::$httpPost = function (string $url, string $body, array $headers, int $timeout) use (&$captured) {
            $captured = ['url' => $url, 'body' => $body, 'headers' => $headers, 'timeout' => $timeout];
            return ['http_code' => 200, 'body' => '{"status":1}'];
        };

        self::assertTrue(Telemetry::maybeSend(true));
        self::assertNotNull($captured);
        self::assertStringContainsString('/capture/', $captured['url']);
        $decoded = json_decode($captured['body'], true);
        self::assertSame(Telemetry::EVENT, $decoded['event']);
        self::assertSame(Telemetry::captureKey(), $decoded['api_key']);

        $last = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_telemetry_sent'");
        self::assertNotSame('', trim((string) ($last['value'] ?? '')));
        $pending = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'pending_post_update_ping'");
        self::assertSame('0', (string) ($pending['value'] ?? '0'));
    }

    public function testMaybeSendHandlesFailureResponse(): void
    {
        $this->setEnv('TELEMETRY_ENABLED', null);
        Telemetry::setEnabled(true);
        Database::execute("DELETE FROM settings WHERE `key` = 'last_telemetry_sent'");

        Telemetry::$httpPost = function () {
            return ['http_code' => 500, 'body' => 'nope'];
        };

        self::assertFalse(Telemetry::maybeSend(true));
        $last = Database::fetch("SELECT `value` FROM settings WHERE `key` = 'last_telemetry_sent'");
        self::assertTrue($last === null || trim((string) ($last['value'] ?? '')) === '');
    }

    public function testPendingPostUpdatePingTriggersSendWhenNotDue(): void
    {
        $this->setEnv('TELEMETRY_ENABLED', null);
        Telemetry::setEnabled(true);
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('last_telemetry_sent', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)", [gmdate('Y-m-d H:i:s')]);
        Telemetry::flagPostUpdatePing();

        $called = false;
        Telemetry::$httpPost = function () use (&$called) {
            $called = true;
            return ['http_code' => 200, 'body' => '{"status":1}'];
        };

        self::assertTrue(Telemetry::maybeSend(false));
        self::assertTrue($called);
    }

    public function testRuntimeReturnsKnownValue(): void
    {
        $this->setEnv('SUPERVISOR_TOKEN', null);
        $this->setEnv('HASSIO', null);
        $runtime = Telemetry::runtime();
        self::assertContains($runtime, ['ha-addon', 'docker', 'unknown']);
    }
}
