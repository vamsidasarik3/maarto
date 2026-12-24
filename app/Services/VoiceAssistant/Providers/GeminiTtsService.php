<?php

namespace App\Services\VoiceAssistant\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiTtsService
{
    public function model(): string
    {
        return (string) config('voice_assistant.tts.model', 'gemini-2.5-flash-preview-tts');
    }

    public function voiceName(): string
    {
        return (string) config('voice_assistant.tts.voice_name', 'Kore');
    }

    public function isConfigured(): bool
    {
        return trim((string) config('voice_assistant.gemini.api_key', '')) !== '';
    }

    /**
     * Synthesize spoken audio using Google Gemini TTS and return standard RIFF/WAVE bytes.
     *
     * @return array{
     *   ok: bool,
     *   wav: ?string,
     *   mime: string,
     *   latency_ms: int,
     *   input_tokens: int,
     *   output_tokens: int,
     *   error_status: ?string,
     *   error_code: ?string,
     *   error_message: ?string,
     *   retry_after: ?int
     * }
     */
    public function synthesize(string $text, string $bcp47 = 'en-IN'): array
    {
        $startedAt = hrtime(true);

        if (! $this->isConfigured()) {
            return $this->failure('not_configured', 'MISSING_API_KEY', 'GEMINI_API_KEY is not configured.', $startedAt);
        }

        $cleanText = $this->sanitizeForSpeech($text);
        if ($cleanText === '') {
            return $this->failure('error', 'EMPTY_TTS_TEXT', 'No speakable text provided.', $startedAt);
        }

        $baseUrl = (string) config('voice_assistant.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        $apiKey = (string) config('voice_assistant.gemini.api_key', '');
        $timeout = max(8, (int) config('voice_assistant.tts.timeout_seconds', 25));
        $connectTimeout = max(5, (int) config('voice_assistant.gemini.connect_timeout_seconds', 15));
        $url = "{$baseUrl}/models/{$this->model()}:generateContent";

        $promptPrefixes = [
            "Read the following text aloud naturally and warmly in {$this->languageLabel($bcp47)}, without adding or removing any words:\n\n",
            "Say aloud: ",
        ];

        $response = null;
        $lastException = null;
        $inline = null;
        $usage = [];
        $finalLatencyMs = 0;

        foreach ($promptPrefixes as $idx => $prefix) {
            $payload = [
                'contents' => [
                    [
                        'parts' => [['text' => $prefix . $cleanText]],
                    ],
                ],
                'generationConfig' => [
                    'responseModalities' => ['AUDIO'],
                    'speechConfig' => [
                        'voiceConfig' => [
                            'prebuiltVoiceConfig' => [
                                'voiceName' => $this->voiceName(),
                            ],
                        ],
                    ],
                ],
            ];

            $response = null;
            for ($attempt = 0; $attempt <= 1; $attempt++) {
                try {
                    $response = Http::withHeaders([
                        'x-goog-api-key' => $apiKey,
                        'Content-Type' => 'application/json',
                    ])
                        ->withOptions(['force_ip_resolve' => 'v4'])
                        ->timeout($timeout)
                        ->connectTimeout($connectTimeout)
                        ->post($url, $payload);
                    break;
                } catch (ConnectionException $e) {
                    $lastException = $e;
                    if ($attempt === 0) {
                        usleep(200_000);
                        continue;
                    }
                } catch (Throwable $e) {
                    return $this->failure('error', 'TRANSPORT_ERROR', 'TTS transport error: ' . mb_substr($e->getMessage(), 0, 180), $startedAt);
                }
            }

            if ($response === null) {
                return $this->failure(
                    'timeout',
                    'CONNECTION_TIMEOUT',
                    'Gemini TTS timed out: ' . mb_substr($lastException?->getMessage() ?? 'Unknown timeout', 0, 180),
                    $startedAt
                );
            }

            $finalLatencyMs = $this->elapsedMs($startedAt);

            if (! $response->successful()) {
                $status = $response->status();
                $retryHeader = $response->header('Retry-After');
                $retryAfter = is_numeric($retryHeader) ? (int) $retryHeader : null;
                $errMsg = mb_substr(trim((string) ($response->json('error.message') ?? $response->body())), 0, 260);

                if ($status === 429) {
                    return $this->failure('rate_limited', 'HTTP_429', $errMsg ?: 'TTS rate limit exceeded.', $startedAt, $retryAfter ?? 15);
                }

                return $this->failure('error', 'HTTP_' . $status, $errMsg ?: 'Gemini TTS returned HTTP ' . $status, $startedAt);
            }

            $json = $response->json();
            $usage = is_array($json['usageMetadata'] ?? null) ? $json['usageMetadata'] : [];
            $parts = $json['candidates'][0]['content']['parts'] ?? [];
            if (is_array($parts)) {
                foreach ($parts as $part) {
                    if (is_array($part) && is_array($part['inlineData'] ?? null) && ! empty($part['inlineData']['data'])) {
                        $inline = $part['inlineData'];
                        break;
                    }
                }
            }

            if ($inline !== null) {
                break;
            }

            // If Gemini returned empty audio on first phrasing, retry once with the compact fallback prompt
            if ($idx === 0) {
                continue;
            }
        }

        $base64 = is_array($inline) ? ($inline['data'] ?? '') : '';
        $mime = is_array($inline) ? (string) ($inline['mimeType'] ?? 'audio/L16;codec=pcm;rate=24000') : '';

        if (! is_string($base64) || $base64 === '') {
            $finishReason = (string) ($response?->json('candidates.0.finishReason') ?? 'UNKNOWN');

            return $this->failure('error', 'EMPTY_AUDIO', 'Gemini TTS did not return audio data (finishReason: ' . $finishReason . ').', $startedAt);
        }

        $rawBytes = base64_decode($base64, true);
        if ($rawBytes === false || $rawBytes === '') {
            return $this->failure('error', 'INVALID_AUDIO_DATA', 'Gemini TTS returned invalid base64 audio.', $startedAt);
        }

        // Convert raw linear PCM (audio/L16;rate=24000) to standard RIFF/WAVE for native browser decoding
        $lowerMime = strtolower($mime);
        if (str_contains($lowerMime, 'wav')) {
            $wavBytes = $rawBytes;
        } else {
            $sampleRate = 24000;
            if (preg_match('/rate=(\d{4,6})/i', $mime, $m)) {
                $sampleRate = max(8000, min(48000, (int) $m[1]));
            }
            $wavBytes = $this->wrapPcmInWav($rawBytes, $sampleRate, 1, 16);
        }

        return [
            'ok' => true,
            'wav' => $wavBytes,
            'mime' => 'audio/wav',
            'latency_ms' => $finalLatencyMs,
            'input_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
            'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0),
            'error_status' => null,
            'error_code' => null,
            'error_message' => null,
            'retry_after' => null,
        ];
    }

    private function languageLabel(string $bcp47): string
    {
        return match ($bcp47) {
            'hi-IN' => 'Hindi',
            'te-IN' => 'Telugu',
            'ta-IN' => 'Tamil',
            default => 'Indian English',
        };
    }

    /**
     * Strip markdown, bullets, and raw URLs so spoken output sounds natural.
     */
    public function sanitizeForSpeech(string $text): string
    {
        $clean = strip_tags($text);
        $clean = preg_replace('~https?://\S+~i', '', $clean) ?? $clean;
        $clean = preg_replace('/[*_`#>~]+/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Wrap signed 16-bit little-endian mono PCM in a standard 44-byte RIFF/WAVE header.
     */
    public function wrapPcmInWav(string $pcm, int $sampleRate = 24000, int $channels = 1, int $bitsPerSample = 16): string
    {
        $byteRate = $sampleRate * $channels * ($bitsPerSample >> 3);
        $blockAlign = $channels * ($bitsPerSample >> 3);
        $dataSize = strlen($pcm);

        $header = pack(
            'a4Va4a4VvvVVvva4V',
            'RIFF',
            36 + $dataSize,
            'WAVE',
            'fmt ',
            16,
            1, // PCM format
            $channels,
            $sampleRate,
            $byteRate,
            $blockAlign,
            $bitsPerSample,
            'data',
            $dataSize
        );

        return $header . $pcm;
    }

    /**
     * @return array{
     *   ok: bool,
     *   wav: ?string,
     *   mime: string,
     *   latency_ms: int,
     *   input_tokens: int,
     *   output_tokens: int,
     *   error_status: ?string,
     *   error_code: ?string,
     *   error_message: ?string,
     *   retry_after: ?int
     * }
     */
    private function failure(string $status, string $code, string $message, int $startedAt, ?int $retryAfter = null): array
    {
        return [
            'ok' => false,
            'wav' => null,
            'mime' => 'audio/wav',
            'latency_ms' => $this->elapsedMs($startedAt),
            'input_tokens' => 0,
            'output_tokens' => 0,
            'error_status' => $status,
            'error_code' => $code,
            'error_message' => $message,
            'retry_after' => $retryAfter,
        ];
    }

    private function elapsedMs(int $startedAtNs): int
    {
        return (int) max(0, round((hrtime(true) - $startedAtNs) / 1_000_000));
    }
}
