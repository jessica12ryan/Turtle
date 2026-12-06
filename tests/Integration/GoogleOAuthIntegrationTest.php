<?php

namespace Tests\Integration;

use App\Core\Database;
use App\Core\GoogleOAuth;

final class GoogleOAuthIntegrationTest extends IntegrationTestCase
{
    private array $serverBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->serverBackup = $_SERVER;
        GoogleOAuth::$httpPost = null;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        GoogleOAuth::$httpPost = null;
        parent::tearDown();
    }

    public function testRedirectUriUsesSiteUrlWhenNoIngressPrefix(): void
    {
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX'], $_SERVER['HTTP_X_INGRESS_PATH']);
        $_SERVER['REQUEST_SCHEME'] = 'http';
        $_SERVER['HTTP_HOST'] = 'localhost:8080';
        $_SERVER['SCRIPT_NAME'] = '/index.php';

        $uri = GoogleOAuth::redirectUri();
        self::assertStringEndsWith('/oauth/google/callback', $uri);
        self::assertStringContainsString('localhost:8080', $uri);
    }

    public function testXoauth2BlobFormatsExpectedSaslPayload(): void
    {
        $blob = GoogleOAuth::xoauth2Blob('user@example.com', 'ya29.token');
        self::assertSame("user=user@example.com\x01auth=Bearer ya29.token\x01\x01", $blob);
    }

    public function testAuthorizationUrlContainsExpectedParams(): void
    {
        unset($_SERVER['HTTP_X_FORWARDED_PREFIX'], $_SERVER['HTTP_X_INGRESS_PATH']);
        $_SERVER['REQUEST_SCHEME'] = 'https';
        $_SERVER['HTTP_HOST'] = 'example.com';
        $_SERVER['SCRIPT_NAME'] = '/index.php';

        $url = GoogleOAuth::authorizationUrl('client-123', 'state-xyz');
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $q);

        self::assertSame('https', $parts['scheme'] ?? '');
        self::assertSame('accounts.google.com', $parts['host'] ?? '');
        self::assertSame('/o/oauth2/v2/auth', $parts['path'] ?? '');
        self::assertSame('client-123', $q['client_id'] ?? null);
        self::assertSame('state-xyz', $q['state'] ?? null);
        self::assertSame('code', $q['response_type'] ?? null);
        self::assertSame('offline', $q['access_type'] ?? null);
    }

    public function testSaveTokensAndIsConnectedAndGetAccessToken(): void
    {
        Database::execute("DELETE FROM settings WHERE `key` LIKE 'mail_oauth_%'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_auth_mode','oauth2') ON DUPLICATE KEY UPDATE `value`='oauth2'");
        self::assertTrue(GoogleOAuth::isEnabled());
        self::assertFalse(GoogleOAuth::isConnected());
        self::assertNull(GoogleOAuth::getAccessToken());

        GoogleOAuth::saveTokens([
            'access_token' => 'access-1',
            'refresh_token' => 'refresh-1',
            'expires_in' => '3600',
        ]);

        self::assertTrue(GoogleOAuth::isConnected());
        self::assertSame('access-1', GoogleOAuth::getAccessToken());

        // Force refresh path by expiring the token.
        Database::execute("UPDATE settings SET `value` = ? WHERE `key` = 'mail_oauth_expires_at'", [time() - 10]);
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_oauth_client_id','cid') ON DUPLICATE KEY UPDATE `value`='cid'");
        Database::execute("INSERT INTO settings (`key`,`value`) VALUES ('mail_oauth_client_secret','secret') ON DUPLICATE KEY UPDATE `value`='secret'");

        GoogleOAuth::$httpPost = function (string $url, array $params) {
            self::assertSame('https://oauth2.googleapis.com/token', $url);
            self::assertSame('refresh_token', $params['grant_type'] ?? null);
            self::assertSame('refresh-1', $params['refresh_token'] ?? null);
            return ['access_token' => 'access-2', 'expires_in' => 3600];
        };
        self::assertSame('access-2', GoogleOAuth::getAccessToken());
    }

    public function testExchangeCodeUsesHttpPostSeam(): void
    {
        GoogleOAuth::$httpPost = function (string $url, array $params) {
            return [
                'url' => $url,
                'grant_type' => $params['grant_type'] ?? '',
                'code' => $params['code'] ?? '',
            ];
        };

        $res = GoogleOAuth::exchangeCode('code-abc', 'client-id', 'client-secret');
        self::assertSame('authorization_code', $res['grant_type'] ?? null);
        self::assertSame('code-abc', $res['code'] ?? null);
    }

    public function testRefreshAccessTokenUsesHttpPostSeam(): void
    {
        GoogleOAuth::$httpPost = function (string $url, array $params) {
            return ['access_token' => 'new-token', 'grant_type' => $params['grant_type'] ?? ''];
        };

        $res = GoogleOAuth::refreshAccessToken('refresh-1', 'client-id', 'client-secret');
        self::assertSame('new-token', $res['access_token'] ?? null);
        self::assertSame('refresh_token', $res['grant_type'] ?? null);
    }

    public function testSaveTokensStoresRefreshAndExpiry(): void
    {
        Database::execute("DELETE FROM settings WHERE `key` LIKE 'mail_oauth_%'");
        GoogleOAuth::saveTokens(['access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => '120']);

        $rows = Database::fetchAll("SELECT `key`, `value` FROM settings WHERE `key` IN ('mail_oauth_access_token','mail_oauth_refresh_token','mail_oauth_expires_at')");
        $map = [];
        foreach ($rows as $row) {
            $map[$row['key']] = $row['value'];
        }
        self::assertSame('a', $map['mail_oauth_access_token'] ?? null);
        self::assertSame('r', $map['mail_oauth_refresh_token'] ?? null);
        self::assertGreaterThan(time(), (int) ($map['mail_oauth_expires_at'] ?? 0));
    }
}
