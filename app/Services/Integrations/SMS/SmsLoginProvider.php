<?php

namespace App\Services\Integrations\SMS;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class SmsLoginProvider implements SmsProviderInterface
{
    public function name(): string
    {
        return 'smslogin';
    }

    public function isConfigured(): bool
    {
        $cfg = config('integrations.sms.smslogin', []);

        return filled($cfg['username'] ?? '')
            && filled($cfg['api_key'] ?? '')
            && filled($cfg['sender'] ?? '')
            && filled($cfg['template_id'] ?? '')
            && filled($cfg['pe_id'] ?? '');
    }

    public function send(string $phone, string $message, array $context = []): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message_id' => null,
                'http_status' => null,
                'status' => 'skipped',
                'error' => 'SMSLOGIN credentials are incomplete (check SMSLOGIN_USERNAME, API_KEY, SENDER, TEMPLATE_ID, PE_ID).',
            ];
        }

        $cfg = config('integrations.sms.smslogin');
        $digits = preg_replace('/\D/', '', $phone);
        // Indian gateways expect 12-digit 91XXXXXXXXXX without '+'
        $to = strlen($digits) === 10 ? '91' . $digits : $digits;

        $params = [
            'username' => $cfg['username'],
            'apikey' => $cfg['api_key'],
            'sender' => $cfg['sender'],
            'to' => $to,
            'message' => $message,
            'route' => $cfg['route'] ?: '1',
            'template_id' => $context['template_id'] ?? $cfg['template_id'],
            'pe_id' => $cfg['pe_id'],
            'format' => 'json',
        ];

        try {
            $res = Http::timeout((int) config('integrations.sms.timeout', 10))
                ->asForm()
                ->post((string) $cfg['base_url'], $params);
        } catch (ConnectionException $e) {
            return [
                'success' => false,
                'message_id' => null,
                'http_status' => null,
                'status' => 'timeout',
                'error' => 'SMSLOGIN request timed out.',
            ];
        }

        $httpStatus = $res->status();
        if ($httpStatus === 401 || $httpStatus === 403) {
            return [
                'success' => false,
                'message_id' => null,
                'http_status' => $httpStatus,
                'status' => 'unauthorized',
                'error' => 'SMSLOGIN authentication failed.',
            ];
        }
        if ($httpStatus === 429) {
            return [
                'success' => false,
                'message_id' => null,
                'http_status' => $httpStatus,
                'status' => 'rate_limited',
                'error' => 'SMSLOGIN rate limit exceeded.',
            ];
        }

        $json = $res->json();
        $body = is_array($json) ? $json : [];
        $raw = strtolower(trim($res->body()));

        $isOk = $res->successful() && (
            ($body['status'] ?? null) === 'success'
            || ($body['success'] ?? false) === true
            || str_contains($raw, 'success')
            || isset($body['message_id'])
            || isset($body['jobid'])
            || isset($body['msgid'])
        ) && ! str_contains($raw, 'error') && ! str_contains($raw, 'invalid');

        $messageId = (string) ($body['message_id'] ?? $body['jobid'] ?? $body['msgid'] ?? '');

        return [
            'success' => $isOk,
            'message_id' => $messageId !== '' ? $messageId : null,
            'http_status' => $httpStatus,
            'status' => $isOk ? 'sent' : 'failed',
            'error' => $isOk ? null : (string) ($body['message'] ?? $body['error'] ?? "SMSLOGIN rejected request (HTTP {$httpStatus})."),
        ];
    }
}
