<?php

namespace Tests\Feature;

use App\Contracts\RazorpayGatewayInterface;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CustomerAddress;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\EventRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Admin\SettingsService;
use App\Services\ReferralService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class Batch01ARemediationTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;
    private Product $product;
    private string $keySecret = 'b01a_test_secret';
    private int $mockPaise = 0;
    private string $mockOrderId = 'order_b01a_1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingSeeder::class, PermissionSeeder::class, AdminUserSeeder::class]);
        Setting::where('key', 'payment_razorpay_enabled')->update(['value' => '1']);
        app(SettingsService::class)->clearCache();

        config()->set('services.razorpay.mode', 'sandbox');
        config()->set('services.razorpay.key_id', 'rzp_test_b01a_123');
        config()->set('services.razorpay.key_secret', $this->keySecret);

        $this->category = Category::create([
            'name' => 'Appliances',
            'slug' => 'appliances',
            'type' => 'product',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'category_id' => $this->category->id,
            'title' => 'Mixer Grinder',
            'slug' => 'mixer-grinder',
            'sku' => 'SKU-B01A-1',
            'price' => 500.00,
            'tax_rate' => 18.00,
            'stock_qty' => 10,
            'is_active' => true,
        ]);

        $t = $this;
        $this->app->bind(RazorpayGatewayInterface::class, fn () => new class($t) implements RazorpayGatewayInterface {
            public function __construct(private Batch01ARemediationTest $test) {}
            public function isConfigured(): bool { return true; }
            public function getPublicKeyId(): string { return 'rzp_test_b01a_123'; }
            public function createOrder(int $amountPaise, string $receipt, array $notes = []): array {
                $this->test->setMockOrder('order_b01a_1', $amountPaise);
                return ['id' => 'order_b01a_1', 'amount' => $amountPaise, 'currency' => 'INR'];
            }
            public function fetchPayment(string $id): array {
                return ['id' => $id, 'order_id' => $this->test->getMockOrderId(), 'amount' => $this->test->getMockPaise(), 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi'];
            }
            public function fetchOrderPayments(string $id): array { return []; }
            public function verifyPaymentSignature(array $a): void {
                $expected = hash_hmac('sha256', $a['razorpay_order_id'] . '|' . $a['razorpay_payment_id'], $this->test->getSecret());
                if (! hash_equals($expected, (string) $a['razorpay_signature'])) {
                    throw new RuntimeException('Invalid signature');
                }
            }
            public function verifyWebhookSignature(string $b, string $s, string $w): void {}
            public function refundPayment(string $id, int $amt, array $n = []): array {
                return ['id' => 'rfnd_b01a_1', 'payment_id' => $id, 'amount' => $amt, 'status' => 'processed'];
            }
        });
    }

    public function setMockOrder(string $id, int $paise): void { $this->mockOrderId = $id; $this->mockPaise = $paise; }
    public function getMockOrderId(): string { return $this->mockOrderId; }
    public function getMockPaise(): int { return $this->mockPaise; }
    public function getSecret(): string { return $this->keySecret; }

    private function makeCustomer(string $email, string $phone, float $wallet = 0.0): array
    {
        $user = User::create([
            'name' => 'Buyer ' . substr($phone, -4),
            'email' => $email,
            'phone' => $phone,
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
        ]);

        $addr = CustomerAddress::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'recipient_name' => $user->name,
            'phone' => $phone,
            'address_line_1' => 'Plot 12',
            'city' => 'Hyderabad',
            'postal_code' => '500081',
            'is_default' => true,
        ]);

        if ($wallet > 0) {
            WalletTransaction::create([
                'user_id' => $user->id,
                'type' => 'credit',
                'category' => 'promo',
                'amount' => $wallet,
                'description' => 'Seed wallet',
                'reference' => 'SEED-' . $user->id,
                'status' => 'completed',
            ]);
        }

        return [$user, $addr];
    }

    // ------------------------------------------------------------------
    // R002: Legacy POST /cart/checkout delegates to canonical CheckoutController
    // ------------------------------------------------------------------
    public function test_r002_legacy_cart_checkout_uses_canonical_flow_and_records_coupon_usage(): void
    {
        [$user, $addr] = $this->makeCustomer('leg@example.com', '+919000000001');
        $coupon = Coupon::create([
            'code' => 'SAVE50',
            'type' => 'fixed',
            'value' => 50,
            'min_order_amount' => 100,
            'usage_limit' => 1,
            'per_user_limit' => 1,
            'is_active' => true,
            'expires_at' => now()->addDays(5),
        ]);

        $this->actingAs($user, 'web');
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->post(route('cart.coupon.apply'), ['coupon_code' => 'SAVE50'])->assertSessionHas('success');

        // Client tries to tamper payable_amount -> ignored server-side!
        $this->post(route('cart.checkout'), [
            'address_id' => $addr->id,
            'payable_amount' => 1.00,
            'total_amount' => 1.00,
        ])->assertRedirect();

        $order = Order::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('cod', $order->payment_method);
        $this->assertGreaterThan(400.0, (float) $order->payable_amount);
        $this->assertSame(1, CouponUsage::where('coupon_id', $coupon->id)->where('order_id', $order->id)->count());

        // Duplicate checkout submission on empty cart is blocked
        $this->post(route('cart.checkout'), ['address_id' => $addr->id])->assertRedirect(route('cart.index'));
        $this->assertSame(1, Order::where('user_id', $user->id)->count());

        // Reusing single-use coupon is now rejected
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->post(route('cart.coupon.apply'), ['coupon_code' => 'SAVE50'])->assertSessionHasErrors('coupon_code');
    }

    public function test_r002_wallet_only_insufficient_wallet_referral_and_partial_razorpay_flows(): void
    {
        [$referrer] = $this->makeCustomer('ref@example.com', '+919000000002');
        [$user, $addr] = $this->makeCustomer('wal@example.com', '+919000000003', 100.00);

        Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => $user->id,
            'code' => 'REF-TEST-1',
            'status' => 'completed',
            'reward_amount' => 50,
            'credited_at' => now(),
        ]);

        $this->actingAs($user, 'web');
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);

        // Insufficient wallet-only payment blocked cleanly
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'wallet',
        ])->assertSessionHas('error');
        $this->assertSame(0, Order::where('user_id', $user->id)->count());

        // Partial wallet + referral + Razorpay online payment
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'razorpay',
            'apply_wallet' => '1',
            'apply_referral' => '1',
        ])->assertRedirect();

        $order = Order::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('reserved', $order->wallet_status);
        $this->assertEquals(0.0, $user->fresh()->walletBalance());

        // Payment failure releases reserved wallet cleanly
        $this->get(route('payments.razorpay.pay', $order))->assertOk();
        $payment = Payment::where('order_id', $order->id)->firstOrFail();
        $this->postJson(route('payments.razorpay.fail', $order), [
            'razorpay_order_id' => $payment->gateway_order_id,
            'reason' => 'Declined',
        ])->assertOk();
        $this->assertEquals(100.0, $user->fresh()->walletBalance());

        // Retry with full wallet balance works end-to-end
        WalletTransaction::create([
            'user_id' => $user->id,
            'type' => 'credit',
            'category' => 'promo',
            'amount' => 1000.00,
            'description' => 'Top up',
            'reference' => 'TOPUP-1',
            'status' => 'completed',
        ]);
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'wallet',
        ])->assertRedirect();
        $paidOrder = Order::where('user_id', $user->id)->where('payment_method', 'wallet')->firstOrFail();
        $this->assertSame('paid', $paidOrder->payment_status);
        $this->assertSame('committed', $paidOrder->wallet_status);
    }

    // ------------------------------------------------------------------
    // R003: Composite uniqueness on wallet_transactions (reference, type, category)
    // ------------------------------------------------------------------
    public function test_r003_wallet_reference_uniqueness_allows_nulls_and_distinct_types_blocks_duplicates(): void
    {
        [$user] = $this->makeCustomer('uniq@example.com', '+919000000004');

        // Multiple historical NULL references remain permitted
        WalletTransaction::create(['user_id' => $user->id, 'type' => 'credit', 'category' => 'promo', 'amount' => 10, 'description' => 'Null 1', 'reference' => null, 'status' => 'completed']);
        WalletTransaction::create(['user_id' => $user->id, 'type' => 'credit', 'category' => 'promo', 'amount' => 20, 'description' => 'Null 2', 'reference' => null, 'status' => 'completed']);

        // Same reference allowed for distinct (type, category) — e.g. order debit vs refund credit
        WalletTransaction::create(['user_id' => $user->id, 'type' => 'debit', 'category' => 'order_payment', 'amount' => 50, 'description' => 'Debit', 'reference' => 'ORD-UNIQ-1', 'status' => 'completed']);
        WalletTransaction::create(['user_id' => $user->id, 'type' => 'credit', 'category' => 'refund', 'amount' => 50, 'description' => 'Refund', 'reference' => 'ORD-UNIQ-1', 'status' => 'completed']);

        $this->assertEquals(30.0, $user->fresh()->walletBalance()); // 10 + 20 - 50 + 50

        // Exact duplicate (reference, type, category) is rejected at raw DB level!
        try {
            WalletTransaction::create(['user_id' => $user->id, 'type' => 'credit', 'category' => 'refund', 'amount' => 50, 'description' => 'Dup Refund', 'reference' => 'ORD-UNIQ-1', 'status' => 'completed']);
            $this->fail('Expected UniqueConstraintViolationException on duplicate (reference, type, category).');
        } catch (UniqueConstraintViolationException) {
            $this->assertTrue(true);
        }

        // createIdempotent() rejects blank reference loudly for automated financial ops
        try {
            WalletTransaction::createIdempotent('   ', 'credit', 'referral', ['user_id' => $user->id, 'amount' => 10, 'status' => 'completed']);
            $this->fail('Expected InvalidArgumentException on blank reference.');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }

        // Retrying all 4 financial operation types via createIdempotent() returns existing rows with zero duplicates
        $debit1 = WalletTransaction::createIdempotent('ORD-RACE-1', 'debit', 'order_payment', ['user_id' => $user->id, 'amount' => 10, 'description' => 'Debit 1', 'status' => 'completed']);
        $debit2 = WalletTransaction::createIdempotent('ORD-RACE-1', 'debit', 'order_payment', ['user_id' => $user->id, 'amount' => 10, 'description' => 'Debit 2', 'status' => 'completed']);
        $this->assertSame($debit1->id, $debit2->id);

        $refund1 = WalletTransaction::createIdempotent('REFUND-WALLET-ORD-RACE-1', 'credit', 'refund', ['user_id' => $user->id, 'amount' => 10, 'description' => 'Refund 1', 'status' => 'completed']);
        $refund2 = WalletTransaction::createIdempotent('REFUND-WALLET-ORD-RACE-1', 'credit', 'refund', ['user_id' => $user->id, 'amount' => 10, 'description' => 'Refund 2', 'status' => 'completed']);
        $this->assertSame($refund1->id, $refund2->id);

        $comm1 = WalletTransaction::createIdempotent('REF-COMM-999', 'credit', 'referral', ['user_id' => $user->id, 'amount' => 40, 'description' => 'Comm 1', 'status' => 'completed']);
        $comm2 = WalletTransaction::createIdempotent('REF-COMM-999', 'credit', 'referral', ['user_id' => $user->id, 'amount' => 40, 'description' => 'Comm 2', 'status' => 'completed']);
        $this->assertSame($comm1->id, $comm2->id);

        $rev1 = WalletTransaction::createIdempotent('REF-REV-999', 'debit', 'adjustment', ['user_id' => $user->id, 'amount' => 40, 'description' => 'Rev 1', 'status' => 'completed']);
        $rev2 = WalletTransaction::createIdempotent('REF-REV-999', 'debit', 'adjustment', ['user_id' => $user->id, 'amount' => 40, 'description' => 'Rev 2', 'status' => 'completed']);
        $this->assertSame($rev1->id, $rev2->id);

        // Simulated concurrent INSERT collision:
        // 1. Insert the committed winning row ahead of time.
        // 2. Hide it ONLY from the very first pre-check SELECT (simulating snapshot before Connection A committed).
        // 3. createIdempotent() hits the real DB UNIQUE constraint inside the nested SAVEPOINT,
        //    rolls back only the colliding INSERT, and recovers via lockForUpdate() current read!
        \Illuminate\Support\Facades\DB::table('wallet_transactions')->insert([
            'user_id' => $user->id,
            'type' => 'credit',
            'category' => 'referral',
            'amount' => 25.00,
            'description' => 'Winner row committed concurrently',
            'reference' => 'RACE-WIN-1',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $hideOnce = true;
        WalletTransaction::addGlobalScope('simulate_stale_snapshot', function ($builder) use (&$hideOnce) {
            if ($hideOnce) {
                $hideOnce = false;
                $builder->where('reference', '!=', 'RACE-WIN-1');
            }
        });

        try {
            $recovered = WalletTransaction::createIdempotent('RACE-WIN-1', 'credit', 'referral', [
                'user_id' => $user->id,
                'amount' => 25.00,
                'description' => 'Loser racing request',
                'status' => 'completed',
            ]);
        } finally {
            // Re-run cleanly without the temporary test scope
            $this->assertFalse($hideOnce, 'Stale snapshot scope must have executed on the pre-check.');
        }

        $this->assertSame('Winner row committed concurrently', $recovered->description);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('wallet_transactions')->where('reference', 'RACE-WIN-1')->count());

        // Financial attribute conflict checks: same (reference, type, category) with different
        // amount, user_id, or order_id MUST raise RuntimeException instead of silently returning existing row!
        try {
            WalletTransaction::createIdempotent('ORD-RACE-1', 'debit', 'order_payment', [
                'user_id' => $user->id,
                'amount' => 700.00,
                'description' => 'Conflicting amount',
                'status' => 'completed',
            ]);
            $this->fail('Expected RuntimeException on amount mismatch.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('amount mismatch', $e->getMessage());
        }

        [$otherUser] = $this->makeCustomer('other-wal@example.com', '+919000000099');
        try {
            WalletTransaction::createIdempotent('ORD-RACE-1', 'debit', 'order_payment', [
                'user_id' => $otherUser->id,
                'amount' => 10.00,
                'description' => 'Conflicting user',
                'status' => 'completed',
            ]);
            $this->fail('Expected RuntimeException on user_id mismatch.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('user_id mismatch', $e->getMessage());
        }

        // Order ID mismatch check
        WalletTransaction::createIdempotent('ORD-MATCH-1', 'debit', 'order_payment', [
            'user_id' => $user->id,
            'order_id' => null,
            'amount' => 10.00,
            'status' => 'completed',
        ]);
        try {
            WalletTransaction::createIdempotent('ORD-MATCH-1', 'debit', 'order_payment', [
                'user_id' => $user->id,
                'order_id' => 999,
                'amount' => 10.00,
                'status' => 'completed',
            ]);
            $this->fail('Expected RuntimeException on order_id mismatch.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('order_id mismatch', $e->getMessage());
        }

        // Collision path also rejects mismatched amount cleanly
        $hideOnce2 = true;
        WalletTransaction::addGlobalScope('simulate_stale_snapshot_mismatch', function ($builder) use (&$hideOnce2) {
            if ($hideOnce2) {
                $hideOnce2 = false;
                $builder->where('reference', '!=', 'RACE-WIN-1');
            }
        });
        try {
            WalletTransaction::createIdempotent('RACE-WIN-1', 'credit', 'referral', [
                'user_id' => $user->id,
                'amount' => 99.00,
                'description' => 'Racing conflicting amount',
                'status' => 'completed',
            ]);
            $this->fail('Expected RuntimeException on racing amount mismatch.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('amount mismatch', $e->getMessage());
        }

        // Final balance reconciles exactly: 30 - 10 + 10 + 40 - 40 + 25 - 10 = 45.00
        $this->assertEquals(45.0, $user->fresh()->walletBalance());
    }

    // ------------------------------------------------------------------
    // R004: Event confirmation privacy (owner, non-owner, guest token, expired, admin)
    // ------------------------------------------------------------------
    public function test_r004_event_confirmation_enforces_ownership_tokens_expiry_and_admin_access(): void
    {
        $cat = EventCategory::create(['name' => 'Wedding', 'slug' => 'wedding-b01a', 'is_active' => true]);
        $perf = EventPerformer::create(['event_category_id' => $cat->id, 'name' => 'DJ Nova', 'slug' => 'dj-nova-b01a', 'is_active' => true]);

        // 1. Guest submission receives hashed token redirect URL
        $guestPayload = [
            'event_category_id' => $cat->id,
            'performer_ids' => [$perf->id],
            'customer_name' => 'Guest Host',
            'mobile_number' => '+919555512345',
            'email' => 'guest-secret@example.com',
            'event_date' => now()->addDays(15)->toDateString(),
            'address' => 'Private Villa 99',
            'city' => 'Hyderabad',
        ];
        $guestResp = $this->post(route('events.request.store'), $guestPayload);
        $guestReq = EventRequest::firstOrFail();
        $location = (string) $guestResp->headers->get('Location');
        $this->assertStringContainsString('token=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
        $validToken = $q['token'] ?? '';
        $this->assertNotEmpty($validToken);

        // Flush session to simulate a separate browser/device
        $this->flushSession();

        // Guessable request number WITHOUT token -> 403 (zero PII leaked!)
        $this->get(route('events.confirmation', $guestReq->request_number))
            ->assertStatus(403)
            ->assertDontSee('Guest Host')
            ->assertDontSee('+919555512345')
            ->assertDontSee('Private Villa 99');

        // Invalid token -> 403
        $this->get(route('events.confirmation', ['requestNumber' => $guestReq->request_number, 'token' => 'wrong_token_123']))
            ->assertStatus(403);

        // Valid token -> 200 with masked phone & no-referrer header
        $this->get(route('events.confirmation', ['requestNumber' => $guestReq->request_number, 'token' => $validToken]))
            ->assertStatus(200)
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Guest Host')
            ->assertDontSee('+919555512345')
            ->assertSee('2345');

        // Expired token -> 403
        $guestReq->update(['confirmation_token_expires_at' => now()->subMinute()]);
        $this->get(route('events.confirmation', ['requestNumber' => $guestReq->request_number, 'token' => $validToken]))
            ->assertStatus(403);

        // Missing request number -> 404
        $this->get(route('events.confirmation', 'MRT-EVT-MISSING'))->assertStatus(404);

        // Admin with events.view can access
        $admin = AdminUser::firstOrFail();
        $this->actingAs($admin, 'admin')
            ->get(route('events.confirmation', $guestReq->request_number))
            ->assertStatus(200)
            ->assertSee('Guest Host')
            ->assertSee('+919555512345');

        // 2. Authenticated owner vs non-owner
        [$owner] = $this->makeCustomer('evtowner@example.com', '+919000000005');
        [$intruder] = $this->makeCustomer('evtother@example.com', '+919000000006');

        $this->actingAs($owner, 'web');
        $ownerReq = EventRequest::create([
            'request_number' => 'MRT-EVT-OWNER01',
            'user_id' => $owner->id,
            'event_category_id' => $cat->id,
            'customer_name' => 'Owner Host',
            'mobile_number' => '+919000000005',
            'event_date' => now()->addDays(20)->toDateString(),
            'address' => 'Owner Address',
            'city' => 'Hyderabad',
            'status' => 'pending',
        ]);
        $this->get(route('events.confirmation', $ownerReq->request_number))->assertStatus(200)->assertSee('Owner Host');

        // Sign out admin guard before verifying customer non-owner access
        auth('admin')->logout();

        $this->actingAs($intruder, 'web');
        $this->get(route('events.confirmation', $ownerReq->request_number))->assertStatus(403)->assertDontSee('Owner Host');
    }
}
