<?php

namespace Tests\Unit;

use App\Core\AiProviders;
use Tests\TestCase;

final class AiProvidersValidationTest extends TestCase
{
    public function testValidateBaseUrlRejectsBadInputs(): void
    {
        self::assertNull(AiProviders::validateBaseUrl('nope', 'https://x.test'));
        self::assertNull(AiProviders::validateBaseUrl('openai', 'ftp://api.openai.com'));
        self::assertNull(AiProviders::validateBaseUrl('openai', 'https://user:pass@api.openai.com'));
        self::assertNull(AiProviders::validateBaseUrl('openai', 'not a url'));
    }

    public function testValidateBaseUrlCloudProvider(): void
    {
        // cloud provider requires public https; localhost/private should be rejected
        self::assertNull(AiProviders::validateBaseUrl('openai', 'http://127.0.0.1:8080/v1'));
        self::assertNull(AiProviders::validateBaseUrl('openai', 'https://127.0.0.1:8080/v1'));
        // unknown provider
        self::assertNull(AiProviders::validateBaseUrl('missing', 'https://example.com'));
    }

    public function testValidateBaseUrlSelfHostedAllowsLoopbackAndBlocksBadIps(): void
    {
        self::assertSame('http://127.0.0.1:11434', AiProviders::validateBaseUrl('opencode', 'http://127.0.0.1:11434/'));
        self::assertSame('http://localhost:8080', AiProviders::validateBaseUrl('opencode', 'http://localhost:8080'));
        self::assertNull(AiProviders::validateBaseUrl('opencode', 'http://169.254.169.254/latest'));
        self::assertNull(AiProviders::validateBaseUrl('opencode', 'http://0.0.0.0:1234'));
        self::assertSame('http://[::1]:8080', AiProviders::validateBaseUrl('opencode', 'http://[::1]:8080'));
        self::assertNull(AiProviders::validateBaseUrl('opencode', 'http://[fe80::1]:8080'));
        self::assertNull(AiProviders::validateBaseUrl('opencode', 'http://[ff02::1]:8080'));
        self::assertSame('http://[fd00::1]:8080', AiProviders::validateBaseUrl('opencode_server', 'http://[fd00::1]:8080'));
    }

    public function testBaseUrlFallsBackToDefault(): void
    {
        $base = AiProviders::baseUrl('openai', '');
        self::assertStringContainsString('openai', $base);
        $explicit = AiProviders::baseUrl('openai', 'https://api.openai.com/v1');
        self::assertSame('https://api.openai.com/v1', $explicit);
    }

    public function testModelsAndChatHelpers(): void
    {
        self::assertStringContainsString('models', AiProviders::modelsUrl('openai', 'https://api.openai.com/v1'));
        $req = AiProviders::chatRequest('openai', 'key', 'gpt-4o-mini', 'https://api.openai.com/v1', [['role' => 'user', 'content' => 'hi']]);
        self::assertIsArray($req);
        self::assertNotEmpty($req['url'] ?? $req['endpoint'] ?? $req);
        $headers = AiProviders::attributionHeaders('openai');
        self::assertIsArray($headers);
        $auth = AiProviders::basicHeader('secret', 'user');
        self::assertStringContainsString('Basic', $auth);
        $fallback = AiProviders::fallbackAuthHeaders([], 'secret');
        self::assertIsArray($fallback);
        self::assertNotEmpty(AiProviders::fallbackModels('openai'));
    }
}
