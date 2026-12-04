<?php

namespace App\Core;

/**
 * Describes the AI providers supported by the assistant. Provider calls are
 * always made server-side, so HA ingress and plain Docker behave identically.
 */
final class AiProviders
{
    /** @return array<string, array<string, string>> */
    public static function all(): array
    {
        return [
            'openai' => [
                'label' => 'OpenAI',
                'key_setting' => 'openai_api_key',
                'base' => 'https://api.openai.com/v1',
                'default_model' => 'gpt-4o-mini',
                'format' => 'openai',
            ],
            'openrouter' => [
                'label' => 'OpenRouter',
                'key_setting' => 'openrouter_api_key',
                'base' => 'https://openrouter.ai/api/v1',
                'default_model' => 'openai/gpt-4o-mini',
                'format' => 'openai',
            ],
            'opencode' => [
                'label' => 'OpenCode',
                'key_setting' => 'opencode_api_key',
                'base' => 'https://opencode.ai/zen/v1',
                'default_model' => 'gpt-4o-mini',
                'format' => 'openai',
            ],
            'opencode_server' => [
                'label' => 'OpenCode Server',
                'key_setting' => 'opencode_server_password',
                'base' => 'http://localhost:4096',
                'default_model' => 'gpt-4o-mini',
                'format' => 'opencode_server',
            ],
            'claude' => [
                'label' => 'Claude',
                'key_setting' => 'anthropic_api_key',
                'base' => 'https://api.anthropic.com/v1',
                'default_model' => 'claude-3-5-haiku-latest',
                'format' => 'anthropic',
            ],
            'gemini' => [
                'label' => 'Gemini',
                'key_setting' => 'gemini_api_key',
                'base' => 'https://generativelanguage.googleapis.com/v1beta',
                'default_model' => 'gemini-1.5-flash',
                'format' => 'gemini',
            ],
        ];
    }

