<?php

namespace App\Services\Payments;

use App\Contracts\RazorpayGatewayInterface;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\PaymentWebhookLog;
use App\Models\WalletTransaction;
use App\Services\Commerce\PricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class RazorpayPaymentService
{
    public function __construct(private readonly RazorpayGatewayInterface $gateway)
    {
    }

    public function createOrReuseOrderPayment(Order $order): Payment
    {
        if ($order->payment_method !== 'razorpay') {
            throw new RuntimeException('Order payment method is not Razorpay.');
        }

        if ($order->payment_status === 'paid') {
            throw new RuntimeException('Order is already paid.');
        }

        $amountPaise = PricingService::toPaise($order->payable_amount);
        if ($amountPaise <= 0) {
            throw new RuntimeException('Payable amount must be greater than zero for Razorpay checkout.');
        }

        $existing = Payment::query()
            ->where('order_id', $order->id)
            ->where('payment_gateway', 'razorpay')
            ->whereIn('status', ['created', 'pending', 'authorized'])
            ->where('amount_paise', $amountPaise)
            ->whereNotNull('gateway_order_id')
            ->latest('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $rzpOrder = $this->gateway->createOrder($amountPaise, $order->order_number, [
            'order_id' => (string) $order->id,
            'order_number' => $order->order_number,
        ]);

        return Payment::create([
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'payment_gateway' => 'razorpay',
            'gateway_order_id' => $rzpOrder['id'],
            'amount' => $order->payable_amount,
            'amount_paise' => $amountPaise,
            'currency' => 'INR',
            'status' => 'created',
        ]);
    }

    public function verifyAndCaptureCallback(
        Order $order,
        string $gatewayOrderId,
        string $gatewayPaymentId,
        string $signature
    ): Payment {
        return DB::transaction(function () use ($order, $gatewayOrderId, $gatewayPaymentId, $signature) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            /** @var Payment|null $payment */
            $payment = Payment::where('order_id', $lockedOrder->id)
                ->where('gateway_order_id', $gatewayOrderId)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                throw new RuntimeException('Payment order mismatch: Razorpay order does not belong to this local order.');
            }

            // Idempotent return if already captured with the same payment ID; block replacement attempts
            if ($payment->isCaptured()) {
                if ($payment->gateway_payment_id === $gatewayPaymentId) {
                    return $payment;
                }

                throw new RuntimeException('This payment order has already been captured with a different payment reference.');
            }

            if ($lockedOrder->payment_status === 'paid') {
                throw new RuntimeException('This order has already been marked as paid.');
            }

            $this->gateway->verifyPaymentSignature([
                'razorpay_order_id' => $gatewayOrderId,
                'razorpay_payment_id' => $gatewayPaymentId,
                'razorpay_signature' => $signature,
            ]);

            $fetched = $this->gateway->fetchPayment($gatewayPaymentId);

            if ((int) ($fetched['amount'] ?? 0) !== (int) $payment->amount_paise) {
                throw new RuntimeException('Gateway payment amount does not match expected order payable amount.');
            }

            if (strtoupper((string) ($fetched['currency'] ?? '')) !== 'INR') {
                throw new RuntimeException('Unexpected payment currency received from Razorpay.');
            }

            if (! empty($fetched['order_id']) && $fetched['order_id'] !== $gatewayOrderId) {
                throw new RuntimeException('Gateway payment order_id mismatch.');
            }

            $gatewayStatus = strtolower((string) ($fetched['status'] ?? ''));
            if (! in_array($gatewayStatus, ['captured', 'authorized'], true)) {
                $reason = (string) ($fetched['error_description'] ?? "Unexpected Razorpay payment status: {$gatewayStatus}");
                $payment->update([
                    'gateway_payment_id' => $gatewayPaymentId,
                    'payment_method' => $fetched['method'] ?? null,
                    'status' => $gatewayStatus === 'failed' ? 'failed' : $payment->status,
                    'failure_reason' => mb_substr($reason, 0, 480),
                ]);

                throw new RuntimeException("Payment was not completed at Razorpay (status: {$gatewayStatus}).");
            }

            $isCaptured = $gatewayStatus === 'captured';

            $payment->update([
                'gateway_payment_id' => $gatewayPaymentId,
                'payment_method' => $fetched['method'] ?? null,
                'status' => $isCaptured ? 'captured' : 'authorized',
                'signature_verified' => true,
                'failure_reason' => null,
                'paid_at' => $isCaptured ? now() : null,
            ]);

            if ($isCaptured) {
                $this->commitOrderAndWallet($lockedOrder);
            }

            return $payment->fresh();
        });
    }

    public function markPaymentFailed(Order $order, ?string $gatewayOrderId, string $reason, bool $releaseWallet = true): void
    {
        DB::transaction(function () use ($order, $gatewayOrderId, $reason, $releaseWallet) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->payment_status === 'paid') {
                return;
            }

            $query = Payment::where('order_id', $lockedOrder->id)->lockForUpdate();
            if ($gatewayOrderId) {
                $query->where('gateway_order_id', $gatewayOrderId);
            }

            $payment = $query->latest('id')->first();
            if ($payment && ! $payment->isCaptured()) {
                $payment->update([
                    'status' => 'failed',
                    'failure_reason' => mb_substr($reason, 0, 480),
                ]);
            }

            if ($releaseWallet && $lockedOrder->wallet_status === 'reserved') {
                $this->releaseReservedWallet($lockedOrder);
            }
        });
    }

    public function reconcileOrderPayment(Order $order): ?Payment
    {
        $payment = $order->payments()->whereNotNull('gateway_order_id')->latest('id')->first();
        if (! $payment) {
            return null;
        }

        if ($payment->isCaptured()) {
            return $payment;
        }

        $items = $this->gateway->fetchOrderPayments($payment->gateway_order_id);
        $captured = collect($items)->first(fn ($p) => strtolower((string) ($p['status'] ?? '')) === 'captured');

        if ($captured) {
            return DB::transaction(function () use ($order, $payment, $captured) {
                $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();
                $lockedPayment = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();

                if ((int) ($captured['amount'] ?? 0) !== (int) $lockedPayment->amount_paise) {
                    throw new RuntimeException('Reconciled amount mismatch.');
                }

                $lockedPayment->update([
                    'gateway_payment_id' => $captured['id'],
                    'payment_method' => $captured['method'] ?? null,
                    'status' => 'captured',
                    'signature_verified' => true,
                    'paid_at' => now(),
                    'reconciled_at' => now(),
                ]);

                $this->commitOrderAndWallet($lockedOrder);

                return $lockedPayment->fresh();
            });
        }

        $failed = collect($items)->first(fn ($p) => strtolower((string) ($p['status'] ?? '')) === 'failed');
        if ($failed) {
            $this->markPaymentFailed(
                $order,
                $payment->gateway_order_id,
                (string) ($failed['error_description'] ?? 'Payment failed at gateway.'),
                true
            );
        }

        $payment->update(['reconciled_at' => now()]);

        return $payment->fresh();
    }

    public function processWebhook(string $rawBody, string $signature, string $eventId): PaymentWebhookLog
    {
        $secret = (string) config('services.razorpay.webhook_secret', '');
        if ($secret === '') {
            throw new RuntimeException('Razorpay webhook secret is not configured.');
        }

        // Idempotent duplicate event guard
        $existing = PaymentWebhookLog::where('event_id', $eventId)->first();
        if ($existing && $existing->status === 'processed') {
            return $existing;
        }

        $payload = json_decode($rawBody, true) ?: [];
        $eventType = (string) ($payload['event'] ?? 'unknown');
        $paymentEntity = $payload['payload']['payment']['entity'] ?? [];
        $refundEntity = $payload['payload']['refund']['entity'] ?? [];
        $gatewayOrderId = $paymentEntity['order_id'] ?? ($payload['payload']['order']['entity']['id'] ?? null);
        $gatewayPaymentId = $paymentEntity['id'] ?? ($refundEntity['payment_id'] ?? null);

        if ($existing) {
            $log = $existing;
        } else {
            try {
                $log = PaymentWebhookLog::create([
                    'payment_gateway' => 'razorpay',
                    'event_id' => $eventId,
                    'event_type' => $eventType,
                    'gateway_order_id' => $gatewayOrderId,
                    'gateway_payment_id' => $gatewayPaymentId,
                    'signature_verified' => false,
                    'status' => 'received',
                    'payload' => $payload,
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                $concurrent = PaymentWebhookLog::where('event_id', $eventId)->firstOrFail();
                if ($concurrent->status === 'processed') {
                    return $concurrent;
                }
                $log = $concurrent;
            }
        }

        try {
            $this->gateway->verifyWebhookSignature($rawBody, $signature, $secret);
            $log->update(['signature_verified' => true]);
        } catch (Throwable $e) {
            $log->update([
                'status' => 'failed',
                'error_message' => 'Invalid webhook signature.',
            ]);
            Log::warning('Razorpay webhook signature verification failed', ['event_id' => $eventId]);
            throw $e;
        }

        DB::transaction(function () use ($eventType, $paymentEntity, $refundEntity, $gatewayOrderId, $gatewayPaymentId, $log) {
            if (in_array($eventType, ['payment.authorized', 'payment.captured', 'order.paid'], true)) {
                $payment = Payment::query()
                    ->when($gatewayOrderId, fn ($q) => $q->where('gateway_order_id', $gatewayOrderId))
                    ->when(! $gatewayOrderId && $gatewayPaymentId, fn ($q) => $q->where('gateway_payment_id', $gatewayPaymentId))
                    ->lockForUpdate()
                    ->first();

                if ($payment) {
                    if (isset($paymentEntity['amount']) && (int) $paymentEntity['amount'] !== (int) $payment->amount_paise) {
                        Log::warning('Razorpay webhook amount mismatch', [
                            'event_id' => $log->event_id,
                            'gateway_order_id' => $gatewayOrderId,
                            'expected_paise' => (int) $payment->amount_paise,
                            'received_paise' => (int) $paymentEntity['amount'],
                        ]);
                        $log->update([
                            'status' => 'failed',
                            'error_message' => 'Webhook payment amount mismatch.',
                        ]);
                        throw new RuntimeException('Webhook payment amount mismatch.');
                    }

                    $isCaptured = in_array($eventType, ['payment.captured', 'order.paid'], true)
                        || strtolower((string) ($paymentEntity['status'] ?? '')) === 'captured';

                    // Do not downgrade an already captured payment on out-of-order authorized event
                    if (! $payment->isCaptured()) {
                        $payment->update([
                            'gateway_payment_id' => $gatewayPaymentId ?: $payment->gateway_payment_id,
                            'payment_method' => $paymentEntity['method'] ?? $payment->payment_method,
                            'status' => $isCaptured ? 'captured' : 'authorized',
                            'signature_verified' => true,
                            'paid_at' => $isCaptured ? ($payment->paid_at ?? now()) : null,
                        ]);
                    }

                    if ($isCaptured && $payment->order) {
                        $lockedOrder = Order::where('id', $payment->order_id)->lockForUpdate()->first();
                        if ($lockedOrder) {
                            $this->commitOrderAndWallet($lockedOrder);
                        }
                    }
                }
            } elseif ($eventType === 'payment.failed' && $gatewayOrderId) {
                $payment = Payment::where('gateway_order_id', $gatewayOrderId)->lockForUpdate()->first();
                if ($payment && ! $payment->isCaptured() && $payment->order) {
                    $reason = (string) ($paymentEntity['error_description'] ?? $paymentEntity['error_reason'] ?? 'Gateway payment failed.');
                    $this->markPaymentFailed($payment->order, $gatewayOrderId, $reason, true);
                }
            } elseif (in_array($eventType, ['refund.created', 'refund.processed'], true)) {
                $refundId = $refundEntity['id'] ?? null;
                if ($refundId) {
                    $refund = PaymentRefund::where('gateway_refund_id', $refundId)->lockForUpdate()->first();
                    if ($refund) {
                        $refund->update([
                            'status' => $eventType === 'refund.processed' ? 'processed' : 'pending',
                            'processed_at' => $eventType === 'refund.processed' ? ($refund->processed_at ?? now()) : null,
                        ]);
                    }
                }
            }

            $log->update([
                'status' => 'processed',
                'processed_at' => now(),
            ]);
        });

        return $log->fresh();
    }

    public function initiateRefund(
        Payment $payment,
        float $amountRupees,
        string $reason,
        ?int $adminUserId = null,
        bool $restoreWallet = true
    ): PaymentRefund {
        if (! $payment->isCaptured() || empty($payment->gateway_payment_id)) {
            throw new RuntimeException('Only captured Razorpay payments can be refunded.');
        }

        $refundable = $payment->refundableAmount();
        if ($amountRupees <= 0 || $amountRupees > $refundable) {
            throw new RuntimeException("Refund amount must be between ₹0.01 and ₹{$refundable}.");
        }

        $amountPaise = PricingService::toPaise($amountRupees);
        $rzpRefund = $this->gateway->refundPayment($payment->gateway_payment_id, $amountPaise, [
            'reason' => $reason,
            'order_number' => $payment->order?->order_number ?? '',
        ]);

        return DB::transaction(function () use ($payment, $amountRupees, $reason, $adminUserId, $restoreWallet, $rzpRefund) {
            $lockedPayment = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::where('id', $lockedPayment->order_id)->lockForUpdate()->firstOrFail();

            $newRefunded = round((float) $lockedPayment->refunded_amount + $amountRupees, 2);
            $isFull = $newRefunded >= round((float) $lockedPayment->amount, 2);

            $walletRestored = 0.0;
            if ($restoreWallet && $isFull && (float) $lockedOrder->wallet_applied > 0 && $lockedOrder->wallet_status === 'committed') {
                $alreadyRestored = WalletTransaction::where('order_id', $lockedOrder->id)
                    ->where('type', 'credit')
                    ->where('category', 'refund')
                    ->exists();

                if (! $alreadyRestored) {
                    $walletRestored = (float) $lockedOrder->wallet_applied;
                    WalletTransaction::create([
                        'user_id' => $lockedOrder->user_id,
                        'order_id' => $lockedOrder->id,
                        'type' => 'credit',
                        'category' => 'refund',
                        'amount' => $walletRestored,
                        'description' => "Wallet restored on refund for Order {$lockedOrder->order_number}",
                        'reference' => $lockedOrder->order_number,
                        'status' => 'completed',
                    ]);
                    $lockedOrder->update(['wallet_status' => 'refunded']);
                }
            }

            $refund = PaymentRefund::create([
                'payment_id' => $lockedPayment->id,
                'order_id' => $lockedOrder->id,
                'admin_user_id' => $adminUserId,
                'gateway_refund_id' => $rzpRefund['id'],
                'amount' => $amountRupees,
                'wallet_restored' => $walletRestored,
                'reason' => $reason,
                'status' => ($rzpRefund['status'] ?? 'processed') === 'processed' ? 'processed' : 'pending',
                'processed_at' => now(),
            ]);

            $lockedPayment->update([
                'refunded_amount' => $newRefunded,
                'status' => $isFull ? 'refunded' : 'partially_refunded',
            ]);

            if ($isFull) {
                $lockedOrder->update(['payment_status' => 'refunded']);
            }

            return $refund;
        });
    }

    private function commitOrderAndWallet(Order $order): void
    {
        if ($order->wallet_status === 'reserved') {
            WalletTransaction::where('order_id', $order->id)
                ->where('type', 'debit')
                ->where('status', 'reserved')
                ->update([
                    'status' => 'completed',
                    'description' => "Wallet payment committed for Order {$order->order_number}",
                ]);
        }

        $order->update([
            'payment_status' => 'paid',
            'wallet_status' => (float) $order->wallet_applied > 0 ? 'committed' : 'none',
            'status' => $order->status === 'pending' ? 'confirmed' : $order->status,
        ]);
    }

    private function releaseReservedWallet(Order $order): void
    {
        WalletTransaction::where('order_id', $order->id)
            ->where('type', 'debit')
            ->where('status', 'reserved')
            ->update([
                'status' => 'reversed',
                'description' => "Reserved wallet hold released for Order {$order->order_number}",
            ]);

        $order->update([
            'wallet_status' => 'refunded',
            'payment_status' => 'failed',
        ]);
    }
}
