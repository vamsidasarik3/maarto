<?php

namespace App\Services\Payments;

use App\Contracts\RazorpayGatewayInterface;
use Razorpay\Api\Api;
use RuntimeException;

class RazorpayApiGateway implements RazorpayGatewayInterface
{
    public function isConfigured(): bool
    {
        return config('services.razorpay.mode') === 'test'
            && filled(config('services.razorpay.key_id'))
            && filled(config('services.razorpay.key_secret'));
    }

    public function getPublicKeyId(): string
    {
        return (string) config('services.razorpay.key_id', '');
    }

    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
    {
        $api = $this->client();

        $order = $api->order->create([
            'receipt' => $receipt,
            'amount' => $amountPaise,
            'currency' => 'INR',
            'payment_capture' => 1,
            'notes' => $notes,
        ]);

        return is_array($order) ? $order : $order->toArray();
    }

    public function fetchPayment(string $gatewayPaymentId): array
    {
        $payment = $this->client()->payment->fetch($gatewayPaymentId);

        return is_array($payment) ? $payment : $payment->toArray();
    }

    public function fetchOrderPayments(string $gatewayOrderId): array
    {
        $collection = $this->client()->order->fetch($gatewayOrderId)->payments();
        $data = is_array($collection) ? $collection : $collection->toArray();

        return $data['items'] ?? [];
    }

    public function verifyPaymentSignature(array $attributes): void
    {
        $this->client()->utility->verifyPaymentSignature($attributes);
    }

    public function verifyWebhookSignature(string $rawBody, string $signature, string $webhookSecret): void
    {
        $this->client()->utility->verifyWebhookSignature($rawBody, $signature, $webhookSecret);
    }

    public function refundPayment(string $gatewayPaymentId, int $amountPaise, array $notes = []): array
    {
        $refund = $this->client()->payment->fetch($gatewayPaymentId)->refund([
            'amount' => $amountPaise,
            'speed' => 'normal',
            'notes' => $notes,
        ]);

        return is_array($refund) ? $refund : $refund->toArray();
    }

    private function client(): Api
    {
        if (config('services.razorpay.mode') !== 'test') {
            throw new RuntimeException('Razorpay live mode is blocked. Only TEST MODE is permitted in this phase.');
        }

        $keyId = (string) config('services.razorpay.key_id', '');
        $keySecret = (string) config('services.razorpay.key_secret', '');

        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay TEST MODE credentials (RAZORPAY_KEY_ID / RAZORPAY_KEY_SECRET) are not configured.');
        }

        return new Api($keyId, $keySecret);
    }
}