    /** @return array<string, string>|null */
    public static function get(string $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    public static function isValid(string $id): bool
    {
        return self::get($id) !== null;
    }

    public static function defaultModel(string $id): string
    {
        $provider = self::get($id);
        return $provider['default_model'] ?? 'gpt-4o-mini';
    }

    public static function baseUrl(string $id, string $configured): string
    {
        $validated = self::validateBaseUrl($id, $configured);
        if ($validated !== null) {
            return $validated;
        }
        $provider = self::get($id);
        return rtrim((string)($provider['base'] ?? ''), '/');
    }

    /** Validate and normalize a provider base URL. Empty uses the provider default. */
    public static function validateBaseUrl(string $id, string $configured): ?string
    {
        $provider = self::get($id);
        if ($provider === null) {
            return null;
        }
        $base = trim($configured);
        if ($base === '') {
            $base = (string)($provider['base'] ?? '');
        }
        $base = rtrim($base, '/');
        $parts = parse_url($base);
        if ($parts === false || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = trim((string)$parts['host'], '[]');
        $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
        $path = (string)($parts['path'] ?? '');
        $path = ($path === '' || $path === '/') ? '' : '/' . ltrim(rtrim($path, '/'), '/');
        $normalizedHost = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '[' . $host . ']' : $host;
        $candidate = $scheme . '://' . $normalizedHost . $port . $path;

        if (in_array($id, ['opencode', 'opencode_server'], true)) {
            return self::isAllowedSelfHostedBaseUrl($candidate) ? $candidate : null;
        }

        if ($scheme !== 'https') {
            // Cloud providers must use HTTPS.
            $candidate = 'https://' . $normalizedHost . $port . $path;
        }
        return \isPublicHttpsUrl($candidate) ? $candidate : null;
    }

    private static function isAllowedSelfHostedBaseUrl(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = trim((string)$parts['host'], '[]');
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return !self::isBlockedIp($host);
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $mapped = self::mappedIpv4($host);
            if ($mapped !== null) {
                return !self::isBlockedIp($mapped);
            }
            return !self::isBlockedIpv6($host);
        }
        $addresses = @gethostbynamel($host) ?: [];
        if ($addresses === []) {
            return false;
        }
        foreach ($addresses as $address) {
            if (self::isBlockedIp($address)) {
                return false;
            }
        }
        return true;
    }

    private static function isBlockedIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return true;
        }
        $value = ip2long($ip);
        $ranges = [
            ['0.0.0.0', '0.255.255.255'],
            ['100.64.0.0', '100.127.255.255'],
            ['169.254.0.0', '169.254.255.255'],
            ['192.0.0.0', '192.0.0.255'],
            ['198.18.0.0', '198.19.255.255'],
            ['224.0.0.0', '255.255.255.255'],
        ];
        foreach ($ranges as [$from, $to]) {
            if ($value >= ip2long($from) && $value <= ip2long($to)) {
                return true;
            }
        }
        return false;
    }

    private static function mappedIpv4(string $ip): ?string
    {
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return null;
        }
        if (substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            $mapped = @inet_ntop(substr($packed, 12, 4));
            return $mapped !== false ? $mapped : null;
        }
        return null;
    }

    private static function isBlockedIpv6(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return true;
        }
        if ($packed === str_repeat("\0", 15) . "\1") {
            // ::1 loopback is allowed for self-hosted servers.
            return false;
        }
        if ((ord($packed[0]) & 0xfe) === 0xfc) {
            // fc00::/7 unique local is allowed for self-hosted servers.
            return false;
        }
        if (ord($packed[0]) === 0xfe && (ord($packed[1]) & 0xc0) === 0x80) {
            return true; // fe80::/10 link local
        }
        if ((ord($packed[0]) & 0xff) === 0xff) {
            return true; // multicast
        }
        return false;
    }

    /** Endpoint used to list available models. */
    public static function modelsUrl(string $id, string $configuredBase): string
    {
        $base = self::baseUrl($id, $configuredBase);
        return (string)(self::get($id)['format'] ?? 'openai') === 'opencode_server'
            ? $base . '/api/model'
            : $base . '/models';
    }

    /**
     * Build the HTTP request for a chat completion.
     *
     * @param array<int, array<string, string>> $messages
     * @return array{url:string, headers:array<int,string>, body:string}
     */
    public static function chatRequest(string $id, string $apiKey, string $model, string $base, array $messages): array
    {
        $format = (string)(self::get($id)['format'] ?? 'openai');
        $base = self::baseUrl($id, $base);

        if ($format === 'opencode_server') {
            // The self-hosted HttpApi is stateless: flatten the conversation
            // into one prompt and let the server use its configured provider.
            $parts = [];
            foreach ($messages as $message) {
                $role = (string)($message['role'] ?? 'user');
                $label = $role === 'system' ? 'System' : ($role === 'assistant' ? 'Assistant' : 'User');
                $parts[] = $label . ': ' . (string)($message['content'] ?? '');
            }
            return [
                'url' => $base . '/api/experimental/generate/text',
                'headers' => [
                    'Content-Type: application/json',
                    self::basicHeader($apiKey),
                ],
                'body' => (string)json_encode([
                    'prompt' => implode("\n\n", $parts),
                    'model' => $model,
                ]),
            ];
        }

        if ($format === 'anthropic') {
            $system = '';
            $conversation = [];
            foreach ($messages as $message) {
                if (($message['role'] ?? '') === 'system') {
                    $system .= (string)($message['content'] ?? '');
                    continue;
                }
                $conversation[] = ['role' => (string)($message['role'] ?? 'user'), 'content' => (string)($message['content'] ?? '')];
            }
            return [
                'url' => $base . '/messages',
                'headers' => [
                    'Content-Type: application/json',
                    'x-api-key: ' . $apiKey,
                    'anthropic-version: 2023-06-01',
                ],
                'body' => (string)json_encode([
                    'model' => $model,
                    'max_tokens' => 1500,
                    'system' => $system,
                    'messages' => $conversation,
                ]),
            ];
        }

        if ($format === 'gemini') {
            $system = '';
            $contents = [];
            foreach ($messages as $message) {
                $role = (string)($message['role'] ?? 'user');
                if ($role === 'system') {
                    $system .= (string)($message['content'] ?? '');
                    continue;
                }
                $contents[] = [
                    'role' => $role === 'assistant' ? 'model' : 'user',
                    'parts' => [['text' => (string)($message['content'] ?? '')]],
                ];
            }
            $url = $base . '/models/' . rawurlencode($model) . ':generateContent?' . http_build_query(['key' => $apiKey]);
            return [
                'url' => $url,
                'headers' => ['Content-Type: application/json'],
                'body' => (string)json_encode([
                    'contents' => $contents,
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'generationConfig' => ['maxOutputTokens' => 1500, 'temperature' => 0.7],
                ]),
            ];
        }

        // OpenAI-compatible (OpenAI / OpenCode Zen or self-hosted).
        return [
            'url' => $base . '/chat/completions',
            'headers' => array_merge([
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ], self::attributionHeaders($id)),
            'body' => (string)json_encode([
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => 1500,
                'temperature' => 0.7,
            ]),
        ];
    }

    /** Optional app attribution headers recommended by OpenRouter. */
    public static function attributionHeaders(string $id): array
    {
        if ($id !== 'openrouter') {
            return [];
        }
        $clean = static fn(string $value): string => trim(str_replace(["\r", "\n", "\0"], '', $value));
        $headers = [];
        $siteUrl = $clean((string)\site_url());
        $siteName = $clean((string)\site_name());
        if ($siteUrl !== '') {
            $headers[] = 'HTTP-Referer: ' . $siteUrl;
        }
        if ($siteName !== '') {
            $headers[] = 'X-Title: ' . $siteName;
        }
        return $headers;
    }

    /** Basic auth header used by OpenCode Server. */
    public static function basicHeader(string $password, string $username = 'opencode'): string
    {
        return 'Authorization: Basic ' . base64_encode($username . ':' . $password);
    }

    /** Some servers expect an empty username instead of "opencode". */
    public static function fallbackAuthHeaders(array $headers, string $password): array
    {
        $fallback = self::basicHeader($password, '');
        return array_map(
            static fn(string $header): string => str_starts_with($header, 'Authorization: Basic ') ? $fallback : $header,
            $headers
        );
    }

    public static function isAllowedRequestUrl(string $id, string $url): bool
    {
        if (in_array($id, ['opencode', 'opencode_server'], true)) {
            return self::isAllowedSelfHostedBaseUrl($url);
        }
        return \isPublicHttpsUrl($url);
    }

    /** Small shared cURL wrapper; returns status, body and error separately. */
    public static function httpRequest(string $url, array $headers, string $method = 'GET', string $body = '', ?string $providerId = null): array
    {
        if ($providerId !== null && !self::isAllowedRequestUrl($providerId, $url)) {
            return ['status' => 0, 'body' => '', 'error' => 'Blocked unsafe AI provider URL.'];
        }
        if ($providerId === null && !\isPublicHttpsUrl($url)) {
            return ['status' => 0, 'body' => '', 'error' => 'Blocked unsafe URL.'];
        }

        $ch = curl_init($url);
        $options = [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body;
        } else {
            $options[CURLOPT_HTTPGET] = true;
        }
        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = (string)curl_error($ch);
        curl_close($ch);

        return ['status' => $status, 'body' => (string)$response, 'error' => $error];
    }

    /** Headers required for the model-list request. */
    public static function modelHeaders(string $id, string $apiKey): array
    {
        $format = (string)(self::get($id)['format'] ?? 'openai');
        if ($format === 'anthropic') {
            return ['x-api-key: ' . $apiKey, 'anthropic-version: 2023-06-01'];
        }
        if ($format === 'opencode_server') {
            return [self::basicHeader($apiKey)];
        }
        return array_merge(['Authorization: Bearer ' . $apiKey], self::attributionHeaders($id));
    }

    /** Gemini takes the key as a query parameter instead of a header. */
    public static function modelsGetUrl(string $id, string $base, string $apiKey): string
    {
        $url = self::modelsUrl($id, $base);
        if ((string)(self::get($id)['format'] ?? 'openai') === 'gemini') {
            return $url . '?' . http_build_query(['key' => $apiKey]);
        }
        return $url;
    }

    /** @return array<int, string> */
    public static function parseModels(string $id, string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }
        $format = (string)(self::get($id)['format'] ?? 'openai');

        $items = [];
        if ($format === 'gemini') {
            $items = is_array($data['models'] ?? null) ? $data['models'] : [];
        } else {
            $items = is_array($data['data'] ?? null) ? $data['data'] : [];
        }

        $models = [];
        foreach ($items as $item) {
            $name = '';
            if (is_array($item)) {
                $name = (string)($item['id'] ?? $item['modelID'] ?? $item['name'] ?? '');
            } elseif (is_string($item)) {
                $name = $item;
            }
            if ($format === 'gemini' && str_starts_with($name, 'models/')) {
                $name = substr($name, strlen('models/'));
            }
            if ($name !== '' && !in_array($name, $models, true)) {
                $models[] = $name;
            }
        }
        return $models;
    }

    public static function parseChatResponse(string $id, string $json): string
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return '';
        }
        $format = (string)(self::get($id)['format'] ?? 'openai');

        if ($format === 'opencode_server') {
            return (string)($data['data']['text'] ?? '');
        }

        if ($format === 'anthropic') {
            $text = '';
            foreach (is_array($data['content'] ?? null) ? $data['content'] : [] as $part) {
                if (is_array($part) && ($part['type'] ?? 'text') === 'text') {
                    $text .= (string)($part['text'] ?? '');
                }
            }
            return $text;
        }

        if ($format === 'gemini') {
            $text = '';
            $candidates = is_array($data['candidates'] ?? null) ? $data['candidates'] : [];
            $first = $candidates[0] ?? null;
            $parts = is_array($first) ? ($first['content']['parts'] ?? []) : [];
            foreach (is_array($parts) ? $parts : [] as $part) {
                if (is_array($part)) {
                    $text .= (string)($part['text'] ?? '');
                }
            }
            return $text;
        }

        return (string)($data['choices'][0]['message']['content'] ?? '');
    }

    /** Offline fallbacks used when a provider's model list cannot be fetched. */
    public static function fallbackModels(string $id): array
    {
        return [self::defaultModel($id)];
    }
}
