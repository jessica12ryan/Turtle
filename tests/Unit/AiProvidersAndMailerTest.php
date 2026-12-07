<?php

namespace Tests\Unit;

use App\Core\AiProviders;
use App\Core\Mailer;
use Tests\TestCase;

final class AiProvidersAndMailerTest extends TestCase
{
    public function testAiProviderBasics(): void
    {
        $all = AiProviders::all();
        self::assertNotEmpty($all);
        self::assertTrue(AiProviders::isValid('openai'));
        self::assertFalse(AiProviders::isValid('nope'));

        $p = AiProviders::get('openai');
        self::assertIsArray($p);
        self::assertNull(AiProviders::get('nope'));

        self::assertSame($p['default_model'] ?? '', AiProviders::defaultModel('openai'));
        self::assertSame('gpt-4o-mini', AiProviders::defaultModel('nope'));
    }

    public function testAiProviderUrlAndHeaders(): void
    {
        $base = AiProviders::baseUrl('openai', '');
        self::assertStringContainsString('https://', $base);
        $validated = AiProviders::validateBaseUrl('openai', 'https://api.openai.com/v1');
        self::assertNotSame('', (string) $validated);
        // Cloud providers upgrade http to https, then require a public host.
        $upgraded = AiProviders::validateBaseUrl('openai', 'http://8.8.8.8/v1');
        self::assertSame('https://8.8.8.8/v1', $upgraded);
        $private = AiProviders::validateBaseUrl('openai', 'http://127.0.0.1');
        self::assertNull($private);

        $models = AiProviders::modelsUrl('openai', 'https://api.openai.com/v1');
        self::assertStringContainsString('/models', $models);

        $headers = AiProviders::attributionHeaders('openai');
        self::assertSame([], $headers);

        $basic = AiProviders::basicHeader('secret', 'user');
        self::assertStringContainsString('Basic ', $basic);

        $fallback = AiProviders::fallbackAuthHeaders(['Authorization: Bearer x'], 'secret');
        self::assertNotEmpty($fallback);

        self::assertTrue(AiProviders::isAllowedRequestUrl('openai', 'https://api.openai.com/v1/chat/completions'));
    }

    public function testAiProviderParsing(): void
    {
        $modelsJson = json_encode(['data' => [['id' => 'gpt-4o'], ['id' => 'gpt-4.1']]]);
        self::assertNotFalse($modelsJson);
        $models = AiProviders::parseModels('openai', $modelsJson);
        self::assertNotEmpty($models);

        $chatJson = json_encode(['choices' => [['message' => ['content' => 'hello']]]]);
        self::assertNotFalse($chatJson);
        $reply = AiProviders::parseChatResponse('openai', $chatJson);
        self::assertSame('hello', $reply);

        $fallback = AiProviders::fallbackModels('openai');
        self::assertNotEmpty($fallback);
    }

    public function testMailerPureHelpers(): void
    {
        self::assertSame('Hello Injected: bad', Mailer::sanitizeHeader("Hello\r\nInjected: bad"));
        self::assertSame('test@example.com', Mailer::sanitizeAddress('test@example.com'));
        self::assertNull(Mailer::sanitizeAddress('not-an-email'));
        self::assertNull(Mailer::sanitizeAddress('<test@example.com>'));

        $encoded = Mailer::encodeHeader('Subject');
        self::assertNotSame('', $encoded);

        self::assertSame('&lt;b&gt;', Mailer::escapeHtml('<b>'));
        self::assertSame("..hello\n", Mailer::dotStuff(".hello\n"));
    }
}
