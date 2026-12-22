<?php

namespace App\Contracts;

interface RazorpayGatewayInterface
{
    public function isConfigured(): bool;

    public function getPublicKeyId(): string;

    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array;

    public function fetchPayment(string $gatewayPaymentId): array;

    public function fetchOrderPayments(string $gatewayOrderId): array;

    public function verifyPaymentSignature(array $attributes): void;

    public function verifyWebhookSignature(string $rawBody, string $signature, string $webhookSecret): void;

    public function refundPayment(string $gatewayPaymentId, int $amountPaise, array $notes = []): array;
}
