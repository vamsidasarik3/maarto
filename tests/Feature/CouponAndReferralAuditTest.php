<?php

namespace Tests\Feature;

use App\Contracts\RazorpayGatewayInterface;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReferralCommissionRule;
use App\Models\ReferralSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Admin\SettingsService;
use App\Services\Payments\RazorpayPaymentService;
use App\Services\ReferralService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CouponAndReferralAuditTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        $this->superAdmin = AdminUser::create([
            'name' => 'Audit Admin',
            'email' => 'coupon-audit@maarto.local',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);
        $this->superAdmin->assignRole('Super Admin');
    }

    public function test_admin_coupon_rejects_percent_over_100_and_serves_usage_report(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.coupons.store'), [
                'code' => 'BAD150',
                'type' => 'percent',
                'value' => 150,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('value');

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.coupons.store'), [
                'code' => 'SAVE20',
                'type' => 'percent',
                'value' => 20,
                'min_order_amount' => 100,
                'max_discount_amount' => 150,
                'usage_limit' => 5,
                'per_user_limit' => 2,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.coupons.index'));

        $coupon = Coupon::where('code', 'SAVE20')->firstOrFail();

        $customer = User::create([
            'name' => 'Buyer',
            'phone' => '+919876540001',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);

        CouponUsage::create([
            'coupon_id' => $coupon->id,
            'user_id' => $customer->id,
            'discount_amount' => 100,
        ]);

        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.coupons.usages', $coupon))
            ->assertOk()
            ->assertSee('SAVE20')
            ->assertSee('Buyer')
            ->assertSee('100.00');

        // Delete coupon with usage history should deactivate, not delete
        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.coupons.destroy', $coupon))
            ->assertRedirect(route('admin.coupons.index'));

        $this->assertDatabaseHas('coupons', ['id' => $coupon->id, 'is_active' => false]);
    }

    public function test_failed_razorpay_payment_does_not_consume_coupon_usage_and_capture_records_once(): void
    {
        \App\Models\Setting::updateOrCreate(
            ['key' => 'payment_razorpay_enabled'],
            ['value' => '1', 'type' => 'boolean', 'group' => 'payment']
        );
        app(SettingsService::class)->clearCache();

        $fakeGateway = new class implements RazorpayGatewayInterface {
            public int $lastAmount = 0;
            public function isConfigured(): bool { return true; }
            public function getPublicKeyId(): string { return 'rzp_test_fake'; }
            public function createOrder(int $amountPaise, string $receipt, array $notes = []): array {
                $this->lastAmount = $amountPaise;
                return ['id' => 'order_rzp_test_1', 'amount' => $amountPaise, 'currency' => 'INR', 'status' => 'created'];
            }
            public function fetchPayment(string $gatewayPaymentId): array {
                return ['id' => $gatewayPaymentId, 'status' => 'captured', 'amount' => $this->lastAmount, 'currency' => 'INR', 'method' => 'upi'];
            }
            public function fetchOrderPayments(string $gatewayOrderId): array { return []; }
            public function verifyPaymentSignature(array $attributes): void {}
            public function verifyWebhookSignature(string $rawBody, string $signature, string $webhookSecret): void {}
            public function refundPayment(string $gatewayPaymentId, int $amountPaise, array $notes = []): array {
                return ['id' => 'rfnd_1', 'status' => 'processed'];
            }
        };
        $this->app->instance(RazorpayGatewayInterface::class, $fakeGateway);

        $cat = Category::create(['name' => 'Appliances', 'slug' => 'appliances-audit', 'type' => 'product', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'title' => 'Mixer Grinder',
            'slug' => 'mixer-grinder-audit',
            'sku' => 'MX-1',
            'price' => 1000,
            'stock_qty' => 10,
            'is_active' => true,
        ]);

        $coupon = Coupon::create([
            'code' => 'RZP100',
            'type' => 'fixed',
            'value' => 100,
            'min_order_amount' => 500,
            'usage_limit' => 1,
            'per_user_limit' => 1,
            'is_active' => true,
        ]);

        $customer = User::create([
            'name' => 'Rzp Buyer',
            'phone' => '+919876540002',
            'phone_verified_at' => now(),
            'status' => 'active',
            'onboarding_completed_at' => now(),
        ]);

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Rzp Buyer',
            'phone' => '+919876540002',
            'address_line_1' => '123 Test St',
            'city' => 'Hyderabad',
            'state' => 'Telangana',
            'postal_code' => '500001',
            'is_default' => true,
        ]);

        $this->actingAs($customer, 'web')
            ->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($customer, 'web')
            ->post(route('cart.coupon.apply'), ['coupon_code' => 'RZP100']);
        $this->actingAs($customer, 'web')
            ->post(route('checkout.store'), [
                'address_id' => $address->id,
                'payment_method' => 'razorpay',
            ]);

        $order = Order::where('user_id', $customer->id)->latest('id')->firstOrFail();

        // Pending / failed Razorpay order must NOT consume CouponUsage
        $this->assertSame(0, CouponUsage::where('coupon_id', $coupon->id)->count());

        $rzpService = app(RazorpayPaymentService::class);
        $rzpService->createOrReuseOrderPayment($order);
        $rzpService->markPaymentFailed($order, 'order_rzp_test_1', 'Card declined');
        $this->assertSame(0, CouponUsage::where('coupon_id', $coupon->id)->count());

        // Successful capture records CouponUsage exactly once
        $rzpService->verifyAndCaptureCallback($order, 'order_rzp_test_1', 'pay_rzp_test_1', 'sig_ok');
        $this->assertSame(1, CouponUsage::where('coupon_id', $coupon->id)->where('order_id', $order->id)->count());
    }

    public function test_unpaid_cod_cancel_releases_coupon_usage(): void
    {
        $cat = Category::create(['name' => 'Tools', 'slug' => 'tools-audit', 'type' => 'product', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'title' => 'Drill Kit',
            'slug' => 'drill-kit-audit',
            'sku' => 'DR-1',
            'price' => 800,
            'stock_qty' => 5,
            'is_active' => true,
        ]);
        $coupon = Coupon::create([
            'code' => 'COD50',
            'type' => 'fixed',
            'value' => 50,
            'usage_limit' => 1,
            'per_user_limit' => 1,
            'is_active' => true,
        ]);
        $customer = User::create([
            'name' => 'COD Buyer',
            'phone' => '+919876540003',
            'phone_verified_at' => now(),
            'status' => 'active',
            'onboarding_completed_at' => now(),
        ]);
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'COD Buyer',
            'phone' => '+919876540003',
            'address_line_1' => '45 Main Rd',
            'city' => 'Hyderabad',
            'state' => 'Telangana',
            'postal_code' => '500001',
            'is_default' => true,
        ]);

        $this->actingAs($customer, 'web')->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($customer, 'web')->post(route('cart.coupon.apply'), ['coupon_code' => 'COD50']);
        $this->actingAs($customer, 'web')->post(route('checkout.store'), [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ]);

        $order = Order::where('user_id', $customer->id)->latest('id')->firstOrFail();
        $this->assertSame(1, CouponUsage::where('coupon_id', $coupon->id)->count());

        $this->actingAs($customer, 'web')->post(route('orders.cancel', $order));
        $this->assertSame(0, CouponUsage::where('coupon_id', $coupon->id)->count());
    }

    public function test_customer_referral_and_wallet_hide_levels_and_tree_while_admin_retains_them(): void
    {
        $settings = ReferralSetting::current();
        $settings->update([
            'is_enabled' => true,
            'allow_direct_commission' => true,
            'allow_multilevel_commission' => true,
            'maximum_levels' => 3,
            'commission_trigger' => 'registration',
        ]);
        ReferralCommissionRule::updateOrCreate(['level' => 1], ['commission_type' => 'fixed', 'commission_value' => 100, 'is_active' => true]);
        ReferralCommissionRule::updateOrCreate(['level' => 2], ['commission_type' => 'fixed', 'commission_value' => 50, 'is_active' => true]);

        $root = User::create(['name' => 'Root Referrer', 'phone' => '+919876540010', 'phone_verified_at' => now(), 'status' => 'active', 'onboarding_completed_at' => now()]);
        $rootCode = $root->ensureReferralCode();

        $child = User::create(['name' => 'Child User', 'phone' => '+919876540011', 'phone_verified_at' => now(), 'status' => 'active', 'onboarding_completed_at' => now()]);
        $childCode = $child->ensureReferralCode();

        $grandchild = User::create(['name' => 'Grandchild User', 'phone' => '+919876540012', 'phone_verified_at' => now(), 'status' => 'active', 'onboarding_completed_at' => now()]);

        $svc = app(ReferralService::class);
        $svc->attributeAndProcessRegistration($child, $rootCode);
        $svc->attributeAndProcessRegistration($grandchild, $childCode);

        // Customer sees consolidated total (100 + 50 = 150.00) and NO level/tree/downline wording
        $this->actingAs($root, 'web')
            ->get(route('referrals.index'))
            ->assertOk()
            ->assertSee('150.00')
            ->assertSee($rootCode)
            ->assertDontSee('Level 1')
            ->assertDontSee('Level 2')
            ->assertDontSee('Level 3')
            ->assertDontSee('Total Downline')
            ->assertDontSee('My Referral Network Tree')
            ->assertDontSee('Multi-Level');

        // Historical legacy wallet description containing "Level 1" is also masked on customer wallet page
        WalletTransaction::createIdempotent('LEGACY-MASK-1', 'credit', 'referral', [
            'user_id' => $root->id,
            'amount' => 10,
            'description' => 'Level 1 referral commission from Old Friend',
            'status' => 'completed',
        ]);

        $this->actingAs($root, 'web')
            ->get(route('wallet.index'))
            ->assertOk()
            ->assertSee('Referral reward credited')
            ->assertDontSee('Level 1 referral commission')
            ->assertDontSee('Level 2 referral commission');

        // Dashboard reflects consolidated total (150.00) matching My Referrals
        $this->actingAs($root, 'web')
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('referralEarnings', 150.0);

        // Admin retains full level-wise access and tree
        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.referrals.commissions'))
            ->assertOk()
            ->assertSee('Level 1')
            ->assertSee('Level 2');
    }
}
