<?php

namespace App\Services\VoiceAssistant\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiLiveTokenProvider
{
    public function name(): string
    {
        return 'gemini_live';
    }

    public function model(): string
    {
        return (string) config('voice_assistant.gemini.live_model', 'gemini-3.8-live');
    }

    public function isConfigured(): bool
    {
        return trim((string) config('voice_assistant.gemini.api_key', '')) !== '';
    }

    /**
     * Mint a single-use, short-lived, constrained ephemeral auth token for
     * BidiGenerateContentConstrained directly from the Laravel backend.
     * The permanent GEMINI_API_KEY never leaves the server.
     *
     * @param  array<int, array<string, mixed>>  $toolDeclarations
     * @return array{
     *     ok: bool,
     *     token: ?string,
     *     ws_url: ?string,
     *     setup: array<string, mixed>|null,
     *     new_session_expires_at: ?string,
     *     expires_at: ?string,
     *     latency_ms: int,
     *     error_status: ?string,
     *     error_code: ?string,
     *     error_message: ?string,
     *     retry_after: ?int
     * }
     */
    public function mintToken(
        string $systemInstruction,
        array $toolDeclarations = [],
        ?string $resumptionHandle = null
    ): array {
        $startedAt = hrtime(true);

        if (! $this->isConfigured()) {
            return $this->failure('not_configured', 'MISSING_API_KEY', 'GEMINI_API_KEY is not configured.', $startedAt);
        }

        $baseUrl = rtrim((string) config('voice_assistant.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $apiKey = (string) config('voice_assistant.gemini.api_key', '');
        $timeout = max(5, min(20, (int) config('voice_assistant.gemini.timeout_seconds', 15)));
        $newSessionTtl = max(30, min(300, (int) config('voice_assistant.live.new_session_ttl_seconds', 60)));
        $sessionTtl = max(300, min(7200, (int) config('voice_assistant.live.session_ttl_seconds', 1800)));
        $voiceName = (string) config('voice_assistant.live.voice_name', 'Kore');
        $modelResource = str_starts_with($this->model(), 'models/') ? $this->model() : 'models/' . $this->model();

        $now = now()->utc();
        $newSessionExpiresAt = $now->copy()->addSeconds($newSessionTtl)->toIso8601ZuluString();
        $expiresAt = $now->copy()->addSeconds($sessionTtl)->toIso8601ZuluString();

        $setup = [
            'model' => $modelResource,
            'generationConfig' => [
                'responseModalities' => ['AUDIO'],
                'speechConfig' => [
                    'voiceConfig' => [
                        'prebuiltVoiceConfig' => [
                            'voiceName' => $voiceName,
                        ],
                    ],
                ],
                'temperature' => (float) config('voice_assistant.gemini.temperature', 0.4),
            ],
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'inputAudioTranscription' => new \stdClass(),
            'outputAudioTranscription' => new \stdClass(),
            'realtimeInputConfig' => [
                'automaticActivityDetection' => [
                    'disabled' => false,
                    'silenceDurationMs' => max(500, min(800, (int) config('voice_assistant.live.silence_duration_ms', 650))),
                ],
            ],
            'contextWindowCompression' => [
                'slidingWindow' => new \stdClass(),
            ],
            'sessionResumption' => $resumptionHandle
                ? ['handle' => $resumptionHandle]
                : new \stdClass(),
        ];

        if (! empty($toolDeclarations)) {
            $setup['tools'] = [
                ['functionDeclarations' => $toolDeclarations],
            ];
        }

        // Constrain the ephemeral token server-side so browsers cannot tamper with model/prompt/tools
        $requestBody = [
            'uses' => 1,
            'expireTime' => $expiresAt,
            'newSessionExpireTime' => $newSessionExpiresAt,
            'bidiGenerateContentSetup' => $setup,
        ];

        $host = parse_url($baseUrl, PHP_URL_HOST) ?: 'generativelanguage.googleapis.com';
        $curlStats = [];
        $curlOpts = [
            'force_ip_resolve' => 'v4',
            'curl' => [
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_DNS_CACHE_TIMEOUT => 300,
            ],
            'on_stats' => function (\GuzzleHttp\TransferStats $stats) use (&$curlStats): void {
                $hs = $stats->getHandlerStats();
                $curlStats[] = [
                    'primary_ip' => $hs['primary_ip'] ?? null,
                    'http_code' => $hs['http_code'] ?? null,
                    'namelookup_ms' => isset($hs['namelookup_time']) ? round($hs['namelookup_time'] * 1000, 1) : null,
                    'connect_ms' => isset($hs['connect_time']) ? round($hs['connect_time'] * 1000, 1) : null,
                    'tls_ms' => isset($hs['appconnect_time']) ? round($hs['appconnect_time'] * 1000, 1) : null,
                    'total_ms' => isset($hs['total_time']) ? round($hs['total_time'] * 1000, 1) : null,
                    'error' => $stats->getHandlerErrorData() ?: null,
                ];
            },
        ];
        // Cache resolved IPv4 briefly to bypass sporadic 4-75s Windows DNS lookup stalls
        $cachedIp = \Illuminate\Support\Facades\Cache::remember("maarto_va_ipv4_{$host}", 600, function () use ($host) {
            $ip = @gethostbyname($host);
            return ($ip && $ip !== $host && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) ? $ip : null;
        });
        if (is_string($cachedIp) && $cachedIp !== '') {
            $curlOpts['curl'][CURLOPT_RESOLVE] = ["{$host}:443:{$cachedIp}"];
        }

        $response = null;
        $lastException = null;
        for ($attempt = 0; $attempt <= 1; $attempt++) {
            try {
                $response = Http::withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                    ->withOptions($curlOpts)
                    ->timeout(min(12, $timeout))
                    ->connectTimeout(6)
                    ->post("{$baseUrl}/auth_tokens", $requestBody);
                break;
            } catch (ConnectionException $e) {
                $lastException = $e;
                \Illuminate\Support\Facades\Log::warning('GEMINI_LIVE_TOKEN_EXCEPTION', [
                    'attempt' => $attempt + 1,
                    'exception_class' => $e::class,
                    'message' => mb_substr($e->getMessage(), 0, 220),
                    'cached_ip_used' => $cachedIp,
                    'curl_stats' => $curlStats,
                ]);
                // Evict cached IP in case Google rotated endpoint IP
                \Illuminate\Support\Facades\Cache::forget("maarto_va_ipv4_{$host}");
                unset($curlOpts['curl'][CURLOPT_RESOLVE]);
                if ($attempt === 0) {
                    continue;
                }
            } catch (Throwable $e) {
                $fail = $this->failure('error', 'TRANSPORT_ERROR', 'Live token transport error: ' . mb_substr($e->getMessage(), 0, 180), $startedAt);
                $fail['curl_stats'] = $curlStats;
                $fail['exception_class'] = $e::class;

                return $fail;
            }
        }

        if ($response === null) {
            $fail = $this->failure('timeout', 'CONNECTION_TIMEOUT', 'Live token request timed out: ' . mb_substr($lastException?->getMessage() ?? 'Unknown timeout', 0, 180), $startedAt);
            $fail['curl_stats'] = $curlStats;
            $fail['exception_class'] = $lastException ? $lastException::class : null;

            return $fail;
        }

        $latencyMs = $this->elapsedMs($startedAt);

        if (! $response->successful()) {
            $status = $response->status();
            $apiMsg = mb_substr(trim((string) ($response->json('error.message') ?? $response->body())), 0, 300);
            $retryAfterHeader = $response->header('Retry-After');
            $retryAfter = is_numeric($retryAfterHeader) ? (int) $retryAfterHeader : null;

            return [
                'ok' => false,
                'token' => null,
                'ws_url' => null,
                'setup' => null,
                'new_session_expires_at' => null,
                'expires_at' => null,
                'latency_ms' => $latencyMs,
                'error_status' => $status === 429 ? 'rate_limited' : 'error',
                'error_code' => 'HTTP_' . $status,
                'error_message' => $apiMsg ?: 'auth_tokens endpoint returned HTTP ' . $status,
                'retry_after' => $status === 429 ? ($retryAfter ?? 15) : null,
            ];
        }

        $tokenName = trim((string) ($response->json('name') ?? ''));
        if ($tokenName === '') {
            return [
                'ok' => false,
                'token' => null,
                'ws_url' => null,
                'setup' => null,
                'new_session_expires_at' => null,
                'expires_at' => null,
                'latency_ms' => $latencyMs,
                'error_status' => 'error',
                'error_code' => 'MISSING_TOKEN_NAME',
                'error_message' => 'Gemini auth_tokens response did not include a token name.',
                'retry_after' => null,
            ];
        }

        $wsUrl = (string) config(
            'voice_assistant.live.ws_url',
            'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained'
        );

        return [
            'ok' => true,
            'token' => $tokenName,
            'ws_url' => $wsUrl,
            'setup' => [
                'model' => $modelResource,
                'sessionResumption' => $resumptionHandle ? ['handle' => $resumptionHandle] : new \stdClass(),
            ],
            'new_session_expires_at' => $newSessionExpiresAt,
            'expires_at' => $expiresAt,
            'latency_ms' => $latencyMs,
            'error_status' => null,
            'error_code' => null,
            'error_message' => null,
            'retry_after' => null,
            'curl_stats' => $curlStats,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(string $errorStatus, string $code, string $message, int $startedAt): array
    {
        return [
            'ok' => false,
            'token' => null,
            'ws_url' => null,
            'setup' => null,
            'new_session_expires_at' => null,
            'expires_at' => null,
            'latency_ms' => $this->elapsedMs($startedAt),
            'error_status' => $errorStatus,
            'error_code' => $code,
            'error_message' => $message,
            'retry_after' => null,
        ];
    }

    private function elapsedMs(int $startedAtNs): int
    {
        return (int) max(0, round((hrtime(true) - $startedAtNs) / 1_000_000));
    }
}
