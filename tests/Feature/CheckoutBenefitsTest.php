<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Product;
use App\Models\Referral;
use App\Models\User;
use App\Models\WalletTransaction;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CheckoutBenefitsTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingSeeder::class, PermissionSeeder::class, AdminUserSeeder::class]);
        $this->category = Category::create([
            'name' => 'Home Care',
            'slug' => 'home-care',
            'type' => 'product',
            'is_active' => true,
        ]);
    }

    private function makeCustomer(string $email): User
    {
        static $phoneSeq = 100;
        $phone = '+9198765' . str_pad((string) ($phoneSeq++), 5, '0', STR_PAD_LEFT);

        return User::create([
            'name' => 'Checkout Tester',
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);
    }

    private function makeAddress(User $user): CustomerAddress
    {
        return CustomerAddress::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'recipient_name' => $user->name,
            'phone' => '+919876543210',
            'address_line_1' => 'Flat 101, Banjara Hills',
            'city' => 'Hyderabad',
            'postal_code' => '500034',
            'is_default' => true,
        ]);
    }

    private function makeProduct(float $price = 500.00, int $stock = 10): Product
    {
        return Product::create([
            'category_id' => $this->category->id,
            'title' => 'Deep Clean Kit',
            'slug' => 'deep-clean-kit-' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'price' => $price,
            'tax_rate' => 18.00,
            'stock_qty' => $stock,
            'is_active' => true,
        ]);
    }

    public function test_coupon_validation_limits_expiry_and_usage_tracking(): void
    {
        $customer = $this->makeCustomer('cpn@example.com');
        $addr = $this->makeAddress($customer);
        $product = $this->makeProduct(500.00, 10);

        $expired = Coupon::create([
            'code' => 'EXPIRED10',
            'type' => 'percent',
            'value' => 10,
            'is_active' => true,
            'expires_at' => now()->subDay(),
        ]);

        $limited = Coupon::create([
            'code' => 'CAP50',
            'type' => 'percent',
            'value' => 20,
            'min_order_amount' => 400,
            'max_discount_amount' => 50,
            'per_user_limit' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($customer, 'web');
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);

        $this->get(route('checkout.index'))->assertStatus(200);

        // Invalid & expired coupons rejected
        $this->post(route('checkout.preferences'), ['coupon_action' => 'apply', 'coupon_code' => 'NOPE'])
            ->assertSessionHasErrors('coupon_code');
        $this->post(route('checkout.preferences'), ['coupon_action' => 'apply', 'coupon_code' => $expired->code])
            ->assertSessionHasErrors('coupon_code');

        // Valid capped coupon applies ₹50 max cap (20% of 500 = 100 -> capped at 50)
        $this->post(route('checkout.preferences'), ['coupon_action' => 'apply', 'coupon_code' => $limited->code])
            ->assertSessionHas('success');

        // Place order (ignores tampered total_amount if sent)
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'cod',
            'total_amount' => 1.00,
        ])->assertRedirect();

        $order = Order::where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('CAP50', $order->coupon_code);
        $this->assertEquals(50.00, (float) $order->discount_amount);
        // 500 - 50 = 450 taxable + 18% GST (81) + 49 delivery = 580.00
        $this->assertEquals(580.00, (float) $order->total_amount);

        // Second use by same customer blocked by per_user_limit = 1
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->post(route('checkout.preferences'), ['coupon_action' => 'apply', 'coupon_code' => $limited->code])
            ->assertSessionHasErrors('coupon_code');
    }

    public function test_referral_and_wallet_partial_and_full_payments_with_duplicate_protection(): void
    {
        $referrer = $this->makeCustomer('ref@example.com');
        $customer = $this->makeCustomer('buyer@example.com');
        $addr = $this->makeAddress($customer);
        $product = $this->makeProduct(500.00, 10);

        // Eligible referral for buyer + ₹200 wallet credit
        Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => $customer->id,
            'code' => 'REFBUYER1',
            'status' => 'completed',
            'reward_amount' => 150.00,
        ]);

        WalletTransaction::create([
            'user_id' => $customer->id,
            'type' => 'credit',
            'category' => 'promo',
            'amount' => 200.00,
            'description' => 'Welcome credit',
            'status' => 'completed',
        ]);

        $this->actingAs($customer, 'web');
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);

        // Razorpay disabled by default -> rejected
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'razorpay',
        ])->assertSessionHas('error');

        // Wallet full payment rejected when balance (200) < total
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'wallet',
        ])->assertSessionHas('error');

        // Apply Referral (₹50) + Partial Wallet (₹200) with COD
        // 500 - 50 referral = 450 taxable + 81 GST + 49 delivery = 580 total; -200 wallet = 380 payable
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'cod',
            'apply_referral' => '1',
            'apply_wallet' => '1',
        ])->assertRedirect();

        $order = Order::where('user_id', $customer->id)->firstOrFail();
        $this->assertEquals(50.00, (float) $order->referral_discount);
        $this->assertEquals(200.00, (float) $order->wallet_applied);
        $this->assertEquals(580.00, (float) $order->total_amount);
        $this->assertEquals(380.00, (float) $order->payable_amount);
        $this->assertSame('committed', $order->wallet_status);
        $this->assertEquals(0.0, $customer->fresh()->walletBalance());

        // Duplicate checkout submission blocked cleanly
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'cod',
        ])->assertRedirect(route('cart.index'));
        $this->assertEquals(1, Order::where('user_id', $customer->id)->count());

        // Full wallet payment succeeds when wallet covers total
        WalletTransaction::create([
            'user_id' => $customer->id,
            'type' => 'credit',
            'category' => 'refund',
            'amount' => 1000.00,
            'description' => 'Refund credit',
            'status' => 'completed',
        ]);
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->post(route('checkout.store'), [
            'address_id' => $addr->id,
            'payment_method' => 'wallet',
            'apply_referral' => '1', // already redeemed -> should NOT apply again
        ])->assertRedirect();

        $secondOrder = Order::where('user_id', $customer->id)->latest('id')->firstOrFail();
        $this->assertEquals(0.00, (float) $secondOrder->referral_discount);
        $this->assertSame('wallet', $secondOrder->payment_method);
        $this->assertSame('paid', $secondOrder->payment_status);
        $this->assertSame('confirmed', $secondOrder->status);
        $this->assertEquals(0.00, (float) $secondOrder->payable_amount);
    }

    public function test_checkout_authorization_and_admin_coupon_wallet_order_management(): void
    {
        $c1 = $this->makeCustomer('c1auth@example.com');
        $c2 = $this->makeCustomer('c2auth@example.com');
        $a1 = $this->makeAddress($c1);
        $product = $this->makeProduct(300.00, 5);

        // Customer 2 cannot checkout using Customer 1's address
        $this->actingAs($c2, 'web');
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->post(route('checkout.store'), [
            'address_id' => $a1->id,
            'payment_method' => 'cod',
        ])->assertStatus(403);

        // Admin coupon CRUD, wallet audit, order status
        $admin = AdminUser::firstOrFail();
        $this->actingAs($admin, 'admin');

        $this->post(route('admin.coupons.store'), [
            'code' => 'NEW25',
            'type' => 'fixed',
            'value' => 25,
            'min_order_amount' => 100,
            'is_active' => '1',
        ])->assertRedirect(route('admin.coupons.index'));
        $this->assertTrue(Coupon::where('code', 'NEW25')->exists());

        $this->get(route('admin.coupons.index'))->assertStatus(200);
        $this->get(route('admin.wallet.index'))->assertStatus(200);
        $this->get(route('admin.orders.index'))->assertStatus(200);
    }
}
