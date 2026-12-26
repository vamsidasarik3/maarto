<?php

namespace Tests\Feature;

use App\Contracts\RazorpayGatewayInterface;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\PaymentWebhookLog;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Admin\SettingsService;
use App\Services\Payments\RazorpayApiGateway;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class RazorpaySandboxIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $keySecret = 'rzp_test_secret_sandbox_123';
    private string $webhookSecret = 'rzp_webhook_secret_sandbox_123';
    private string $mockFetchedStatus = 'captured';
    private int $mockFetchedAmountPaise = 0;
    private ?string $mockFetchedOrderId = null;
    private int $orderSeq = 1;
    private int $refundSeq = 1;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingSeeder::class, PermissionSeeder::class, AdminUserSeeder::class]);

        Setting::where('key', 'payment_razorpay_enabled')->update(['value' => '1']);
        app(SettingsService::class)->clearCache();

        config()->set('services.razorpay.key_id', 'rzp_test_sandbox_123');
        config()->set('services.razorpay.key_secret', $this->keySecret);
        config()->set('services.razorpay.webhook_secret', $this->webhookSecret);
        config()->set('services.razorpay.mode', 'sandbox');

        $this->category = Category::create([
            'name' => 'Home Care',
            'slug' => 'home-care',
            'type' => 'product',
            'is_active' => true,
        ]);

        $test = $this;
        $this->app->bind(RazorpayGatewayInterface::class, function () use ($test) {
            return new class($test) implements RazorpayGatewayInterface {
                public function __construct(private RazorpaySandboxIntegrationTest $t)
                {
                }

                public function isConfigured(): bool
                {
                    return true;
                }

                public function getPublicKeyId(): string
                {
                    return 'rzp_test_sandbox_123';
                }

                public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
                {
                    $id = 'order_test_' . $this->t->nextOrderSeq();
                    $this->t->setMockFetch($amountPaise, $id, 'captured');

                    return ['id' => $id, 'amount' => $amountPaise, 'currency' => 'INR', 'receipt' => $receipt];
                }

                public function fetchPayment(string $gatewayPaymentId): array
                {
                    return [
                        'id' => $gatewayPaymentId,
                        'order_id' => $this->t->getMockOrderId(),
                        'amount' => $this->t->getMockAmountPaise(),
                        'currency' => 'INR',
                        'status' => $this->t->getMockStatus(),
                        'method' => 'upi',
                    ];
                }

                public function fetchOrderPayments(string $gatewayOrderId): array
                {
                    return [[
                        'id' => 'pay_reconciled_1',
                        'order_id' => $gatewayOrderId,
                        'amount' => $this->t->getMockAmountPaise(),
                        'currency' => 'INR',
                        'status' => $this->t->getMockStatus(),
                        'method' => 'card',
                    ]];
                }

                public function verifyPaymentSignature(array $attributes): void
                {
                    $expected = hash_hmac('sha256', $attributes['razorpay_order_id'] . '|' . $attributes['razorpay_payment_id'], $this->t->getKeySecret());
                    if (! hash_equals($expected, (string) $attributes['razorpay_signature'])) {
                        throw new RuntimeException('Invalid payment signature.');
                    }
                }

                public function verifyWebhookSignature(string $rawBody, string $signature, string $webhookSecret): void
                {
                    $expected = hash_hmac('sha256', $rawBody, $webhookSecret);
                    if (! hash_equals($expected, $signature)) {
                        throw new RuntimeException('Invalid webhook signature.');
                    }
                }

                public function refundPayment(string $gatewayPaymentId, int $amountPaise, array $notes = []): array
                {
                    return [
                        'id' => 'rfnd_test_' . $this->t->nextRefundSeq(),
                        'payment_id' => $gatewayPaymentId,
                        'amount' => $amountPaise,
                        'status' => 'processed',
                    ];
                }
            };
        });
    }

    public function nextOrderSeq(): int { return $this->orderSeq++; }
    public function nextRefundSeq(): int { return $this->refundSeq++; }
    public function getKeySecret(): string { return $this->keySecret; }
    public function setMockFetch(int $paise, ?string $orderId, string $status): void {
        $this->mockFetchedAmountPaise = $paise;
        $this->mockFetchedOrderId = $orderId;
        $this->mockFetchedStatus = $status;
    }
    public function getMockAmountPaise(): int { return $this->mockFetchedAmountPaise; }
    public function getMockOrderId(): ?string { return $this->mockFetchedOrderId; }
    public function getMockStatus(): string { return $this->mockFetchedStatus; }

    private function signPayment(string $orderId, string $paymentId): string
    {
        return hash_hmac('sha256', $orderId . '|' . $paymentId, $this->keySecret);
    }

    private function setupCustomerWithOrder(string $email = 'rzp@example.com', float $walletCredit = 0.0): array
    {
        $customer = User::create([
            'name' => 'RZP Tester',
            'email' => $email,
            'phone' => '+919876543210',
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);

        $addr = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'RZP Tester',
            'phone' => '+919876543210',
            'address_line_1' => 'Street 1',
            'city' => 'Hyderabad',
            'postal_code' => '500033',
            'is_default' => true,
        ]);

        if ($walletCredit > 0) {
            WalletTransaction::create([
                'user_id' => $customer->id,
                'type' => 'credit',
                'category' => 'promo',
                'amount' => $walletCredit,
                'description' => 'Promo credit',
                'status' => 'completed',
            ]);
        }

        $product = Product::create([
            'category_id' => $this->category->id,
            'title' => 'Cleaner',
            'slug' => 'cleaner-' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'price' => 500.00,
            'tax_rate' => 18.00,
            'stock_qty' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($customer, 'web');
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'razorpay',
            'apply_wallet' => $walletCredit > 0 ? '1' : '0',
        ])->assertRedirect();

        $order = Order::where('user_id', $customer->id)->firstOrFail();

        return [$customer, $order, $addr, $product];
    }

    public function test_successful_wallet_plus_razorpay_verification_idempotency_and_refunds(): void
    {
        // 500 + 18% GST (90) + 49 delivery = 639 total; -100 wallet reserved => 539 Razorpay payable
        [$customer, $order] = $this->setupCustomerWithOrder('mix@example.com', 100.00);
        $this->assertSame('reserved', $order->wallet_status);
        $this->assertEquals(0.0, $customer->fresh()->walletBalance()); // reserved wallet cannot be double-spent

        // Visit payment page -> creates Razorpay order (and reuses on second visit)
        $this->get(route('payments.razorpay.pay', $order))->assertStatus(200)->assertDontSee($this->keySecret);
        $this->get(route('payments.razorpay.pay', $order))->assertStatus(200);
        $this->assertEquals(1, Payment::where('order_id', $order->id)->count());

        $payment = Payment::where('order_id', $order->id)->firstOrFail();
        $this->assertEquals(53900, $payment->amount_paise);

        // Invalid signature rejected
        $this->postJson(route('payments.razorpay.verify', $order), [
            'razorpay_order_id' => $payment->gateway_order_id,
            'razorpay_payment_id' => 'pay_test_1',
            'razorpay_signature' => 'bad_sig',
        ])->assertStatus(422);

        // Incorrect amount rejected
        $this->mockFetchedAmountPaise = 100;
        $this->postJson(route('payments.razorpay.verify', $order), [
            'razorpay_order_id' => $payment->gateway_order_id,
            'razorpay_payment_id' => 'pay_test_1',
            'razorpay_signature' => $this->signPayment($payment->gateway_order_id, 'pay_test_1'),
        ])->assertStatus(422);

        // Invalid order ID rejected
        $this->postJson(route('payments.razorpay.verify', $order), [
            'razorpay_order_id' => 'order_foreign_999',
            'razorpay_payment_id' => 'pay_test_1',
            'razorpay_signature' => $this->signPayment('order_foreign_999', 'pay_test_1'),
        ])->assertStatus(422);

        // Valid verification succeeds & commits wallet
        $this->mockFetchedAmountPaise = 53900;
        $this->postJson(route('payments.razorpay.verify', $order), [
            'razorpay_order_id' => $payment->gateway_order_id,
            'razorpay_payment_id' => 'pay_test_1',
            'razorpay_signature' => $this->signPayment($payment->gateway_order_id, 'pay_test_1'),
        ])->assertStatus(200)->assertJsonPath('verified', true);

        // Duplicate callback with same payment ID is idempotent
        $this->postJson(route('payments.razorpay.verify', $order), [
            'razorpay_order_id' => $payment->gateway_order_id,
            'razorpay_payment_id' => 'pay_test_1',
            'razorpay_signature' => $this->signPayment($payment->gateway_order_id, 'pay_test_1'),
        ])->assertStatus(200);

        // Different payment ID against already-captured order is rejected
        $this->postJson(route('payments.razorpay.verify', $order), [
            'razorpay_order_id' => $payment->gateway_order_id,
            'razorpay_payment_id' => 'pay_test_other_2',
            'razorpay_signature' => $this->signPayment($payment->gateway_order_id, 'pay_test_other_2'),
        ])->assertStatus(422);

        // Refreshing order detail page preserves paid/confirmed status
        $this->get(route('orders.show', $order))->assertStatus(200)->assertSee('paid', false)->assertSee('Confirmed', false);

        $order->refresh();
        $payment->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->status);
        $this->assertSame('committed', $order->wallet_status);
        $this->assertTrue($payment->signature_verified);

        // Customer payment history shows transaction
        $this->get(route('payments.history'))->assertStatus(200)->assertSee('pay_test_1');

        // Admin partial + full refund restores committed wallet once
        $admin = AdminUser::firstOrFail();
        $this->actingAs($admin, 'admin');

        $this->post(route('admin.payments.refund', $payment), ['amount' => 200, 'reason' => 'Partial item refund'])
            ->assertSessionHas('success');
        $this->assertSame('partially_refunded', $payment->fresh()->status);
        $this->assertEquals(0.0, $customer->fresh()->walletBalance());

        $this->post(route('admin.payments.refund', $payment), ['amount' => 339, 'reason' => 'Full remainder refund', 'restore_wallet' => '1'])
            ->assertSessionHas('success');
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertEquals(100.0, $customer->fresh()->walletBalance());
        $this->assertEquals(2, PaymentRefund::where('payment_id', $payment->id)->count());
    }

    public function test_failed_payment_releases_wallet_retry_works_and_reconcile_handles_timeout(): void
    {
        [$customer, $order] = $this->setupCustomerWithOrder('retry@example.com', 100.00);
        $this->get(route('payments.razorpay.pay', $order))->assertStatus(200);
        $payment = Payment::where('order_id', $order->id)->firstOrFail();

        // Failure releases reserved wallet hold
        $this->postJson(route('payments.razorpay.fail', $order), [
            'razorpay_order_id' => $payment->gateway_order_id,
            'reason' => 'Card declined',
        ])->assertStatus(200);

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->wallet_status);
        $this->assertEquals(100.0, $customer->fresh()->walletBalance());

        // Customer can retry payment against existing unpaid order
        $this->get(route('payments.razorpay.pay', $order))->assertStatus(200);
        $retryPayment = Payment::where('order_id', $order->id)->latest('id')->firstOrFail();
        $this->assertNotEquals($payment->id, $retryPayment->id);

        // Simulate callback timed out but gateway actually captured -> reconcile recovers order!
        $this->mockFetchedAmountPaise = $retryPayment->amount_paise;
        $this->mockFetchedStatus = 'captured';
        $this->post(route('payments.razorpay.reconcile', $order))->assertRedirect(route('orders.show', $order));
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_webhooks_idempotency_out_of_order_and_authorization(): void
    {
        [$customer, $order] = $this->setupCustomerWithOrder('wh@example.com', 0.0);
        $other = User::create([
            'name' => 'Intruder', 'email' => 'intruder@example.com', 'phone' => '+919800000001',
            'password' => Hash::make('Secret123!'), 'status' => 'active',
            'email_verified_at' => now(), 'onboarding_completed_at' => now(),
        ]);

        $this->get(route('payments.razorpay.pay', $order))->assertStatus(200);
        $payment = Payment::where('order_id', $order->id)->firstOrFail();

        // Unauthorized customer blocked
        $this->actingAs($other, 'web');
        $this->get(route('payments.razorpay.pay', $order))->assertStatus(403);
        $this->post(route('payments.razorpay.reconcile', $order))->assertStatus(403);

        // Invalid webhook signature rejected
        $body = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_wh_1', 'order_id' => $payment->gateway_order_id, 'status' => 'captured', 'method' => 'upi']]],
        ]);

        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'HTTP_X-Razorpay-Signature' => 'bad',
            'HTTP_X-Razorpay-Event-Id' => 'evt_1',
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(400);

        // Valid webhook processed
        $sig = hash_hmac('sha256', $body, $this->webhookSecret);
        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'HTTP_X-Razorpay-Signature' => $sig,
            'HTTP_X-Razorpay-Event-Id' => 'evt_1',
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(200)->assertJsonPath('status', 'processed');

        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);

        // Duplicate webhook is idempotent
        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'HTTP_X-Razorpay-Signature' => $sig,
            'HTTP_X-Razorpay-Event-Id' => 'evt_1',
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(200);
        $this->assertEquals(1, PaymentWebhookLog::where('event_id', 'evt_1')->count());

        // Out-of-order payment.authorized does NOT downgrade captured payment
        $authBody = json_encode([
            'event' => 'payment.authorized',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_wh_1', 'order_id' => $payment->gateway_order_id, 'status' => 'authorized']]],
        ]);
        $authSig = hash_hmac('sha256', $authBody, $this->webhookSecret);
        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'HTTP_X-Razorpay-Signature' => $authSig,
            'HTTP_X-Razorpay-Event-Id' => 'evt_2',
            'CONTENT_TYPE' => 'application/json',
        ], $authBody)->assertStatus(200);
        $this->assertSame('captured', $payment->fresh()->status);

        // Missing webhook secret fails loudly (never silently disables verification)
        config()->set('services.razorpay.webhook_secret', '');
        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'HTTP_X-Razorpay-Signature' => $sig,
            'HTTP_X-Razorpay-Event-Id' => 'evt_missing_secret',
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(400);
    }

    public function test_mode_validation_prefix_matching_and_no_secret_leak_in_checkout(): void
    {
        // Sandbox mode accepts matching rzp_test_ key only
        config()->set('services.razorpay.mode', 'sandbox');
        config()->set('services.razorpay.key_id', 'rzp_test_sandbox_ok');
        config()->set('services.razorpay.key_secret', 'sec_test_placeholder');
        $gateway = app(RazorpayApiGateway::class);
        $this->assertTrue($gateway->isConfigured());
        $this->assertSame('rzp_test_sandbox_ok', $gateway->getPublicKeyId());

        // Sandbox rejects rzp_live_ key mismatch
        config()->set('services.razorpay.key_id', 'rzp_live_wrong_in_sandbox');
        $this->assertFalse($gateway->isConfigured());
        $this->assertSame('', $gateway->getPublicKeyId());

        // Live mode accepts matching rzp_live_ key only (no real network call)
        config()->set('services.razorpay.mode', 'live');
        config()->set('services.razorpay.key_id', 'rzp_live_mock_ok');
        config()->set('services.razorpay.key_secret', 'sec_live_placeholder');
        $this->assertTrue($gateway->isConfigured());
        $this->assertSame('rzp_live_mock_ok', $gateway->getPublicKeyId());

        // Live rejects rzp_test_ key mismatch
        config()->set('services.razorpay.key_id', 'rzp_test_wrong_in_live');
        $this->assertFalse($gateway->isConfigured());
        $this->assertSame('', $gateway->getPublicKeyId());

        // Invalid mode is rejected loudly
        config()->set('services.razorpay.mode', 'staging');
        config()->set('services.razorpay.key_id', 'rzp_test_sandbox_ok');
        $this->assertFalse($gateway->isConfigured());
        $this->assertSame('', $gateway->getPublicKeyId());

        try {
            $gateway->createOrder(1000, 'RCPT-INVALID');
            $this->fail('Expected RuntimeException for invalid Razorpay mode.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Invalid Razorpay mode', $e->getMessage());
        }
    }

    public function test_mobile_only_otp_customer_checkout_page_handles_null_email_and_hides_secrets(): void
    {
        $customer = User::create([
            'name' => 'OTP Customer',
            'email' => null,
            'phone' => '+919900112233',
            'phone_verified_at' => now(),
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
            'onboarding_completed_at' => now(),
        ]);

        $addr = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'OTP Customer',
            'phone' => '+919900112233',
            'address_line_1' => 'Lane 2',
            'city' => 'Hyderabad',
            'postal_code' => '500081',
            'is_default' => true,
        ]);

        $product = Product::create([
            'category_id' => $this->category->id,
            'title' => 'Filter',
            'slug' => 'filter-' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'price' => 300.00,
            'tax_rate' => 18.00,
            'stock_qty' => 5,
            'is_active' => true,
        ]);

        $this->actingAs($customer, 'web');
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'razorpay',
        ])->assertRedirect();

        $order = Order::where('user_id', $customer->id)->firstOrFail();

        $response = $this->get(route('payments.razorpay.pay', $order));
        $response->assertStatus(200)
            ->assertSee('SANDBOX Mode')
            ->assertSee('rzp_test_sandbox_123')
            ->assertSee('Not provided')
            ->assertDontSee($this->keySecret)
            ->assertDontSee($this->webhookSecret);
    }

    public function test_cancelled_checkout_keeps_order_pending_and_allows_retry(): void
    {
        [, $order] = $this->setupCustomerWithOrder('cancel@example.com', 0.0);

        // Customer opens checkout page (creates gateway order) and dismisses modal without paying
        $this->get(route('payments.razorpay.pay', $order))->assertStatus(200);
        $firstPayment = Payment::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('created', $firstPayment->status);
        $this->assertSame('pending', $order->fresh()->payment_status);

        // Re-opening checkout reuses the open gateway order
        $this->get(route('payments.razorpay.pay', $order))->assertStatus(200);
        $this->assertSame(1, Payment::where('order_id', $order->id)->count());

        // Completing payment on retry succeeds
        $this->mockFetchedAmountPaise = $firstPayment->amount_paise;
        $this->postJson(route('payments.razorpay.verify', $order), [
            'razorpay_order_id' => $firstPayment->gateway_order_id,
            'razorpay_payment_id' => 'pay_retry_ok',
            'razorpay_signature' => $this->signPayment($firstPayment->gateway_order_id, 'pay_retry_ok'),
        ])->assertStatus(200)->assertJsonPath('verified', true);

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_webhook_amount_mismatch_is_rejected_and_does_not_mark_paid(): void
    {
        [, $order] = $this->setupCustomerWithOrder('wh-amt@example.com', 0.0);
        $this->get(route('payments.razorpay.pay', $order))->assertStatus(200);
        $payment = Payment::where('order_id', $order->id)->firstOrFail();

        $body = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_tampered_1',
                'order_id' => $payment->gateway_order_id,
                'amount' => 100,
                'status' => 'captured',
            ]]],
        ]);
        $sig = hash_hmac('sha256', $body, $this->webhookSecret);

        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'HTTP_X-Razorpay-Signature' => $sig,
            'HTTP_X-Razorpay-Event-Id' => 'evt_tampered',
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(400);

        $this->assertSame('created', $payment->fresh()->status);
        $this->assertSame('pending', $order->fresh()->payment_status);
    }
}
