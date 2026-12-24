<?php

namespace App\Services\VoiceAssistant\Providers;

use App\Contracts\VoiceAssistant\AiProviderInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiTextProvider implements AiProviderInterface
{
    public function name(): string
    {
        return 'gemini';
    }

    public function model(): string
    {
        return (string) config('voice_assistant.gemini.text_model', 'gemini-3.8-flash');
    }

    public function audioModel(): string
    {
        return (string) config('voice_assistant.gemini.audio_model', $this->model());
    }

    public function isConfigured(): bool
    {
        return trim((string) config('voice_assistant.gemini.api_key', '')) !== '';
    }

    public function generateTurn(string $systemInstruction, array $contents, array $tools = []): array
    {
        $startedAt = hrtime(true);

        if (! $this->isConfigured()) {
            return $this->failure('not_configured', 'MISSING_API_KEY', 'GEMINI_API_KEY is not configured.', $startedAt);
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => (float) config('voice_assistant.gemini.temperature', 0.4),
                'maxOutputTokens' => (int) config('voice_assistant.gemini.max_output_tokens', 450),
            ],
        ];

        // Disable unnecessary deep-thinking latency on Gemini 2.5 Flash conversational/tool turns
        if (str_starts_with($this->model(), 'gemini-2.5-flash')) {
            $payload['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
        }

        if (! empty($tools)) {
            $payload['tools'] = [
                ['functionDeclarations' => $tools],
            ];
            $payload['toolConfig'] = [
                'functionCallingConfig' => ['mode' => 'AUTO'],
            ];
        }

        $response = $this->postToModel($this->model(), $payload);

        if (is_array($response)) {
            return $response;
        }

        $latencyMs = $this->elapsedMs($startedAt);

        if (! $response->successful()) {
            return $this->mapHttpFailure($response, $latencyMs);
        }

        $json = $response->json();
        $usage = is_array($json['usageMetadata'] ?? null) ? $json['usageMetadata'] : [];
        $candidate = $json['candidates'][0] ?? null;
        $content = is_array($candidate['content'] ?? null) ? $candidate['content'] : null;
        $parts = is_array($content['parts'] ?? null) ? $content['parts'] : [];

        $textChunks = [];
        $toolCalls = [];

        foreach ($parts as $part) {
            if (! is_array($part)) {
                continue;
            }
            if (isset($part['text']) && is_string($part['text']) && $part['text'] !== '') {
                $textChunks[] = $part['text'];
            }
            if (isset($part['functionCall']) && is_array($part['functionCall']) && ! empty($part['functionCall']['name'])) {
                $toolCalls[] = [
                    'name' => (string) $part['functionCall']['name'],
                    'args' => is_array($part['functionCall']['args'] ?? null) ? $part['functionCall']['args'] : [],
                ];
            }
        }

        $replyText = trim(implode("\n", $textChunks));

        if ($replyText === '' && empty($toolCalls)) {
            $finishReason = (string) ($candidate['finishReason'] ?? 'UNKNOWN');

            return [
                'ok' => false,
                'text' => null,
                'tool_calls' => [],
                'raw_model_content' => null,
                'input_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
                'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0),
                'latency_ms' => $latencyMs,
                'error_status' => 'error',
                'error_code' => 'EMPTY_RESPONSE_' . $finishReason,
                'error_message' => 'Gemini returned an empty response (finishReason: ' . $finishReason . ').',
                'retry_after' => null,
            ];
        }

        return [
            'ok' => true,
            'text' => $replyText !== '' ? $replyText : null,
            'tool_calls' => $toolCalls,
            'raw_model_content' => $content,
            'input_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
            'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0),
            'latency_ms' => $latencyMs,
            'error_status' => null,
            'error_code' => null,
            'error_message' => null,
            'retry_after' => null,
        ];
    }

    /**
     * Stream a Gemini turn via Server-Sent Events (streamGenerateContent?alt=sse).
     * Invokes $onTextChunk(string $delta) immediately as text tokens arrive.
     * Function calls are accumulated cleanly and returned once the stream completes.
     *
     * @param  array<int, array<string, mixed>>  $contents
     * @param  array<int, array<string, mixed>>  $tools
     * @param  callable(string):void  $onTextChunk
     * @return array<string, mixed>
     */
    public function streamTurn(string $systemInstruction, array $contents, array $tools, callable $onTextChunk): array
    {
        $startedAt = hrtime(true);

        if (! $this->isConfigured()) {
            return $this->failure('not_configured', 'MISSING_API_KEY', 'GEMINI_API_KEY is not configured.', $startedAt);
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => (float) config('voice_assistant.gemini.temperature', 0.4),
                'maxOutputTokens' => (int) config('voice_assistant.gemini.max_output_tokens', 200),
            ],
        ];

        if (str_starts_with($this->model(), 'gemini-2.5-flash')) {
            $payload['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
        }

        if (! empty($tools)) {
            $payload['tools'] = [
                ['functionDeclarations' => $tools],
            ];
            $payload['toolConfig'] = [
                'functionCallingConfig' => ['mode' => 'AUTO'],
            ];
        }

        $baseUrl = (string) config('voice_assistant.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        $apiKey = (string) config('voice_assistant.gemini.api_key', '');
        $timeout = max(5, (int) config('voice_assistant.gemini.timeout_seconds', 25));
        $connectTimeout = max(5, (int) config('voice_assistant.gemini.connect_timeout_seconds', 15));
        $url = "{$baseUrl}/models/{$this->model()}:streamGenerateContent?alt=sse";

        $sseBuffer = '';
        $textChunks = [];
        $toolCalls = [];
        $modelParts = [];
        $usage = [];
        $rawErrorBody = '';
        $ttftMs = null;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_HTTPHEADER => [
                'x-goog-api-key: ' . $apiKey,
                'Content-Type: application/json',
                'Accept: text/event-stream',
            ],
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (
                &$sseBuffer,
                &$textChunks,
                &$toolCalls,
                &$modelParts,
                &$usage,
                &$rawErrorBody,
                &$ttftMs,
                $startedAt,
                $onTextChunk
            ): int {
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($httpCode >= 400) {
                    if (strlen($rawErrorBody) < 1000) {
                        $rawErrorBody .= $chunk;
                    }
                    return strlen($chunk);
                }

                $sseBuffer .= $chunk;
                while (($pos = strpos($sseBuffer, "\n")) !== false) {
                    $line = trim(substr($sseBuffer, 0, $pos));
                    $sseBuffer = substr($sseBuffer, $pos + 1);
                    if (! str_starts_with($line, 'data:')) {
                        continue;
                    }
                    $jsonStr = trim(substr($line, 5));
                    if ($jsonStr === '' || $jsonStr === '[DONE]') {
                        continue;
                    }
                    $json = json_decode($jsonStr, true);
                    if (! is_array($json)) {
                        continue;
                    }
                    if (is_array($json['usageMetadata'] ?? null)) {
                        $usage = $json['usageMetadata'];
                    }
                    $parts = $json['candidates'][0]['content']['parts'] ?? [];
                    if (! is_array($parts)) {
                        continue;
                    }
                    foreach ($parts as $part) {
                        if (! is_array($part)) {
                            continue;
                        }
                        if (isset($part['text']) && is_string($part['text']) && $part['text'] !== '') {
                            if ($ttftMs === null) {
                                $ttftMs = $this->elapsedMs($startedAt);
                            }
                            $textChunks[] = $part['text'];
                            $modelParts[] = $part;
                            $onTextChunk($part['text']);
                        }
                        if (isset($part['functionCall']) && is_array($part['functionCall']) && ! empty($part['functionCall']['name'])) {
                            $toolCalls[] = [
                                'name' => (string) $part['functionCall']['name'],
                                'args' => is_array($part['functionCall']['args'] ?? null) ? $part['functionCall']['args'] : [],
                            ];
                            $modelParts[] = $part;
                        }
                    }
                }

                return strlen($chunk);
            },
        ]);

        curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $latencyMs = $this->elapsedMs($startedAt);

        if ($curlErrno !== 0) {
            $status = in_array($curlErrno, [CURLE_OPERATION_TIMEDOUT, CURLE_COULDNT_CONNECT], true) ? 'timeout' : 'error';

            return $this->failure($status, 'CONNECTION_TIMEOUT', 'Gemini stream error: ' . mb_substr($curlError, 0, 180), $startedAt);
        }

        if ($httpStatus >= 400) {
            $errJson = json_decode($rawErrorBody, true);
            $apiMsg = mb_substr(trim((string) ($errJson['error']['message'] ?? $rawErrorBody)), 0, 260);
            if ($httpStatus === 429) {
                return [
                    'ok' => false,
                    'text' => null,
                    'tool_calls' => [],
                    'raw_model_content' => null,
                    'input_tokens' => 0,
                    'output_tokens' => 0,
                    'latency_ms' => $latencyMs,
                    'ttft_ms' => $ttftMs,
                    'error_status' => 'rate_limited',
                    'error_code' => 'HTTP_429',
                    'error_message' => $apiMsg ?: 'Rate limit exceeded.',
                    'retry_after' => 15,
                ];
            }

            return $this->failure('error', 'HTTP_' . $httpStatus, $apiMsg ?: 'Gemini stream HTTP ' . $httpStatus, $startedAt);
        }

        $replyText = trim(implode('', $textChunks));
        if ($replyText === '' && empty($toolCalls)) {
            return $this->failure('error', 'EMPTY_RESPONSE', 'Gemini stream returned no text or tool call.', $startedAt);
        }

        return [
            'ok' => true,
            'text' => $replyText !== '' ? $replyText : null,
            'tool_calls' => $toolCalls,
            'raw_model_content' => ['role' => 'model', 'parts' => $modelParts],
            'input_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
            'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0),
            'latency_ms' => $latencyMs,
            'ttft_ms' => $ttftMs,
            'error_status' => null,
            'error_code' => null,
            'error_message' => null,
            'retry_after' => null,
        ];
    }

    public function transcribeAudio(string $binaryAudio, string $mimeType, string $languageHint = 'auto'): array
    {
        $startedAt = hrtime(true);

        if (! $this->isConfigured()) {
            return $this->audioFailure('not_configured', 'MISSING_API_KEY', 'GEMINI_API_KEY is not configured.', $startedAt);
        }

        $hintText = match ($languageHint) {
            'hi-IN' => 'The speaker is likely speaking Hindi (hi-IN) or Hinglish. Transcribe accurately in Devanagari script (keep brand/product/technical terms intact).',
            'te-IN' => 'The speaker is likely speaking Telugu (te-IN) or Teluglish. Transcribe accurately in Telugu script (keep brand/product/technical terms intact).',
            'ta-IN' => 'The speaker is likely speaking Tamil (ta-IN) or Tanglish. Transcribe accurately in Tamil script (keep brand/product/technical terms intact).',
            'en-IN' => 'The speaker is likely speaking Indian English (en-IN). Transcribe accurately in Latin script.',
            default => 'The speaker may speak English, Hindi, Telugu, or Tamil (including mixed-language Indian speech). Transcribe faithfully in the spoken language script.',
        };

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        [
                            'text' => $hintText . ' Return ONLY the raw spoken transcript text with no extra explanation, quotes, or markdown. If no speech is audible, return an empty string.',
                        ],
                        [
                            'inlineData' => [
                                'mimeType' => $mimeType,
                                'data' => base64_encode($binaryAudio),
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.0,
                'maxOutputTokens' => 256,
            ],
        ];

        $response = $this->postToModel($this->audioModel(), $payload);
        if (is_array($response)) {
            return [
                'ok' => false,
                'text' => null,
                'detected_language' => null,
                'input_tokens' => 0,
                'output_tokens' => 0,
                'latency_ms' => $response['latency_ms'],
                'error_status' => $response['error_status'],
                'error_code' => $response['error_code'],
                'error_message' => $response['error_message'],
                'retry_after' => $response['retry_after'],
            ];
        }

        $latencyMs = $this->elapsedMs($startedAt);

        if (! $response->successful()) {
            $mapped = $this->mapHttpFailure($response, $latencyMs);

            return [
                'ok' => false,
                'text' => null,
                'detected_language' => null,
                'input_tokens' => 0,
                'output_tokens' => 0,
                'latency_ms' => $latencyMs,
                'error_status' => $mapped['error_status'],
                'error_code' => $mapped['error_code'],
                'error_message' => $mapped['error_message'],
                'retry_after' => $mapped['retry_after'],
            ];
        }

        $json = $response->json();
        $usage = is_array($json['usageMetadata'] ?? null) ? $json['usageMetadata'] : [];
        $text = trim((string) ($json['candidates'][0]['content']['parts'][0]['text'] ?? ''));

        return [
            'ok' => true,
            'text' => $text,
            'detected_language' => null,
            'input_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
            'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0),
            'latency_ms' => $latencyMs,
            'error_status' => null,
            'error_code' => null,
            'error_message' => null,
            'retry_after' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return Response|array<string, mixed>
     */
    private function postToModel(string $model, array $payload): Response|array
    {
        $startedAt = hrtime(true);
        $baseUrl = (string) config('voice_assistant.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        $apiKey = (string) config('voice_assistant.gemini.api_key', '');
        $timeout = max(5, (int) config('voice_assistant.gemini.timeout_seconds', 25));
        $connectTimeout = max(5, (int) config('voice_assistant.gemini.connect_timeout_seconds', 15));
        $maxRetries = max(0, min(2, (int) config('voice_assistant.gemini.max_retries', 1)));
        $url = "{$baseUrl}/models/{$model}:generateContent";

        $lastException = null;

        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            try {
                return Http::withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->post($url, $payload);
            } catch (ConnectionException $e) {
                $lastException = $e;
                if ($attempt < $maxRetries) {
                    usleep(250_000);
                    continue;
                }
            } catch (Throwable $e) {
                return $this->failure('error', 'TRANSPORT_ERROR', 'Gemini transport error: ' . mb_substr($e->getMessage(), 0, 200), $startedAt);
            }
        }

        return $this->failure(
            'timeout',
            'CONNECTION_TIMEOUT',
            'Gemini request timed out: ' . mb_substr($lastException?->getMessage() ?? 'Unknown timeout', 0, 200),
            $startedAt
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function mapHttpFailure(Response $response, int $latencyMs): array
    {
        $status = $response->status();
        $apiMessage = (string) ($response->json('error.message') ?? $response->body());
        $apiMessage = mb_substr(trim($apiMessage), 0, 300);

        $retryAfterHeader = $response->header('Retry-After');
        $retryAfter = is_numeric($retryAfterHeader) ? (int) $retryAfterHeader : null;

        if ($status === 429) {
            return [
                'ok' => false,
                'text' => null,
                'tool_calls' => [],
                'raw_model_content' => null,
                'input_tokens' => 0,
                'output_tokens' => 0,
                'latency_ms' => $latencyMs,
                'error_status' => 'rate_limited',
                'error_code' => 'HTTP_429',
                'error_message' => $apiMessage ?: 'Rate limit exceeded.',
                'retry_after' => $retryAfter ?? 15,
            ];
        }

        return [
            'ok' => false,
            'text' => null,
            'tool_calls' => [],
            'raw_model_content' => null,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'latency_ms' => $latencyMs,
            'error_status' => 'error',
            'error_code' => 'HTTP_' . $status,
            'error_message' => $apiMessage ?: 'Gemini API returned HTTP ' . $status,
            'retry_after' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(string $errorStatus, string $code, string $message, int $startedAt): array
    {
        return [
            'ok' => false,
            'text' => null,
            'tool_calls' => [],
            'raw_model_content' => null,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'latency_ms' => $this->elapsedMs($startedAt),
            'error_status' => $errorStatus,
            'error_code' => $code,
            'error_message' => $message,
            'retry_after' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function audioFailure(string $errorStatus, string $code, string $message, int $startedAt): array
    {
        return [
            'ok' => false,
            'text' => null,
            'detected_language' => null,
            'input_tokens' => 0,
            'output_tokens' => 0,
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
