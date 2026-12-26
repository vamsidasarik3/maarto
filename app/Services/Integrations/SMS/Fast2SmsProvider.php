<?php

namespace App\Services\Integrations\SMS;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class Fast2SmsProvider implements SmsProviderInterface
{
    public function name(): string
    {
        return 'fast2sms';
    }

    public function isConfigured(): bool
    {
        return filled(config('integrations.sms.fast2sms.api_key'));
    }

    public function send(string $phone, string $message, array $context = []): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message_id' => null,
                'http_status' => null,
                'status' => 'skipped',
                'error' => 'FAST2SMS_API_KEY is not configured.',
            ];
        }

        $cfg = config('integrations.sms.fast2sms');
        $digits = preg_replace('/\D/', '', $phone);
        $number = strlen($digits) > 10 ? substr($digits, -10) : $digits;

        $route = (string) ($context['route'] ?? $cfg['route'] ?? 'dlt');

        if ($route === 'otp' && ! empty($context['otp'])) {
            $payload = [
                'route' => 'otp',
                'variables_values' => (string) $context['otp'],
                'numbers' => $number,
            ];
        } elseif ($route === 'dlt' && ! empty($cfg['sender_id']) && ! empty($cfg['message_id'])) {
            $payload = [
                'route' => 'dlt',
                'sender_id' => (string) $cfg['sender_id'],
                'message' => (string) ($context['fast2sms_message_id'] ?? $cfg['message_id']),
                'variables_values' => (string) ($context['variables_values'] ?? $context['otp'] ?? ''),
                'numbers' => $number,
            ];
        } else {
            // Quick transactional fallback only when explicitly requested/missing DLT message ID
            $payload = [
                'route' => 'q',
                'message' => $message,
                'language' => 'english',
                'numbers' => $number,
            ];
        }

        try {
            $res = Http::timeout((int) config('integrations.sms.timeout', 10))
                ->withHeaders([
                    'Authorization' => (string) $cfg['api_key'],
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                ->post((string) $cfg['base_url'], $payload);
        } catch (ConnectionException $e) {
            return [
                'success' => false,
                'message_id' => null,
                'http_status' => null,
                'status' => 'timeout',
                'error' => 'Fast2SMS request timed out.',
            ];
        }

        $httpStatus = $res->status();
        if ($httpStatus === 401 || $httpStatus === 403) {
            return [
                'success' => false,
                'message_id' => null,
                'http_status' => $httpStatus,
                'status' => 'unauthorized',
                'error' => 'Fast2SMS authentication failed.',
            ];
        }
        if ($httpStatus === 429) {
            return [
                'success' => false,
                'message_id' => null,
                'http_status' => $httpStatus,
                'status' => 'rate_limited',
                'error' => 'Fast2SMS rate limit exceeded.',
            ];
        }

        $body = $res->json();
        if (! is_array($body)) {
            return [
                'success' => false,
                'message_id' => null,
                'http_status' => $httpStatus,
                'status' => 'failed',
                'error' => "Fast2SMS returned an invalid response (HTTP {$httpStatus}).",
            ];
        }

        $isOk = $res->successful() && ($body['return'] ?? false) === true;
        $errMsg = null;
        if (! $isOk) {
            $rawMsg = $body['message'] ?? 'Fast2SMS delivery failed.';
            $errMsg = is_array($rawMsg) ? implode('; ', $rawMsg) : (string) $rawMsg;
        }

        return [
            'success' => $isOk,
            'message_id' => isset($body['request_id']) ? (string) $body['request_id'] : null,
            'http_status' => $httpStatus,
            'status' => $isOk ? 'sent' : 'failed',
            'error' => $errMsg,
        ];
    }
}
