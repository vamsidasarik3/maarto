<?php

namespace Tests\Feature;

use App\Contracts\RazorpayGatewayInterface;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\PaymentWebhookLog;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class RazorpayWebhookRetryAndIntentTest extends TestCase
{
    use RefreshDatabase;

    private string $webhookSecret = 'whsec_test_retry_456';

    private User $customer;

    private Order $order;

    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.razorpay.webhook_secret', $this->webhookSecret);

        $this->customer = User::create([
            'name' => 'Retry Tester',
            'phone' => '+919876550001',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);

        $this->order = Order::create([
            'order_number' => 'MRT-RTR-1001',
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
            'gateway_order_id' => 'order_rzp_rtr_1',
            'gateway_payment_id' => 'pay_rzp_rtr_1',
            'amount' => 600.00,
            'amount_paise' => 60000,
            'refunded_amount' => 0.00,
            'currency' => 'INR',
            'status' => 'captured',
            'signature_verified' => true,
            'paid_at' => now(),
        ]);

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

    public function test_previously_failed_webhook_event_is_retried_and_succeeds(): void
    {
        $payload = [
            'id' => 'rfnd_retry_ok_1',
            'payment_id' => 'pay_rzp_rtr_1',
            'amount' => 20000,
            'currency' => 'INR',
        ];

        // First attempt: simulate failed status (e.g. transient outage before payment existed / DB error)
        PaymentWebhookLog::create([
            'payment_gateway' => 'razorpay',
            'event_id' => 'evt_retry_ok_1',
            'event_type' => 'refund.processed',
            'gateway_payment_id' => 'pay_rzp_rtr_1',
            'signature_verified' => true,
            'status' => 'failed',
            'error_message' => 'Temporary DB failure',
        ]);

        // Redelivery of the exact same event_id MUST reprocess cleanly
        $this->sendWebhook('evt_retry_ok_1', 'refund.processed', $payload)
            ->assertOk()
            ->assertJsonPath('status', 'processed');

        $this->assertSame(1, PaymentWebhookLog::where('event_id', 'evt_retry_ok_1')->count());
        $this->assertNull(PaymentWebhookLog::where('event_id', 'evt_retry_ok_1')->value('error_message'));
        $this->assertSame(1, PaymentRefund::where('gateway_refund_id', 'rfnd_retry_ok_1')->count());
        $this->assertEquals(200.00, (float) $this->payment->fresh()->refunded_amount);
    }

    public function test_previously_processed_webhook_is_idempotent_on_redelivery(): void
    {
        $payload = [
            'id' => 'rfnd_idem_1',
            'payment_id' => 'pay_rzp_rtr_1',
            'amount' => 20000,
            'currency' => 'INR',
        ];

        $this->sendWebhook('evt_idem_1', 'refund.processed', $payload)->assertOk();
        $firstProcessedAt = PaymentWebhookLog::where('event_id', 'evt_idem_1')->value('processed_at');

        $this->travel(10)->seconds();

        $this->sendWebhook('evt_idem_1', 'refund.processed', $payload)
            ->assertOk()
            ->assertJsonPath('status', 'processed');

        $this->assertSame(1, PaymentRefund::where('gateway_refund_id', 'rfnd_idem_1')->count());
        $this->assertEquals(200.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertEquals($firstProcessedAt, PaymentWebhookLog::where('event_id', 'evt_idem_1')->value('processed_at'));
        $this->assertSame(0, WalletTransaction::where('order_id', $this->order->id)->count());
    }

    public function test_concurrent_requests_with_same_event_id_do_not_duplicate_reconciliation(): void
    {
        $payload = [
            'id' => 'rfnd_same_evt_1',
            'payment_id' => 'pay_rzp_rtr_1',
            'amount' => 30000,
            'currency' => 'INR',
        ];

        // Pre-insert a processed log row (simulating sibling request finishing right before our INSERT)
        PaymentWebhookLog::create([
            'payment_gateway' => 'razorpay',
            'event_id' => 'evt_same_race_1',
            'event_type' => 'refund.processed',
            'gateway_payment_id' => 'pay_rzp_rtr_1',
            'signature_verified' => true,
            'status' => 'processed',
            'processed_at' => now(),
        ]);

        // Simulate stale initial read followed by UniqueConstraintViolationException on event_id INSERT
        $staleUsed = false;
        PaymentWebhookLog::addGlobalScope('simulate_evt_race', function ($builder) use (&$staleUsed) {
            if (! $staleUsed) {
                $staleUsed = true;
                $builder->whereRaw('1 = 0');
            }
        });

        $injected = false;
        PaymentWebhookLog::creating(function (PaymentWebhookLog $model) use (&$injected) {
            if (! $injected && $model->event_id === 'evt_same_race_1') {
                $injected = true;
                throw new UniqueConstraintViolationException('sqlite', 'insert into payment_webhook_logs', [], new RuntimeException('UNIQUE constraint failed'));
            }
        });

        try {
            $this->sendWebhook('evt_same_race_1', 'refund.processed', $payload)
                ->assertOk()
                ->assertJsonPath('status', 'processed');
        } finally {
            PaymentWebhookLog::clearBootedModels();
        }

        $this->assertSame(0, PaymentRefund::where('gateway_refund_id', 'rfnd_same_evt_1')->count());
        $this->assertSame(1, PaymentWebhookLog::where('event_id', 'evt_same_race_1')->count());
    }

    public function test_invalid_webhook_data_remains_failed_with_diagnostics(): void
    {
        $this->sendWebhook('evt_bad_1', 'refund.processed', [
            'id' => 'rfnd_bad_1',
            'payment_id' => 'pay_rzp_rtr_1',
            'amount' => -500,
            'currency' => 'INR',
        ])->assertStatus(400);

        $log = PaymentWebhookLog::where('event_id', 'evt_bad_1')->firstOrFail();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('amount is missing or invalid', (string) $log->error_message);
        $this->assertSame(0, PaymentRefund::where('gateway_refund_id', 'rfnd_bad_1')->count());

        // Redelivery of the same invalid payload continues to fail safely without fabricating records
        $this->sendWebhook('evt_bad_1', 'refund.processed', [
            'id' => 'rfnd_bad_1',
            'payment_id' => 'pay_rzp_rtr_1',
            'amount' => -500,
            'currency' => 'INR',
        ])->assertStatus(400);

        $this->assertSame('failed', $log->fresh()->status);
        $this->assertSame(0, PaymentRefund::where('gateway_refund_id', 'rfnd_bad_1')->count());
    }

    public function test_deadlock_during_webhook_processing_marks_event_failed_with_zero_partial_records(): void
    {
        $injected = false;
        PaymentRefund::creating(function (PaymentRefund $model) use (&$injected) {
            if (! $injected && $model->gateway_refund_id === 'rfnd_dl_1') {
                $injected = true;
                $pdo = new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found', 0);
                $pdo->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];
                throw new QueryException('mysql', 'insert into payment_refunds', [], $pdo);
            }
        });

        try {
            $this->sendWebhook('evt_dl_1', 'refund.processed', [
                'id' => 'rfnd_dl_1',
                'payment_id' => 'pay_rzp_rtr_1',
                'amount' => 60000,
                'currency' => 'INR',
            ])->assertStatus(400);
        } finally {
            PaymentRefund::clearBootedModels();
        }

        $log = PaymentWebhookLog::where('event_id', 'evt_dl_1')->firstOrFail();
        $this->assertSame('failed', $log->status);
        $this->assertSame(0, PaymentRefund::where('gateway_refund_id', 'rfnd_dl_1')->count());
        $this->assertEquals(0.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertSame('paid', $this->order->fresh()->payment_status);
        $this->assertSame(0, WalletTransaction::where('order_id', $this->order->id)->count());

        // Subsequent retry of the exact same event_id succeeds cleanly
        $this->sendWebhook('evt_dl_1', 'refund.processed', [
            'id' => 'rfnd_dl_1',
            'payment_id' => 'pay_rzp_rtr_1',
            'amount' => 60000,
            'currency' => 'INR',
        ])->assertOk()->assertJsonPath('status', 'processed');

        $this->assertSame(1, PaymentRefund::where('gateway_refund_id', 'rfnd_dl_1')->count());
        $this->assertEquals(600.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertSame('refunded', $this->order->fresh()->payment_status);
    }

    public function test_wallet_restoration_intent_is_never_inferred_from_wallet_applied(): void
    {
        // Order has wallet_applied = 400 and wallet_status = 'committed'.
        // Even on a full processed refund webhook, NO wallet credit is created without explicit intent.
        $this->sendWebhook('evt_nointent_1', 'refund.processed', [
            'id' => 'rfnd_nointent_1',
            'payment_id' => 'pay_rzp_rtr_1',
            'amount' => 60000,
            'currency' => 'INR',
        ])->assertOk();

        $refund = PaymentRefund::where('gateway_refund_id', 'rfnd_nointent_1')->firstOrFail();
        $this->assertEquals(0.00, (float) $refund->wallet_restored);
        $this->assertSame('committed', $this->order->fresh()->wallet_status);
        $this->assertSame(0, WalletTransaction::where('order_id', $this->order->id)->count());
    }

    public function test_invalid_or_missing_signature_on_processed_event_returns_400_and_never_mutates_log(): void
    {
        $payload = [
            'id' => 'rfnd_sig_guard_1',
            'payment_id' => 'pay_rzp_rtr_1',
            'amount' => 20000,
            'currency' => 'INR',
        ];

        // First: legitimately signed webhook succeeds and records processed_at
        $this->sendWebhook('evt_sig_guard_1', 'refund.processed', $payload)
            ->assertOk()
            ->assertJsonPath('status', 'processed');

        $originalLog = PaymentWebhookLog::where('event_id', 'evt_sig_guard_1')->firstOrFail();
        $originalProcessedAt = $originalLog->processed_at;

        $this->travel(30)->seconds();

        $rawBody = json_encode([
            'event' => 'refund.processed',
            'payload' => ['refund' => ['entity' => $payload]],
        ]);

        // Submit the SAME processed event_id with an INVALID signature -> must return 400 (NOT 200)
        $this->call(
            'POST',
            route('webhooks.razorpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => 'invalid_forged_signature',
                'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_sig_guard_1',
            ],
            $rawBody
        )->assertStatus(400);

        // Submit the SAME processed event_id with a MISSING signature -> must return 400
        $this->call(
            'POST',
            route('webhooks.razorpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_sig_guard_1',
            ],
            $rawBody
        )->assertStatus(400);

        // Existing processed event MUST remain processed with unchanged processed_at
        $refreshed = $originalLog->fresh();
        $this->assertSame('processed', $refreshed->status);
        $this->assertEquals($originalProcessedAt, $refreshed->processed_at);
        $this->assertNull($refreshed->error_message);
        $this->assertSame(1, PaymentRefund::where('gateway_refund_id', 'rfnd_sig_guard_1')->count());
        $this->assertSame(0, WalletTransaction::where('order_id', $this->order->id)->count());

        // Correctly signed duplicate still returns HTTP 200 cleanly
        $this->sendWebhook('evt_sig_guard_1', 'refund.processed', $payload)
            ->assertOk()
            ->assertJsonPath('status', 'processed');
        $this->assertEquals($originalProcessedAt, $originalLog->fresh()->processed_at);
    }

    public function test_invalid_signature_on_new_event_creates_no_refund_or_wallet_records(): void
    {
        $rawBody = json_encode([
            'event' => 'refund.processed',
            'payload' => [
                'refund' => [
                    'entity' => [
                        'id' => 'rfnd_forged_99',
                        'payment_id' => 'pay_rzp_rtr_1',
                        'amount' => 60000,
                        'currency' => 'INR',
                    ],
                ],
            ],
        ]);

        $this->call(
            'POST',
            route('webhooks.razorpay'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => 'forged_sig',
                'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_forged_99',
            ],
            $rawBody
        )->assertStatus(400);

        $this->assertDatabaseMissing('payment_webhook_logs', ['event_id' => 'evt_forged_99']);
        $this->assertDatabaseMissing('payment_refunds', ['gateway_refund_id' => 'rfnd_forged_99']);
        $this->assertSame(0, WalletTransaction::where('order_id', $this->order->id)->count());
        $this->assertEquals(0.00, (float) $this->payment->fresh()->refunded_amount);
        $this->assertSame('paid', $this->order->fresh()->payment_status);
    }
}
