<?php

namespace App\Services\Integrations;

use App\Models\IntegrationLog;
use App\Services\Admin\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class IntegrationLogger
{
    private const REDACTED_KEY_PATTERNS = [
        'secret', 'token', 'password', 'api_key', 'apikey', 'authorization',
        'otp', 'code', 'private_key', 'credential', 'signature', 'aadhaar',
        'pan_number', 'card', 'cvv', 'pin', 'bearer',
    ];

    public function __construct(private readonly SettingsService $settings)
    {
    }

    public function isEnabled(string $integration, bool $default = true): bool
    {
        $val = $this->settings->get("integration_{$integration}_enabled");
        if ($val === null) {
            return $default;
        }

        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    public function record(
        string $integration,
        string $operation,
        string $status,
        int $durationMs = 0,
        ?int $httpStatus = null,
        ?string $referenceId = null,
        ?string $errorMessage = null,
        array $metadata = []
    ): void {
        $safeError = $errorMessage ? $this->sanitizeString($errorMessage) : null;
        $safeMeta = $this->sanitizeArray($metadata);

        try {
            IntegrationLog::create([
                'integration' => substr($integration, 0, 50),
                'operation' => substr($operation, 0, 80),
                'reference_id' => $referenceId ? substr($referenceId, 0, 120) : null,
                'http_status' => $httpStatus,
                'status' => substr($status, 0, 30),
                'duration_ms' => max(0, $durationMs),
                'error_message' => $safeError ? mb_substr($safeError, 0, 1000) : null,
                'metadata' => ! empty($safeMeta) ? $safeMeta : null,
                'created_at' => now(),
            ]);

            if ($status === 'success') {
                Cache::put("integration_status:{$integration}:last_success", now()->toIso8601String(), now()->addDays(30));
            } elseif (in_array($status, ['failed', 'unauthorized', 'rate_limited', 'timeout'], true)) {
                Cache::put("integration_status:{$integration}:last_error", [
                    'at' => now()->toIso8601String(),
                    'message' => mb_substr((string) ($safeError ?: $status), 0, 240),
                ], now()->addDays(30));
            }
        } catch (Throwable $e) {
            Log::warning('Failed to persist integration log', [
                'integration' => $integration,
                'operation' => $operation,
                'status' => $status,
            ]);
        }
    }

    public function maskPhone(string $phone): string
    {
        $clean = preg_replace('/\s+/', '', trim($phone));
        $len = strlen($clean);
        if ($len <= 4) {
            return '****';
        }

        return str_repeat('*', max(4, $len - 4)) . substr($clean, -4);
    }

    public function sanitizeArray(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $k = strtolower((string) $key);
            if ($this->shouldRedactKey($k)) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $clean[$key] = $this->sanitizeArray($value);
            } elseif (is_string($value)) {
                $clean[$key] = $this->sanitizeString($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    public function sanitizeString(string $value): string
    {
        // Strip Bearer tokens, long JWTs, and query-string secrets
        $sanitized = preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/=]+/i', 'Bearer [REDACTED]', $value) ?? $value;
        $sanitized = preg_replace('/eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}/', '[REDACTED_JWT]', $sanitized) ?? $sanitized;
        $sanitized = preg_replace('/(api_?key|token|password|secret)=[^&\s]+/i', '$1=[REDACTED]', $sanitized) ?? $sanitized;

        return $sanitized;
    }

    private function shouldRedactKey(string $key): bool
    {
        foreach (self::REDACTED_KEY_PATTERNS as $pattern) {
            if (str_contains($key, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
