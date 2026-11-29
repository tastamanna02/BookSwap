<?php
/**
 * Server-Side AI Client
 *
 * Sends prompts to the configured AI provider via cURL with strict timeouts,
 * logs failures server-side, never throws to callers, and falls back to an
 * offline mock response when disabled or unconfigured.
 */

declare(strict_types=1);

final class AiClient
{
    private const DEFAULT_MAX_TOKENS = 300;
    private const DEFAULT_TIMEOUT    = 15;

    /**
     * Send a system + user prompt to the configured AI provider.
     *
     * @return array{ok: bool, text: string, error: ?string}
     */
    public static function ask(string $system, string $user, int $maxTokens = self::DEFAULT_MAX_TOKENS): array
    {
        try {
            $cfg = self::loadConfig();
            $enabled = (bool) ($cfg['enabled'] ?? false);
            $apiKey  = trim((string) ($cfg['api_key'] ?? ''));

            if (!$enabled || $apiKey === '') {
                return self::mockResponse($system, $user);
            }

            if (!function_exists('curl_init')) {
                error_log('[AiClient] PHP cURL extension is not available.');
                return ['ok' => false, 'text' => '', 'error' => 'AI service is unavailable on this server.'];
            }

            $provider = strtolower(trim((string) ($cfg['provider'] ?? 'gemini')));
            $model    = trim((string) ($cfg['model'] ?? ''));
            $timeout  = max(1, (int) ($cfg['timeout'] ?? self::DEFAULT_TIMEOUT));
            $limit    = $maxTokens > 0 ? $maxTokens : max(1, (int) ($cfg['max_tokens'] ?? self::DEFAULT_MAX_TOKENS));

            $request = self::buildRequest($provider, $apiKey, $model, $system, $user, $limit);
            if ($request === null) {
                error_log('[AiClient] Unsupported AI provider: ' . $provider);
                return ['ok' => false, 'text' => '', 'error' => 'AI provider is not supported.'];
            }

            return self::executeCurl($provider, $request['url'], $request['headers'], $request['body'], $timeout);
        } catch (Throwable $e) {
            error_log('[AiClient] Unexpected error: ' . $e->getMessage());
            return ['ok' => false, 'text' => '', 'error' => 'AI request failed.'];
        }
    }

    /**
     * Sanitize untrusted user text before placing it inside a JSON AI prompt.
     *
     * Strips ASCII control characters (\x00-\x1F, \x7F), collapses whitespace,
     * trims, and caps length to $max characters.
     */
    public static function cleanForAi(string $s, int $max): string
    {
        $clean = trim($s);
        if ($clean === '' || $max <= 0) {
            return '';
        }

        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;
        $clean = trim($clean);

        return mb_substr($clean, 0, $max, 'UTF-8');
    }

    /**
     * Extract and decode a JSON object from model output.
     *
     * Tries the whole trimmed text, then ```json / ``` fenced blocks, then scans
     * balanced {...} blocks (tracking depth and ignoring braces inside strings).
     * Returns null if no valid JSON object is found.
     */
    public static function extractJson(string $text): ?array
    {
        $clean = trim($text);
        if ($clean === '') {
            return null;
        }

        // 1. Whole trimmed text
        $decoded = self::decodeJsonObject($clean);
        if ($decoded !== null) {
            return $decoded;
        }

        // 2. Content inside ```json or ``` code fences
        if (preg_match_all('/```(?:json)?\s*([\s\S]*?)\s*```/i', $clean, $allMatches) > 0) {
            foreach ($allMatches[1] as $block) {
                $decoded = self::decodeJsonObject($block);
                if ($decoded !== null) {
                    return $decoded;
                }
            }
        }

        // 3. Balanced {...} scan (ignoring braces inside double-quoted strings)
        $len      = strlen($clean);
        $depth    = 0;
        $start    = null;
        $inString = false;
        $escaped  = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $clean[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                    continue;
                }
                if ($ch === '\\') {
                    $escaped = true;
                    continue;
                }
                if ($ch === '"') {
                    $inString = false;
                }
                continue;
            }

            if ($ch === '"') {
                $inString = true;
                continue;
            }

            if ($ch === '{') {
                if ($depth === 0) {
                    $start = $i;
                }
                $depth++;
                continue;
            }

