<?php

namespace App\Services\Payments;

use App\Contracts\RazorpayGatewayInterface;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\PaymentWebhookLog;
use App\Models\WalletTransaction;
use App\Services\Commerce\PricingService;
use App\Support\DatabaseRetry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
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

        // Security rule: ALWAYS verify HMAC-SHA256 signature BEFORE trusting event_id,
        // reading existing webhook status, or creating/modifying any database records.
        if (trim($signature) === '') {
            Log::warning('Razorpay webhook missing signature header', ['event_id' => $eventId]);
            throw new RuntimeException('Missing webhook signature.');
        }

        try {
            $this->gateway->verifyWebhookSignature($rawBody, $signature, $secret);
        } catch (Throwable $e) {
            Log::warning('Razorpay webhook signature verification failed', ['event_id' => $eventId]);
            throw $e;
        }

        // Idempotent duplicate event guard (only evaluated after signature verification succeeds)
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
            if (! $log->signature_verified) {
                $log->update(['signature_verified' => true]);
            }
        } else {
            try {
                $log = PaymentWebhookLog::create([
                    'payment_gateway' => 'razorpay',
                    'event_id' => $eventId,
                    'event_type' => $eventType,
                    'gateway_order_id' => $gatewayOrderId,
                    'gateway_payment_id' => $gatewayPaymentId,
                    'signature_verified' => true,
                    'status' => 'received',
                    'payload' => $payload,
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                $concurrent = PaymentWebhookLog::where('event_id', $eventId)->firstOrFail();
                if ($concurrent->status === 'processed') {
                    return $concurrent;
                }
                $log = $concurrent;
                if (! $log->signature_verified) {
                    $log->update(['signature_verified' => true]);
                }
            }
        }

        try {
            DatabaseRetry::transaction(function () use ($eventType, $paymentEntity, $refundEntity, $gatewayOrderId, $gatewayPaymentId, &$log) {
                $lockedLog = PaymentWebhookLog::where('id', $log->id)->lockForUpdate()->firstOrFail();
                if ($lockedLog->status === 'processed') {
                    $log = $lockedLog;

                    return;
                }

                if (in_array($eventType, ['payment.authorized', 'payment.captured', 'order.paid'], true)) {
                    $payment = Payment::query()
                        ->when($gatewayOrderId, fn ($q) => $q->where('gateway_order_id', $gatewayOrderId))
                        ->when(! $gatewayOrderId && $gatewayPaymentId, fn ($q) => $q->where('gateway_payment_id', $gatewayPaymentId))
                        ->lockForUpdate()
                        ->first();

                    if ($payment) {
                        if (isset($paymentEntity['amount']) && (int) $paymentEntity['amount'] !== (int) $payment->amount_paise) {
                            Log::warning('Razorpay webhook amount mismatch', [
                                'event_id' => $lockedLog->event_id,
                                'gateway_order_id' => $gatewayOrderId,
                                'expected_paise' => (int) $payment->amount_paise,
                                'received_paise' => (int) $paymentEntity['amount'],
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
                } elseif (in_array($eventType, ['refund.created', 'refund.processed', 'refund.failed'], true)) {
                    $this->reconcileRefundWebhook($eventType, $refundEntity, $gatewayPaymentId, $lockedLog);
                }

                $lockedLog->update([
                    'status' => 'processed',
                    'error_message' => null,
                    'processed_at' => now(),
                ]);
                $log = $lockedLog;
            });
        } catch (Throwable $e) {
            // Persist failure status outside the rolled-back transaction so webhooks are never falsely marked processed.
            if ($log->fresh()?->status !== 'processed') {
                $log->update([
                    'status' => 'failed',
                    'error_message' => Str::limit($e->getMessage(), 500, ''),
                ]);
            }
            throw $e;
        }

        return $log->fresh();
    }

    private function reconcileRefundWebhook(
        string $eventType,
        array $refundEntity,
        ?string $fallbackGatewayPaymentId,
        PaymentWebhookLog $log
    ): void {
        $refundId = trim((string) ($refundEntity['id'] ?? ''));
        $gatewayPaymentId = trim((string) ($refundEntity['payment_id'] ?? $fallbackGatewayPaymentId ?? ''));

        if ($refundId === '' || $gatewayPaymentId === '') {
            Log::warning('Razorpay refund webhook missing identifiers', [
                'event_id' => $log->event_id,
                'event_type' => $eventType,
                'has_refund_id' => $refundId !== '',
                'has_payment_id' => $gatewayPaymentId !== '',
            ]);
            throw new RuntimeException('Refund webhook is missing required Razorpay refund or payment identifier.');
        }

        $targetStatus = match ($eventType) {
            'refund.processed' => 'processed',
            'refund.failed' => 'failed',
            default => 'pending',
        };

        $lockedPayment = Payment::where('gateway_payment_id', $gatewayPaymentId)->lockForUpdate()->first();
        if (! $lockedPayment) {
            Log::warning('Razorpay refund webhook references unknown payment', [
                'event_id' => $log->event_id,
                'event_type' => $eventType,
                'gateway_refund_id' => $refundId,
                'gateway_payment_id' => $gatewayPaymentId,
            ]);
            throw new RuntimeException('Associated local payment record was not found for refund reconciliation.');
        }

        $lockedOrder = Order::where('id', $lockedPayment->order_id)->lockForUpdate()->first();
        if (! $lockedOrder) {
            Log::warning('Razorpay refund webhook payment has no associated order', [
                'event_id' => $log->event_id,
                'gateway_refund_id' => $refundId,
                'payment_id' => $lockedPayment->id,
            ]);
            throw new RuntimeException('Associated local order record was not found for refund reconciliation.');
        }

        $refund = PaymentRefund::where('gateway_refund_id', $refundId)->lockForUpdate()->first();

        if (! $refund) {
            if (! isset($refundEntity['amount']) || ! is_numeric($refundEntity['amount']) || (int) $refundEntity['amount'] <= 0) {
                Log::warning('Razorpay orphan refund webhook has invalid amount', [
                    'event_id' => $log->event_id,
                    'gateway_refund_id' => $refundId,
                ]);
                throw new RuntimeException('Refund webhook amount is missing or invalid.');
            }

            $amountPaise = (int) $refundEntity['amount'];
            $currency = strtoupper(trim((string) ($refundEntity['currency'] ?? $lockedPayment->currency)));
            if ($currency !== strtoupper((string) $lockedPayment->currency)) {
                Log::warning('Razorpay orphan refund webhook currency mismatch', [
                    'event_id' => $log->event_id,
                    'gateway_refund_id' => $refundId,
                    'expected_currency' => $lockedPayment->currency,
                    'received_currency' => $currency,
                ]);
                throw new RuntimeException('Refund webhook currency does not match payment currency.');
            }

            $amountRupees = round($amountPaise / 100, 2);
            $paymentAmount = round((float) $lockedPayment->amount, 2);
            if ($amountRupees > $paymentAmount) {
                Log::warning('Razorpay orphan refund webhook exceeds payment amount', [
                    'event_id' => $log->event_id,
                    'gateway_refund_id' => $refundId,
                    'payment_id' => $lockedPayment->id,
                ]);
                throw new RuntimeException('Refund amount exceeds captured payment amount.');
            }

            if ($targetStatus === 'processed') {
                $existingProcessed = round((float) PaymentRefund::where('payment_id', $lockedPayment->id)
                    ->where('status', 'processed')
                    ->sum('amount'), 2);
                if (round($existingProcessed + $amountRupees, 2) > $paymentAmount) {
                    Log::warning('Razorpay orphan refund would exceed cumulative captured amount', [
                        'event_id' => $log->event_id,
                        'gateway_refund_id' => $refundId,
                        'payment_id' => $lockedPayment->id,
                    ]);
                    throw new RuntimeException('Cumulative processed refunds exceed captured payment amount.');
                }
            }

            $notesReason = is_array($refundEntity['notes'] ?? null)
                ? trim((string) ($refundEntity['notes']['reason'] ?? ''))
                : '';

            $inserted = false;
            try {
                $refund = DB::transaction(function () use ($lockedPayment, $lockedOrder, $refundId, $amountRupees, $notesReason, $targetStatus) {
                    return PaymentRefund::create([
                        'payment_id' => $lockedPayment->id,
                        'order_id' => $lockedOrder->id,
                        'admin_user_id' => null,
                        'gateway_refund_id' => $refundId,
                        'amount' => $amountRupees,
                        // Never auto-credit customer wallet from a webhook because admin restore_wallet intent is unavailable.
                        'wallet_restored' => 0.0,
                        'reason' => Str::limit($notesReason !== '' ? $notesReason : 'Reconciled from Razorpay webhook', 255, ''),
                        'status' => $targetStatus,
                        'processed_at' => $targetStatus === 'processed' ? now() : null,
                    ]);
                });
                $inserted = true;
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                $refund = PaymentRefund::where('gateway_refund_id', $refundId)->lockForUpdate()->firstOrFail();
            }

            if ($inserted) {
                if ($targetStatus === 'processed') {
                    $this->applyProcessedRefundAccounting($lockedPayment, $lockedOrder, $refundId, $log);
                }

                return;
            }
        }

        // Guard against cross-payment mismatch on existing refund ID
        if ((int) $refund->payment_id !== (int) $lockedPayment->id) {
            Log::warning('Razorpay refund webhook payment mismatch on existing refund', [
                'event_id' => $log->event_id,
                'gateway_refund_id' => $refundId,
                'existing_payment_id' => $refund->payment_id,
                'webhook_payment_id' => $lockedPayment->id,
            ]);
            throw new RuntimeException('Refund webhook payment does not match existing local refund record.');
        }

        // Enforce monotonic status transitions: never downgrade processed -> pending/failed or failed -> pending
        if ($refund->status === 'processed' || ($refund->status === 'failed' && $targetStatus === 'pending')) {
            return;
        }

        if ($refund->status === $targetStatus) {
            return;
        }

        if ($targetStatus === 'processed') {
            $existingOtherProcessed = round((float) PaymentRefund::where('payment_id', $lockedPayment->id)
                ->where('status', 'processed')
                ->where('id', '!=', $refund->id)
                ->sum('amount'), 2);
            $paymentAmount = round((float) $lockedPayment->amount, 2);
            if (round($existingOtherProcessed + (float) $refund->amount, 2) > $paymentAmount) {
                Log::warning('Razorpay refund transition would exceed cumulative captured amount', [
                    'event_id' => $log->event_id,
                    'gateway_refund_id' => $refundId,
                    'payment_id' => $lockedPayment->id,
                ]);
                throw new RuntimeException('Cumulative processed refunds exceed captured payment amount.');
            }

            $refund->update([
                'status' => 'processed',
                'processed_at' => $refund->processed_at ?? now(),
            ]);

            $this->applyProcessedRefundAccounting($lockedPayment, $lockedOrder, $refundId, $log);

            return;
        }

        if ($targetStatus === 'failed') {
            $refund->update([
                'status' => 'failed',
            ]);
        }
    }

    private function applyProcessedRefundAccounting(
        Payment $lockedPayment,
        Order $lockedOrder,
        string $refundId,
        PaymentWebhookLog $log
    ): void {
        $sumProcessed = round((float) PaymentRefund::where('payment_id', $lockedPayment->id)
            ->where('status', 'processed')
            ->sum('amount'), 2);
        $paymentAmount = round((float) $lockedPayment->amount, 2);

        // Never overwrite a larger refunded_amount with a smaller one
        $newRefunded = max(round((float) $lockedPayment->refunded_amount, 2), $sumProcessed);
        $isFull = $newRefunded >= $paymentAmount;

        $lockedPayment->update([
            'refunded_amount' => $newRefunded,
            'status' => $isFull ? 'refunded' : 'partially_refunded',
        ]);

        if ($isFull) {
            $lockedOrder->update(['payment_status' => 'refunded']);
        }

        if ($lockedOrder->user_id && $lockedOrder->user) {
            app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                $lockedOrder->user,
                'refund_processed',
                [
                    'order_number' => $lockedOrder->order_number,
                    'amount' => number_format($newRefunded, 2),
                    'status' => 'Processed',
                ],
                $lockedOrder,
                route('orders.show', $lockedOrder, false),
                "refund_processed:{$refundId}"
            );
        }

        if ($isFull && (float) $lockedOrder->wallet_applied > 0 && $lockedOrder->wallet_status === 'committed') {
            Log::warning('Orphan/webhook full refund processed on order with committed wallet funds; manual wallet restoration review required', [
                'event_id' => $log->event_id,
                'gateway_refund_id' => $refundId,
                'order_id' => $lockedOrder->id,
                'order_number' => $lockedOrder->order_number,
            ]);
        }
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

        return DatabaseRetry::transaction(function () use ($payment, $amountRupees, $reason, $adminUserId, $restoreWallet, $rzpRefund) {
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
                    WalletTransaction::createIdempotent(
                        reference: 'REFUND-WALLET-' . $lockedOrder->order_number,
                        type: 'credit',
                        category: 'refund',
                        attributes: [
                            'user_id' => $lockedOrder->user_id,
                            'order_id' => $lockedOrder->id,
                            'amount' => $walletRestored,
                            'description' => "Wallet restored on refund for Order {$lockedOrder->order_number}",
                            'status' => 'completed',
                        ]
                    );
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

            if ($lockedOrder->user_id && $lockedOrder->user) {
                $dispatcher = app(\App\Services\Notifications\NotificationDispatcher::class);
                $dispatcher->dispatch(
                    $lockedOrder->user,
                    $refund->status === 'processed' ? 'refund_processed' : 'refund_initiated',
                    [
                        'order_number' => $lockedOrder->order_number,
                        'amount' => number_format($amountRupees, 2),
                        'status' => ucfirst((string) $refund->status),
                    ],
                    $lockedOrder,
                    route('orders.show', $lockedOrder, false),
                    "refund:{$refund->gateway_refund_id}:{$refund->status}"
                );
                if ($walletRestored > 0) {
                    $dispatcher->dispatch(
                        $lockedOrder->user,
                        'wallet_refund',
                        [
                            'amount' => number_format($walletRestored, 2),
                            'reference' => 'REFUND-WALLET-' . $lockedOrder->order_number,
                        ],
                        $lockedOrder,
                        route('wallet.index', [], false),
                        "wallet_refund:{$lockedOrder->order_number}"
                    );
                }
            }

            return $refund;
        });
    }

    /**
     * Auditable, idempotent manual wallet restoration for a fully refunded order
     * whose orphan webhook refund arrived without explicit admin restore_wallet intent.
     */
    public function restoreWalletForRefundedOrder(Payment $payment, string $reason, int $adminUserId): WalletTransaction
    {
        return DatabaseRetry::transaction(function () use ($payment, $reason, $adminUserId) {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();
            /** @var Order $lockedOrder */
            $lockedOrder = Order::where('id', $lockedPayment->order_id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status !== 'refunded') {
                throw new RuntimeException('Manual wallet restoration is permitted only for fully refunded payments.');
            }

            $walletApplied = round((float) $lockedOrder->wallet_applied, 2);
            if ($walletApplied <= 0 || $lockedOrder->wallet_status !== 'committed') {
                throw new RuntimeException('This order has no committed wallet balance eligible for restoration.');
            }

            $reference = 'REFUND-WALLET-' . $lockedOrder->order_number;
            $txn = WalletTransaction::createIdempotent(
                reference: $reference,
                type: 'credit',
                category: 'refund',
                attributes: [
                    'user_id' => $lockedOrder->user_id,
                    'order_id' => $lockedOrder->id,
                    'amount' => $walletApplied,
                    'description' => "Manual wallet restoration approved by admin #{$adminUserId} for Order {$lockedOrder->order_number}: {$reason}",
                    'status' => 'completed',
                ]
            );

            $lockedOrder->update(['wallet_status' => 'refunded']);

            $latestRefund = PaymentRefund::where('payment_id', $lockedPayment->id)
                ->where('status', 'processed')
                ->latest('id')
                ->lockForUpdate()
                ->first();
            if ($latestRefund && (float) $latestRefund->wallet_restored <= 0) {
                $latestRefund->update([
                    'wallet_restored' => $walletApplied,
                    'admin_user_id' => $latestRefund->admin_user_id ?: $adminUserId,
                ]);
            }

            if ($lockedOrder->user_id && $lockedOrder->user) {
                app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                    $lockedOrder->user,
                    'wallet_refund',
                    [
                        'amount' => number_format($walletApplied, 2),
                        'reference' => $reference,
                    ],
                    $lockedOrder,
                    route('wallet.index', [], false),
                    "wallet_refund:{$lockedOrder->order_number}"
                );
            }

            return $txn;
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

        // Record coupon usage strictly once payment is captured (prevents failed payments from burning usage limits)
        if (! empty($order->coupon_code) && (float) $order->discount_amount > 0 && $order->user_id) {
            $coupon = \App\Models\Coupon::where('code', $order->coupon_code)->lockForUpdate()->first();
            if ($coupon) {
                \App\Models\CouponUsage::firstOrCreate(
                    ['order_id' => $order->id],
                    [
                        'coupon_id' => $coupon->id,
                        'user_id' => $order->user_id,
                        'discount_amount' => $order->discount_amount,
                    ]
                );
            }
        }

        if ($order->user_id && $order->user) {
            app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                $order->user,
                'payment_succeeded',
                [
                    'order_number' => $order->order_number,
                    'amount' => number_format((float) $order->payable_amount, 2),
                    'status' => 'Paid',
                ],
                $order,
                route('orders.show', $order, false),
                "order:{$order->id}:payment_succeeded"
            );
        }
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

        if ($order->user_id && $order->user) {
            app(\App\Services\Notifications\NotificationDispatcher::class)->dispatch(
                $order->user,
                'payment_failed',
                [
                    'order_number' => $order->order_number,
                    'amount' => number_format((float) $order->payable_amount, 2),
                    'status' => 'Failed',
                ],
                $order,
                route('orders.show', $order, false),
                "order:{$order->id}:payment_failed"
            );
        }
    }
}
