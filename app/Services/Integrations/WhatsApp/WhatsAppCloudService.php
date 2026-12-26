<?php

namespace App\Services\Integrations\WhatsApp;

use App\Jobs\Integrations\SendWhatsAppTemplateJob;
use App\Models\User;
use App\Models\WhatsAppMessageLog;
use App\Services\Integrations\IntegrationLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class WhatsAppCloudService
{
    public function __construct(private readonly IntegrationLogger $logger)
    {
    }

    public function isConfigured(): bool
    {
        return filled(config('integrations.whatsapp.access_token'))
            && filled(config('integrations.whatsapp.phone_number_id'));
    }

    public function queueTemplate(
        string $phone,
        string $templateKey,
        array $bodyParameters = [],
        ?User $user = null,
        string $language = 'en',
        bool $hasConsent = true
    ): ?WhatsAppMessageLog {
        $templateName = (string) (config("integrations.whatsapp.templates.{$templateKey}") ?: $templateKey);
        $masked = $this->logger->maskPhone($phone);

        if (! $hasConsent || ($user && ! $this->userAllowsWhatsApp($user))) {
            return WhatsAppMessageLog::create([
                'user_id' => $user?->id,
                'direction' => 'outbound',
                'phone_masked' => $masked,
                'template_name' => $templateName,
                'status' => 'failed',
                'error_message' => 'Customer has not opted in to WhatsApp notifications.',
            ]);
        }

        $log = WhatsAppMessageLog::create([
            'user_id' => $user?->id,
            'direction' => 'outbound',
            'phone_masked' => $masked,
            'template_name' => $templateName,
            'status' => 'queued',
            'payload_summary' => ['param_count' => count($bodyParameters), 'language' => $language],
        ]);

        SendWhatsAppTemplateJob::dispatch($phone, $templateName, $bodyParameters, $language, $log->id);

        return $log;
    }

    /**
     * @return array{success: bool, wamid: ?string, status: string, error: ?string}
     */
    public function sendTemplate(
        string $phone,
        string $templateName,
        array $bodyParameters = [],
        string $language = 'en',
        ?int $logId = null
    ): array {
        if (! $this->logger->isEnabled('whatsapp', true)) {
            $this->updateLog($logId, ['status' => 'failed', 'error_message' => 'WhatsApp integration is disabled.']);

            return ['success' => false, 'wamid' => null, 'status' => 'skipped', 'error' => 'WhatsApp integration is disabled.'];
        }

        if (! $this->isConfigured()) {
            $this->updateLog($logId, ['status' => 'failed', 'error_message' => 'WhatsApp Cloud API credentials are missing.']);

            return ['success' => false, 'wamid' => null, 'status' => 'skipped', 'error' => 'WhatsApp Cloud API credentials are not configured.'];
        }

        $to = preg_replace('/\D/', '', $phone);
        if (strlen($to) === 10) {
            $to = '91' . $to;
        }

        $version = (string) config('integrations.whatsapp.graph_version', 'v21.0');
        $phoneNumberId = (string) config('integrations.whatsapp.phone_number_id');
        $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";

        $components = [];
        if (! empty($bodyParameters)) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    fn ($val) => ['type' => 'text', 'text' => (string) $val],
                    array_values($bodyParameters)
                ),
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => ['code' => $language],
                'components' => $components,
            ],
        ];

        $started = microtime(true);
        try {
            $res = Http::timeout((int) config('integrations.whatsapp.timeout', 12))
                ->withToken((string) config('integrations.whatsapp.access_token'))
                ->acceptJson()
                ->post($url, $payload);
        } catch (ConnectionException) {
            $this->logger->record('whatsapp', 'send_template', 'timeout', (int) round((microtime(true) - $started) * 1000), null, null, 'WhatsApp Cloud API timed out.');
            $this->updateLog($logId, ['status' => 'failed', 'error_message' => 'Request timed out.']);

            return ['success' => false, 'wamid' => null, 'status' => 'timeout', 'error' => 'WhatsApp request timed out.'];
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $httpStatus = $res->status();
        $json = $res->json() ?: [];
        $wamid = $json['messages'][0]['id'] ?? null;

        if ($res->successful() && $wamid) {
            $this->updateLog($logId, [
                'wamid' => (string) $wamid,
                'status' => 'sent',
                'sent_at' => now(),
                'error_message' => null,
            ]);
            $this->logger->record('whatsapp', 'send_template', 'success', $duration, $httpStatus, (string) $wamid, null, ['template' => $templateName]);

            return ['success' => true, 'wamid' => (string) $wamid, 'status' => 'sent', 'error' => null];
        }

        $errMsg = (string) ($json['error']['message'] ?? "WhatsApp API error (HTTP {$httpStatus}).");
        $logStatus = $httpStatus === 429 ? 'rate_limited' : ($httpStatus === 401 ? 'unauthorized' : 'failed');
        $this->updateLog($logId, ['status' => 'failed', 'error_message' => $this->logger->sanitizeString($errMsg)]);
        $this->logger->record('whatsapp', 'send_template', $logStatus, $duration, $httpStatus, null, $errMsg);

        return ['success' => false, 'wamid' => null, 'status' => $logStatus, 'error' => $errMsg];
    }

    public function verifyWebhookChallenge(?string $mode, ?string $token, ?string $challenge): ?string
    {
        $configured = (string) config('integrations.whatsapp.verify_token', '');
        if ($configured === '' || $mode !== 'subscribe' || ! hash_equals($configured, (string) $token)) {
            return null;
        }

        return (string) $challenge;
    }

    public function verifyWebhookSignature(string $rawBody, string $signatureHeader): bool
    {
        $appSecret = (string) config('integrations.whatsapp.app_secret', '');
        if ($appSecret === '' || ! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $appSecret);

        return hash_equals($expected, $signatureHeader);
    }

    public function processWebhookPayload(array $payload): int
    {
        $processed = 0;
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];

                // Outbound status updates (sent, delivered, read, failed)
                foreach ($value['statuses'] ?? [] as $st) {
                    $wamid = (string) ($st['id'] ?? '');
                    $status = strtolower((string) ($st['status'] ?? ''));
                    if ($wamid === '' || $status === '') {
                        continue;
                    }
                    $log = WhatsAppMessageLog::where('wamid', $wamid)->first();
                    if ($log) {
                        $updates = ['status' => $status];
                        if ($status === 'delivered') {
                            $updates['delivered_at'] = $log->delivered_at ?? now();
                        } elseif ($status === 'read') {
                            $updates['read_at'] = $log->read_at ?? now();
                        } elseif ($status === 'failed') {
                            $updates['error_message'] = $this->logger->sanitizeString((string) ($st['errors'][0]['title'] ?? 'Delivery failed.'));
                        }
                        $log->update($updates);
                        $processed++;
                    }
                }

                // Incoming messages (idempotent via unique wamid)
                foreach ($value['messages'] ?? [] as $msg) {
                    $wamid = (string) ($msg['id'] ?? '');
                    if ($wamid === '' || WhatsAppMessageLog::where('wamid', $wamid)->exists()) {
                        continue;
                    }
                    WhatsAppMessageLog::create([
                        'direction' => 'inbound',
                        'phone_masked' => $this->logger->maskPhone((string) ($msg['from'] ?? '')),
                        'wamid' => $wamid,
                        'status' => 'received',
                        'payload_summary' => ['type' => $msg['type'] ?? 'unknown'],
                    ]);
                    $processed++;
                }
            }
        }

        $this->logger->record('whatsapp', 'webhook', 'success', 0, 200, null, null, ['events' => $processed]);

        return $processed;
    }

    private function userAllowsWhatsApp(User $user): bool
    {
        $prefs = $user->notification_preferences ?? [];
        if (array_key_exists('whatsapp', $prefs)) {
            return (bool) $prefs['whatsapp'];
        }

        return true;
    }

    private function updateLog(?int $logId, array $attributes): void
    {
        if ($logId) {
            WhatsAppMessageLog::where('id', $logId)->update($attributes);
        }
    }
}
