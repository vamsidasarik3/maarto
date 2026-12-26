<?php

namespace App\Services\Integrations\SMS;

use App\Contracts\SmsGatewayInterface;
use App\Models\SmsLog;
use App\Services\Integrations\IntegrationLogger;
use App\Services\Sms\LogSmsGateway;

class SmsService implements SmsGatewayInterface
{
    public function __construct(
        private readonly SmsLoginProvider $smsLogin,
        private readonly Fast2SmsProvider $fast2Sms,
        private readonly LogSmsGateway $logGateway,
        private readonly IntegrationLogger $logger
    ) {
    }

    public function activeProviderName(): string
    {
        return (string) config('integrations.sms.provider', 'log');
    }

    public function send(string $phone, string $message): bool
    {
        return $this->dispatch($phone, $message, 'general')['success'];
    }

    public function sendOtp(string $phone, string $otpCode, string $purpose = 'auth'): array
    {
        $expiryMinutes = (int) max(1, ceil(((int) config('integrations.sms.otp_expiry', 300)) / 60));
        $message = "Your Maarto verification code is {$otpCode}. It expires in {$expiryMinutes} minutes. Do not share this OTP with anyone.";

        // Note: $otpCode is passed in $context strictly for Fast2SMS template variables,
        // and is NEVER written to sms_logs or integration_logs.
        return $this->dispatch($phone, $message, $purpose, [
            'otp' => $otpCode,
            'variables_values' => $otpCode,
        ]);
    }

    /**
     * @return array{success: bool, provider: string, message_id: ?string, status: string, error: ?string}
     */
    public function dispatch(string $phone, string $message, string $purpose = 'general', array $context = []): array
    {
        $providerName = $this->activeProviderName();
        $maskedPhone = $this->logger->maskPhone($phone);
        $started = microtime(true);

        if ($providerName === 'log' || ! $this->logger->isEnabled('sms', true)) {
            $this->logGateway->send($phone, $message);
            $duration = (int) round((microtime(true) - $started) * 1000);

            SmsLog::create([
                'provider' => 'log',
                'phone_masked' => $maskedPhone,
                'purpose' => $purpose,
                'status' => 'simulated',
            ]);

            $this->logger->record('sms', 'send_' . $purpose, 'success', $duration, 200, null, null, [
                'provider' => 'log',
                'phone' => $maskedPhone,
                'simulated' => true,
            ]);

            return [
                'success' => true,
                'provider' => 'log',
                'message_id' => null,
                'status' => 'simulated',
                'error' => null,
            ];
        }

        $provider = match ($providerName) {
            'fast2sms' => $this->fast2Sms,
            default => $this->smsLogin,
        };

        $result = $provider->send($phone, $message, $context);
        $duration = (int) round((microtime(true) - $started) * 1000);

        SmsLog::create([
            'provider' => $provider->name(),
            'phone_masked' => $maskedPhone,
            'purpose' => $purpose,
            'status' => $result['success'] ? 'sent' : ($result['status'] === 'skipped' ? 'skipped' : 'failed'),
            'provider_message_id' => $result['message_id'],
            'error_message' => $result['error'] ? $this->logger->sanitizeString($result['error']) : null,
        ]);

        $this->logger->record(
            integration: 'sms',
            operation: 'send_' . $purpose,
            status: $result['success'] ? 'success' : $result['status'],
            durationMs: $duration,
            httpStatus: $result['http_status'],
            referenceId: $result['message_id'],
            errorMessage: $result['error'],
            metadata: [
                'provider' => $provider->name(),
                'phone' => $maskedPhone,
            ]
        );

        return [
            'success' => $result['success'],
            'provider' => $provider->name(),
            'message_id' => $result['message_id'],
            'status' => $result['status'],
            'error' => $result['error'],
        ];
    }
}