            if ($ch === '}' && $depth > 0) {
                $depth--;
                if ($depth === 0 && $start !== null) {
                    $candidate = substr($clean, $start, $i - $start + 1);
                    $decoded = self::decodeJsonObject($candidate);
                    if ($decoded !== null) {
                        return $decoded;
                    }
                    $start = null;
                }
            }
        }

        return null;
    }

    /**
     * Load config/ai.php if present, falling back to config/ai.example.php or safe defaults.
     *
     * @return array<string, mixed>
     */
    private static function loadConfig(): array
    {
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 2);
        $localPath   = $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'ai.php';
        $examplePath = $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'ai.example.php';

        $path = is_file($localPath) ? $localPath : (is_file($examplePath) ? $examplePath : null);
        if ($path === null) {
            return ['enabled' => false, 'api_key' => ''];
        }

        $loaded = require $path;
        return is_array($loaded) ? $loaded : ['enabled' => false, 'api_key' => ''];
    }

    /**
     * Return a deterministic offline mock response when AI is disabled or has no API key.
     *
     * @return array{ok: bool, text: string, error: ?string}
     */
    private static function mockResponse(string $system, string $user): array
    {
        $wantsJson = stripos($system . ' ' . $user, 'json') !== false;
        $text = $wantsJson
            ? '{"mock":true,"message":"AI is running in offline mock mode (no API key configured)."}'
            : '[Mock AI] Offline demo mode is active. Configure config/ai.php with an API key for live responses.';

        return [
            'ok'    => true,
            'text'  => $text,
            'error' => null,
        ];
    }

    /**
     * Build provider-specific endpoint URL, HTTP headers, and JSON body.
     *
     * @return ?array{url: string, headers: array<int, string>, body: string}
     */
    private static function buildRequest(
        string $provider,
        string $apiKey,
        string $model,
        string $system,
        string $user,
        int $maxTokens
    ): ?array {
        if ($provider === 'gemini') {
            $resolvedModel = $model !== '' ? $model : 'gemini-2.5-flash';
            $payload = [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $user],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'maxOutputTokens' => $maxTokens,
                ],
            ];
            if (trim($system) !== '') {
                $payload['system_instruction'] = [
                    'parts' => [
                        ['text' => $system],
                    ],
                ];
            }

            $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                return null;
            }

            return [
                'url'     => 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($resolvedModel) . ':generateContent',
                'headers' => [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $apiKey,
                ],
                'body'    => $encoded,
            ];
        }

        if ($provider === 'openai') {
            $resolvedModel = $model !== '' ? $model : 'gpt-4o-mini';
            $messages = [];
            if (trim($system) !== '') {
                $messages[] = ['role' => 'system', 'content' => $system];
            }
            $messages[] = ['role' => 'user', 'content' => $user];

            $encoded = json_encode([
                'model'      => $resolvedModel,
                'messages'   => $messages,
                'max_tokens' => $maxTokens,
            ], JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                return null;
            }

            return [
                'url'     => 'https://api.openai.com/v1/chat/completions',
                'headers' => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $apiKey,
                ],
                'body'    => $encoded,
            ];
        }

        return null;
    }

    /**
     * Execute the HTTP POST request via cURL with connect and total timeouts.
     *
     * @param array<int, string> $headers
     * @return array{ok: bool, text: string, error: ?string}
     */
    private static function executeCurl(
        string $provider,
        string $url,
        array $headers,
        string $body,
        int $timeout
    ): array {
        $ch = curl_init($url);
        if ($ch === false) {
            error_log('[AiClient] curl_init failed.');
            return ['ok' => false, 'text' => '', 'error' => 'Could not initialize AI request.'];
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $raw      = curl_exec($ch);
        $errno    = curl_errno($ch);
        $curlErr  = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $errno !== 0) {
            error_log(sprintf('[AiClient] cURL error (%d): %s', $errno, $curlErr));
            return ['ok' => false, 'text' => '', 'error' => 'AI request timed out or failed to connect.'];
        }

        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            error_log(sprintf('[AiClient] Non-JSON response (HTTP %d)', $httpCode));
            return ['ok' => false, 'text' => '', 'error' => 'AI returned an invalid response.'];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $apiMsg = (string) ($data['error']['message'] ?? 'HTTP ' . $httpCode);
            error_log(sprintf('[AiClient] Provider %s HTTP %d: %s', $provider, $httpCode, $apiMsg));
            return ['ok' => false, 'text' => '', 'error' => 'AI service returned an error.'];
        }

        $text = self::extractProviderText($provider, $data);
        if ($text === null) {
            error_log(sprintf('[AiClient] Missing text in %s response.', $provider));
            return ['ok' => false, 'text' => '', 'error' => 'AI returned an empty response.'];
        }

        return ['ok' => true, 'text' => $text, 'error' => null];
    }

    /**
     * Extract generated text from the provider's JSON response payload.
     *
     * @param array<string, mixed> $data
     */
    private static function extractProviderText(string $provider, array $data): ?string
    {
        if ($provider === 'gemini') {
            $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
            return is_string($text) && trim($text) !== '' ? trim($text) : null;
        }

        if ($provider === 'openai') {
            $text = $data['choices'][0]['message']['content'] ?? null;
            return is_string($text) && trim($text) !== '' ? trim($text) : null;
        }

        return null;
    }

    /**
     * Decode a JSON string only if it represents a JSON object (not scalar/list).
     *
     * @return ?array<string, mixed>
     */
    private static function decodeJsonObject(string $json): ?array
    {
        $trimmed = trim($json);
        if ($trimmed === '' || $trimmed[0] !== '{') {
            return null;
        }

        $decoded = json_decode($trimmed, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return null;
        }

        return $decoded;
    }
}
