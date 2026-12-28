<?php

namespace Tests\Feature;

use App\Contracts\RazorpayGatewayInterface;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\PaymentWebhookLog;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class RazorpayOrphanRefundWebhookTest extends TestCase
{
    use RefreshDatabase;

    private string $webhookSecret = 'whsec_test_orphan_123';

    private User $customer;

    private Order $order;

    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.razorpay.webhook_secret', $this->webhookSecret);

        $this->customer = User::create([
            'name' => 'Refund Tester',
            'phone' => '+919876540001',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);

        $this->order = Order::create([
            'order_number' => 'MRT-RFD-1001',
            'user_id' => $this->customer->id,
            'subtotal' => 1000,
            'total_amount' => 1000,
            'payable_amount' => 600,
            'wallet_applied' => 400,
            'wallet_status' => 'committed',
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'status' => 'confirmed',
        ]);

        $this->payment = Payment::create([
            'order_id' => $this->order->id,
            'user_id' => $this->customer->id,
            'payment_gateway' => 'razorpay',
            'gateway_order_id' => 'order_rzp_rfd_1',
            'gateway_payment_id' => 'pay_rzp_rfd_1',
            'amount' => 600.00,
            'amount_paise' => 60000,
            'refunded_amount' => 0.00,
            'currency' => 'INR',
            'status' => 'captured',
            'signature_verified' => true,
            'paid_at' => now(),
        ]);

        // Bind a strict gateway mock that fails immediately if refundPayment() is ever called during webhooks.
        $gateway = Mockery::mock(RazorpayGatewayInterface::class);
        $gateway->shouldReceive('verifyWebhookSignature')
            ->andReturnUsing(function (string $rawBody, string $signature, string $secret) {
                $expected = hash_hmac('sha256', $rawBody, $secret);
                if (! hash_equals($expected, $signature)) {
                    throw new RuntimeException('Invalid signature');
                }

                return true;
            });
        $gateway->shouldNotReceive('refundPayment');
        $this->app->instance(RazorpayGatewayInterface::class, $gateway);
    }

    private function sendWebhook(string $eventId, string $eventType, array $refundEntity): \Illuminate\Testing\TestResponse
    {
        $rawBody = json_encode([
            'event' => $eventType,
            'payload' => [
                'refund' => [
                    'entity' => $refundEntity,
                ],
            ],
        ]);
        $signature = hash_hmac('sha256', $rawBody, $this->webhookSecret);

        return $this->call(
            'POST',
            route('webhooks.razorpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
                'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
            ],
            $rawBody
        );
    }

    public function test_1_orphan_full_refund_processed_reconciles_without_auto_wallet_credit(): void
    {
        $this->sendWebhook('evt_full_1', 'refund.processed', [
            'id' => 'rfnd_full_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 60000,
            'currency' => 'INR',
            'notes' => ['reason' => 'Customer cancelled order'],
        ])->assertOk()->assertJsonPath('status', 'processed');

        $refund = PaymentRefund::where('gateway_refund_id', 'rfnd_full_1')->firstOrFail();
        $this->assertSame('processed', $refund->status);
        $this->assertEquals(600.00, (float) $refund->amount);
        $this->assertEquals(0.00, (float) $refund->wallet_restored);
        $this->assertNotNull($refund->processed_at);

        $this->assertEquals(600.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertSame('refunded', $this->payment->fresh()->status);
        $this->assertSame('refunded', $this->order->fresh()->payment_status);

        // Must NOT auto-credit customer wallet solely because a webhook arrived
        $this->assertSame(0, WalletTransaction::where('order_id', $this->order->id)->count());
        $this->assertSame('committed', $this->order->fresh()->wallet_status);
    }

    public function test_2_orphan_partial_refund_updates_payment_only_not_full_order_refund(): void
    {
        $this->sendWebhook('evt_part_1', 'refund.processed', [
            'id' => 'rfnd_part_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 25000,
            'currency' => 'INR',
        ])->assertOk()->assertJsonPath('status', 'processed');

        $this->assertEquals(250.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertSame('partially_refunded', $this->payment->fresh()->status);
        $this->assertSame('paid', $this->order->fresh()->payment_status);
        $this->assertSame(0, WalletTransaction::where('order_id', $this->order->id)->count());
    }

    public function test_3_multiple_partial_refunds_accumulate_and_reject_over_refund(): void
    {
        $this->sendWebhook('evt_mp_1', 'refund.processed', [
            'id' => 'rfnd_mp_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 25000,
            'currency' => 'INR',
        ])->assertOk();

        $this->sendWebhook('evt_mp_2', 'refund.processed', [
            'id' => 'rfnd_mp_2',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 35000,
            'currency' => 'INR',
        ])->assertOk();

        $this->assertEquals(600.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertSame('refunded', $this->payment->fresh()->status);
        $this->assertSame('refunded', $this->order->fresh()->payment_status);

        // Over-refund must be rejected and NOT marked processed
        $this->sendWebhook('evt_mp_3', 'refund.processed', [
            'id' => 'rfnd_mp_3',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 1000,
            'currency' => 'INR',
        ])->assertStatus(400);

        $this->assertDatabaseMissing('payment_refunds', ['gateway_refund_id' => 'rfnd_mp_3']);
        $this->assertSame('failed', PaymentWebhookLog::where('event_id', 'evt_mp_3')->value('status'));
        $this->assertEquals(600.00, (float) $this->payment->fresh()->refunded_amount);
    }

    public function test_4_pending_refund_followed_by_processed_transitions_cleanly(): void
    {
        $this->sendWebhook('evt_pend_1', 'refund.created', [
            'id' => 'rfnd_pend_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 30000,
            'currency' => 'INR',
        ])->assertOk();

        $refund = PaymentRefund::where('gateway_refund_id', 'rfnd_pend_1')->firstOrFail();
        $this->assertSame('pending', $refund->status);
        $this->assertNull($refund->processed_at);
        $this->assertEquals(0.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertSame('captured', $this->payment->fresh()->status);
        $this->assertSame('paid', $this->order->fresh()->payment_status);

        // Now processed arrives
        $this->sendWebhook('evt_pend_2', 'refund.processed', [
            'id' => 'rfnd_pend_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 30000,
            'currency' => 'INR',
        ])->assertOk();

        $refund->refresh();
        $this->assertSame('processed', $refund->status);
        $this->assertNotNull($refund->processed_at);
        $this->assertEquals(300.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertSame('partially_refunded', $this->payment->fresh()->status);

        // Out-of-order pending event must NOT downgrade processed
        $this->sendWebhook('evt_pend_3', 'refund.created', [
            'id' => 'rfnd_pend_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 30000,
            'currency' => 'INR',
        ])->assertOk();

        $this->assertSame('processed', $refund->fresh()->status);
        $this->assertEquals(300.00, (float) $this->payment->fresh()->refunded_amount);
    }

    public function test_5_failed_refund_records_failed_without_increasing_refunded_amount_or_wallet(): void
    {
        $this->sendWebhook('evt_fail_1', 'refund.failed', [
            'id' => 'rfnd_fail_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 60000,
            'currency' => 'INR',
        ])->assertOk();

        $refund = PaymentRefund::where('gateway_refund_id', 'rfnd_fail_1')->firstOrFail();
        $this->assertSame('failed', $refund->status);
        $this->assertEquals(0.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertSame('captured', $this->payment->fresh()->status);
        $this->assertSame('paid', $this->order->fresh()->payment_status);
        $this->assertSame(0, WalletTransaction::where('order_id', $this->order->id)->count());
    }

    public function test_6_duplicate_event_and_duplicate_refund_id_are_idempotent(): void
    {
        $payload = [
            'id' => 'rfnd_dup_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 20000,
            'currency' => 'INR',
        ];

        $this->sendWebhook('evt_dup_1', 'refund.processed', $payload)->assertOk();
        // Same event_id replay
        $this->sendWebhook('evt_dup_1', 'refund.processed', $payload)->assertOk();
        // Different event_id, same gateway_refund_id
        $this->sendWebhook('evt_dup_2', 'refund.processed', $payload)->assertOk();

        $this->assertSame(1, PaymentRefund::where('gateway_refund_id', 'rfnd_dup_1')->count());
        $this->assertEquals(200.00, (float) $this->payment->fresh()->refunded_amount);
    }

    public function test_7_concurrent_orphan_refund_insert_recovers_via_unique_constraint(): void
    {
        // Pre-insert winner row (simulating sibling webhook committing before our INSERT)
        DB::table('payment_refunds')->insert([
            'payment_id' => $this->payment->id,
            'order_id' => $this->order->id,
            'admin_user_id' => null,
            'gateway_refund_id' => 'rfnd_race_1',
            'amount' => 200.00,
            'wallet_restored' => 0.00,
            'reason' => 'Winner pending',
            'status' => 'pending',
            'processed_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Simulate stale lookup on first check only, then UniqueConstraintViolationException on INSERT
        $staleUsed = false;
        PaymentRefund::addGlobalScope('simulate_orphan_race', function ($builder) use (&$staleUsed) {
            if (! $staleUsed) {
                $staleUsed = true;
                $builder->whereRaw('1 = 0');
            }
        });

        $injected = false;
        PaymentRefund::creating(function (PaymentRefund $model) use (&$injected) {
            if (! $injected && $model->gateway_refund_id === 'rfnd_race_1') {
                $injected = true;
                throw new UniqueConstraintViolationException('sqlite', 'insert into payment_refunds', [], new \RuntimeException('UNIQUE constraint failed'));
            }
        });

        try {
            $this->sendWebhook('evt_race_1', 'refund.processed', [
                'id' => 'rfnd_race_1',
                'payment_id' => 'pay_rzp_rfd_1',
                'amount' => 20000,
                'currency' => 'INR',
            ])->assertOk();
        } finally {
            PaymentRefund::clearBootedModels();
        }

        $this->assertSame(1, PaymentRefund::where('gateway_refund_id', 'rfnd_race_1')->count());
        $this->assertSame('processed', PaymentRefund::where('gateway_refund_id', 'rfnd_race_1')->value('status'));
        $this->assertEquals(200.00, (float) $this->payment->fresh()->refunded_amount);
    }

    public function test_8_existing_refund_receives_duplicate_or_mismatched_event_safely(): void
    {
        PaymentRefund::create([
            'payment_id' => $this->payment->id,
            'order_id' => $this->order->id,
            'gateway_refund_id' => 'rfnd_exist_1',
            'amount' => 600.00,
            'wallet_restored' => 400.00,
            'reason' => 'Admin full refund',
            'status' => 'processed',
            'processed_at' => now(),
        ]);
        $this->payment->update(['refunded_amount' => 600.00, 'status' => 'refunded']);

        // Duplicate processed event must never lower refunded_amount or duplicate row
        $this->sendWebhook('evt_exist_1', 'refund.processed', [
            'id' => 'rfnd_exist_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 60000,
            'currency' => 'INR',
        ])->assertOk();

        $this->assertSame(1, PaymentRefund::where('gateway_refund_id', 'rfnd_exist_1')->count());
        $this->assertEquals(600.00, (float) $this->payment->fresh()->refunded_amount);
    }

    public function test_9_unknown_payment_id_fails_cleanly_without_fabricating_refund(): void
    {
        $this->sendWebhook('evt_unknown_1', 'refund.processed', [
            'id' => 'rfnd_unknown_1',
            'payment_id' => 'pay_does_not_exist',
            'amount' => 10000,
            'currency' => 'INR',
        ])->assertStatus(400);

        $this->assertDatabaseMissing('payment_refunds', ['gateway_refund_id' => 'rfnd_unknown_1']);
        $this->assertSame('failed', PaymentWebhookLog::where('event_id', 'evt_unknown_1')->value('status'));
    }

    public function test_10_currency_mismatch_is_rejected_without_fabricating_refund(): void
    {
        $this->sendWebhook('evt_curr_1', 'refund.processed', [
            'id' => 'rfnd_curr_1',
            'payment_id' => 'pay_rzp_rfd_1',
            'amount' => 10000,
            'currency' => 'USD',
        ])->assertStatus(400);

        $this->assertDatabaseMissing('payment_refunds', ['gateway_refund_id' => 'rfnd_curr_1']);
        $this->assertSame('failed', PaymentWebhookLog::where('event_id', 'evt_curr_1')->value('status'));
    }
}
