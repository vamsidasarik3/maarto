<?php

namespace App\Services\Integrations\SMS;

interface SmsProviderInterface
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * @return array{success: bool, message_id: ?string, http_status: ?int, status: string, error: ?string}
     */
    public function send(string $phone, string $message, array $context = []): array;
}
