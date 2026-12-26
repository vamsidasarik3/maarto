<?php

namespace App\Services\Integrations\Firebase;

use App\Jobs\Integrations\SendPushNotificationJob;
use App\Models\CustomerDeviceToken;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\Integrations\IntegrationLogger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class FirebaseNotificationService
{
    public const EVENTS = [
        'customer_registered',
        'otp_event',
        'order_placed',
        'payment_confirmed',
        'payment_failed',
        'order_shipped',
        'order_delivered',
        'booking_confirmed',
        'technician_assigned',
        'service_status_updated',
        'event_booking_confirmed',
        'wallet_transaction',
        'referral_commission',
        'support_ticket_updated',
        'promotional_announcement',
    ];

    public function __construct(private readonly IntegrationLogger $logger)
    {
    }

    public function isConfigured(): bool
    {
        $cfg = config('integrations.firebase', []);
        if (blank($cfg['project_id'] ?? '')) {
            return false;
        }

        if (filled($cfg['credentials_path'] ?? '') && is_file((string) $cfg['credentials_path'])) {
            return true;
        }

        return filled($cfg['client_email'] ?? '') && filled($cfg['private_key'] ?? '');
    }

    public function registerToken(
        string $token,
        ?User $user = null,
        string $ownerType = 'customer',
        string $platform = 'web',
        ?string $deviceName = null
    ): CustomerDeviceToken {
        $trimmed = trim($token);
        $hash = hash('sha256', $trimmed);

        return CustomerDeviceToken::updateOrCreate(
            ['token_hash' => $hash],
            [
                'user_id' => $user?->id,
                'owner_type' => in_array($ownerType, ['customer', 'technician'], true) ? $ownerType : 'customer',
                'fcm_token' => $trimmed,
                'platform' => in_array($platform, ['web', 'android', 'ios'], true) ? $platform : 'web',
                'device_name' => $deviceName ? mb_substr($deviceName, 0, 120) : null,
                'is_active' => true,
                'last_used_at' => now(),
            ]
        );
    }

    public function removeToken(string $token): void
    {
        CustomerDeviceToken::where('token_hash', hash('sha256', trim($token)))->delete();
    }

    public function queueToUser(User $user, string $eventType, string $title, string $body, array $data = []): void
    {
        $log = NotificationLog::create([
            'user_id' => $user->id,
            'channel' => 'fcm',
            'event_type' => $eventType,
            'target_masked' => 'user#' . $user->id,
            'status' => 'queued',
            'queued_at' => now(),
        ]);

        SendPushNotificationJob::dispatch($user->id, $eventType, $title, $body, $data, null, $log->id);
    }

    public function queueToTopic(string $topic, string $eventType, string $title, string $body, array $data = []): void
    {
        $log = NotificationLog::create([
            'user_id' => null,
            'channel' => 'fcm',
            'event_type' => $eventType,
            'target_masked' => 'topic:' . $topic,
            'status' => 'queued',
            'queued_at' => now(),
        ]);

        SendPushNotificationJob::dispatch(null, $eventType, $title, $body, $data, $topic, $log->id);
    }

    public function sendToUser(int $userId, string $eventType, string $title, string $body, array $data = [], ?int $logId = null): array
    {
        $tokens = CustomerDeviceToken::where('user_id', $userId)
            ->where('is_active', true)
            ->get();

        if ($tokens->isEmpty()) {
            if ($logId) {
                NotificationLog::where('id', $logId)->update([
                    'status' => 'skipped',
                    'error_message' => 'No active FCM device tokens registered for user.',
                ]);
            }

            return ['sent' => 0, 'failed' => 0, 'skipped' => 1];
        }

        $sent = 0;
        $failed = 0;
        $lastRef = null;
        $lastErr = null;

        foreach ($tokens as $device) {
            $res = $this->sendRawMessage(['token' => $device->fcm_token], $title, $body, $data, $eventType);
            if ($res['success']) {
                $sent++;
                $lastRef = $res['message_id'];
                $device->update(['last_used_at' => now()]);
            } else {
                $failed++;
                $lastErr = $res['error'];
                if ($res['invalid_token']) {
                    $device->update(['is_active' => false]);
                }
            }
        }

        if ($logId) {
            NotificationLog::where('id', $logId)->update([
                'status' => $sent > 0 ? 'sent' : 'failed',
                'provider_reference_id' => $lastRef,
                'error_message' => $sent > 0 ? null : $lastErr,
                'sent_at' => $sent > 0 ? now() : null,
            ]);
        }

        return ['sent' => $sent, 'failed' => $failed, 'skipped' => 0];
    }

    public function sendToTopic(string $topic, string $eventType, string $title, string $body, array $data = [], ?int $logId = null): array
    {
        $res = $this->sendRawMessage(['topic' => $topic], $title, $body, $data, $eventType);
        if ($logId) {
            NotificationLog::where('id', $logId)->update([
                'status' => $res['success'] ? 'sent' : 'failed',
                'provider_reference_id' => $res['message_id'],
                'error_message' => $res['error'],
                'sent_at' => $res['success'] ? now() : null,
            ]);
        }

        return ['sent' => $res['success'] ? 1 : 0, 'failed' => $res['success'] ? 0 : 1];
    }

    /**
     * @return array{success: bool, message_id: ?string, invalid_token: bool, error: ?string}
     */
    private function sendRawMessage(array $target, string $title, string $body, array $data, string $eventType): array
    {
        if (! $this->logger->isEnabled('firebase', true)) {
            return ['success' => false, 'message_id' => null, 'invalid_token' => false, 'error' => 'Firebase FCM is disabled in admin settings.'];
        }

        if (! $this->isConfigured()) {
            return ['success' => false, 'message_id' => null, 'invalid_token' => false, 'error' => 'Firebase service account credentials are incomplete (missing FIREBASE_CLIENT_EMAIL / FIREBASE_PRIVATE_KEY or JSON file).'];
        }

        $accessToken = $this->getAccessToken();
        if (! $accessToken) {
            return ['success' => false, 'message_id' => null, 'invalid_token' => false, 'error' => 'Unable to obtain Google OAuth2 access token for FCM HTTP v1.'];
        }

        $projectId = (string) config('integrations.firebase.project_id');
        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $stringData = array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $data);
        $stringData['event_type'] = $eventType;

        $payload = [
            'message' => array_merge($target, [
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'data' => $stringData,
            ]),
        ];

        $started = microtime(true);
        try {
            $res = Http::timeout((int) config('integrations.firebase.timeout', 10))
                ->withToken($accessToken)
                ->post($url, $payload);
        } catch (ConnectionException) {
            $this->logger->record('firebase', $eventType, 'timeout', (int) round((microtime(true) - $started) * 1000), null, null, 'FCM request timed out.');

            return ['success' => false, 'message_id' => null, 'invalid_token' => false, 'error' => 'FCM request timed out.'];
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $json = $res->json() ?: [];
        $httpStatus = $res->status();

        if ($res->successful() && ! empty($json['name'])) {
            $this->logger->record('firebase', $eventType, 'success', $duration, $httpStatus, (string) $json['name']);

            return ['success' => true, 'message_id' => (string) $json['name'], 'invalid_token' => false, 'error' => null];
        }

        $errorCode = (string) ($json['error']['details'][0]['errorCode'] ?? $json['error']['status'] ?? '');
        $invalidToken = in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT'], true) || $httpStatus === 404;
        $errMsg = (string) ($json['error']['message'] ?? "FCM error (HTTP {$httpStatus}).");

        $logStatus = $httpStatus === 429 ? 'rate_limited' : ($httpStatus === 401 ? 'unauthorized' : 'failed');
        $this->logger->record('firebase', $eventType, $logStatus, $duration, $httpStatus, null, $errMsg);

        return ['success' => false, 'message_id' => null, 'invalid_token' => $invalidToken, 'error' => $errMsg];
    }

    private function getAccessToken(): ?string
    {
        return Cache::remember('fcm_oauth_access_token', now()->addMinutes(50), function () {
            $creds = $this->loadServiceAccount();
            if (! $creds || empty($creds['client_email']) || empty($creds['private_key'])) {
                return null;
            }

            $now = time();
            $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claim = $this->base64UrlEncode(json_encode([
                'iss' => $creds['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signature = '';
            $ok = @openssl_sign("{$header}.{$claim}", $signature, $creds['private_key'], OPENSSL_ALGO_SHA256);
            if (! $ok) {
                $this->logger->record('firebase', 'oauth_token', 'failed', 0, null, null, 'Failed to sign Firebase JWT with private key.');

                return null;
            }

            $jwt = "{$header}.{$claim}." . $this->base64UrlEncode($signature);

            $res = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if (! $res->successful()) {
                $this->logger->record('firebase', 'oauth_token', 'unauthorized', 0, $res->status(), null, 'Google OAuth2 token exchange for FCM failed.');

                return null;
            }

            return $res->json('access_token');
        });
    }

    private function loadServiceAccount(): ?array
    {
        $path = (string) config('integrations.firebase.credentials_path', '');
        if ($path !== '' && is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);

            return is_array($decoded) ? $decoded : null;
        }

        return [
            'project_id' => (string) config('integrations.firebase.project_id', ''),
            'client_email' => (string) config('integrations.firebase.client_email', ''),
            'private_key' => (string) config('integrations.firebase.private_key', ''),
        ];
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
