<?php

namespace App\Services\Payments;

use App\Contracts\RazorpayGatewayInterface;
use Razorpay\Api\Api;
use RuntimeException;

class RazorpayApiGateway implements RazorpayGatewayInterface
{
    public function isConfigured(): bool
    {
        $mode = $this->mode();
        if (! in_array($mode, ['sandbox', 'live'], true)) {
            return false;
        }

        $keyId = trim((string) config('services.razorpay.key_id', ''));
        $keySecret = trim((string) config('services.razorpay.key_secret', ''));

        if ($keyId === '' || $keySecret === '') {
            return false;
        }

        return $this->keyMatchesMode($keyId, $mode);
    }

    public function getPublicKeyId(): string
    {
        $mode = $this->mode();
        $keyId = trim((string) config('services.razorpay.key_id', ''));

        if (! in_array($mode, ['sandbox', 'live'], true) || $keyId === '' || ! $this->keyMatchesMode($keyId, $mode)) {
            return '';
        }

        return $keyId;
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
        $mode = $this->mode();
        if (! in_array($mode, ['sandbox', 'live'], true)) {
            throw new RuntimeException("Invalid Razorpay mode '{$mode}'. Only 'sandbox' and 'live' are supported.");
        }

        $envPrefix = $mode === 'live' ? 'RAZORPAY_LIVE_' : 'RAZORPAY_SANDBOX_';
        $keyId = trim((string) config('services.razorpay.key_id', ''));
        $keySecret = trim((string) config('services.razorpay.key_secret', ''));

        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException(
                'Razorpay ' . strtoupper($mode) . " MODE credentials ({$envPrefix}KEY_ID / {$envPrefix}KEY_SECRET) are not configured."
            );
        }

        if (! $this->keyMatchesMode($keyId, $mode)) {
            $expected = $mode === 'live' ? 'rzp_live_' : 'rzp_test_';
            throw new RuntimeException(
                'Razorpay key prefix mismatch for ' . strtoupper($mode) . " mode. Expected a key ID starting with '{$expected}'."
            );
        }

        return new Api($keyId, $keySecret);
    }

    private function mode(): string
    {
        return strtolower(trim((string) config('services.razorpay.mode', '')));
    }

    private function keyMatchesMode(string $keyId, string $mode): bool
    {
        return $mode === 'live'
            ? str_starts_with($keyId, 'rzp_live_')
            : str_starts_with($keyId, 'rzp_test_');
    }
}
