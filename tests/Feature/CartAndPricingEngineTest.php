<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OtpCode;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CartAndPricingEngineTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingSeeder::class);
        $this->category = Category::create([
            'name' => 'Home Care',
            'slug' => 'home-care',
            'type' => 'product',
            'is_active' => true,
        ]);
    }

    private function makeProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'category_id' => $this->category->id,
            'title' => 'Eco Cleaner',
            'slug' => 'eco-cleaner-' . uniqid(),
            'sku' => 'SKU-' . uniqid(),
            'price' => 250.00,
            'compare_at_price' => 300.00,
            'tax_rate' => 18.00,
            'stock_qty' => 10,
            'is_active' => true,
        ], $overrides));
    }

    private function makeCustomer(string $email = 'cart@example.com'): User
    {
        static $phoneSeq = 1;
        $phone = '+9198765' . str_pad((string) ($phoneSeq++), 5, '0', STR_PAD_LEFT);

        return User::create([
            'name' => 'Cart Tester',
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);
    }

    public function test_add_multiple_products_variants_update_remove_clear_and_invalid_qty(): void
    {
        $p1 = $this->makeProduct(['title' => 'Spray', 'variants' => ['500ml', '1L'], 'stock_qty' => 5]);
        $p2 = $this->makeProduct(['title' => 'Mop', 'price' => 400.00, 'stock_qty' => 3]);

        // Add variant 500ml twice -> merges quantity, does not reduce stock
        $this->post(route('cart.add'), ['product_id' => $p1->id, 'quantity' => 2, 'variant' => '500ml'])
            ->assertRedirect(route('cart.index'));
        $this->post(route('cart.add'), ['product_id' => $p1->id, 'quantity' => 1, 'variant' => '500ml'])
            ->assertRedirect(route('cart.index'));
        $this->assertEquals(5, $p1->fresh()->stock_qty);

        // Add second variant & second product
        $this->post(route('cart.add'), ['product_id' => $p1->id, 'quantity' => 1, 'variant' => '1L'])
            ->assertRedirect(route('cart.index'));
        $this->post(route('cart.add'), ['product_id' => $p2->id, 'quantity' => 2])
            ->assertRedirect(route('cart.index'));

        $cart = Cart::with('items')->firstOrFail();
        $this->assertEquals(3, $cart->items->count());

        $item500 = $cart->items->firstWhere('variant', '500ml');
        $this->assertEquals(3, $item500->quantity);

        // Invalid quantity (0, >50, or exceeding stock) rejected
        $this->patch(route('cart.update', $item500), ['quantity' => 0])
            ->assertSessionHasErrors('quantity');
        $this->patch(route('cart.update', $item500), ['quantity' => 99])
            ->assertSessionHasErrors('quantity');
        $this->patch(route('cart.update', $item500), ['quantity' => 10])
            ->assertSessionHas('error');

        // Valid update
        $this->patch(route('cart.update', $item500), ['quantity' => 4])
            ->assertSessionHas('success');
        $this->assertEquals(4, $item500->fresh()->quantity);

        // Remove single item & clear cart
        $this->delete(route('cart.remove', $item500))->assertSessionHas('success');
        $this->assertEquals(2, $cart->items()->count());

        $this->delete(route('cart.clear'))->assertRedirect(route('cart.index'));
        $this->assertEquals(0, $cart->items()->count());
    }

    public function test_guest_cart_merges_into_user_cart_on_login_without_duplicates(): void
    {
        $customer = $this->makeCustomer();
        $p1 = $this->makeProduct(['title' => 'Detergent', 'stock_qty' => 6]);
        $p2 = $this->makeProduct(['title' => 'Brush', 'stock_qty' => 5]);

        // Pre-existing DB cart item for customer
        $userCart = Cart::create(['user_id' => $customer->id, 'status' => 'active']);
        $userCart->items()->create(['product_id' => $p1->id, 'variant' => null, 'quantity' => 2, 'unit_price' => 250]);

        // Guest adds p1 (2) + p2 (1)
        $this->post(route('cart.add'), ['product_id' => $p1->id, 'quantity' => 2]);
        $this->post(route('cart.add'), ['product_id' => $p2->id, 'quantity' => 1]);

        // Login via Mobile + OTP merges guest cart into user cart
        config()->set('services.sms.demo_otp_enabled', false);
        config()->set('integrations.sms.otp_length', 6);
        $this->post(route('login.otp.send'), ['phone' => $customer->phone])
            ->assertRedirect(route('login.otp'));
        $otp = OtpCode::where('phone', $customer->phone)->latest('id')->firstOrFail();
        $otp->update(['code_hash' => Hash::make('654321')]);

        $this->post(route('login.otp.verify'), [
            'phone' => $customer->phone,
            'code' => '654321',
        ])->assertRedirect(route('dashboard'));

        $userCart->refresh();
        $this->assertEquals(2, $userCart->items()->count());
        $this->assertEquals(4, $userCart->items()->where('product_id', $p1->id)->value('quantity'));
        $this->assertEquals(1, $userCart->items()->where('product_id', $p2->id)->value('quantity'));
    }

    public function test_pricing_engine_taxes_delivery_pincode_coupon_price_change_and_deactivation(): void
    {
        $customer = $this->makeCustomer('price@example.com');
        $addr = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Cart Tester',
            'phone' => '+919876543210',
            'address_line_1' => 'Street 1',
            'city' => 'Hyderabad',
            'postal_code' => '500033',
            'is_default' => true,
        ]);

        // Configure PIN 500033 override to ₹25.00
        $this->seed([PermissionSeeder::class, AdminUserSeeder::class]);
        $admin = AdminUser::firstOrFail();
        $this->actingAs($admin, 'admin');
        $this->put(route('admin.settings.update'), [
            'app_name' => 'Maarto',
            'app_url' => 'http://abhi.vkrishna.in:8084',
            'support_email' => 'support@maarto.local',
            'default_timezone' => 'Asia/Kolkata',
            'default_language' => 'en',
            'date_format' => 'd M Y',
            'time_format' => 'h:i A',
            'currency' => 'INR',
            'default_pagination' => 15,
            'file_upload_limit_mb' => 2,
            'default_tax_rate' => '18.00',
            'default_delivery_charge' => '49.00',
            'free_delivery_threshold' => '999.00',
            'other_charges' => '10.00',
            'delivery_mode' => 'flat_or_threshold',
            'pincode_delivery_rules' => '{"500033": 25}',
            'payment_cod_enabled' => '1',
        ])->assertSessionHas('success');

        $product = $this->makeProduct(['price' => 200.00, 'tax_rate' => 12.00, 'stock_qty' => 5]);
        Coupon::create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);

        $this->actingAs($customer, 'web');
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]); // 400.00

        // Simulate price change in catalog AFTER item was added to cart
        $product->update(['price' => 250.00]); // Live subtotal = 500.00

        $this->post(route('cart.coupon.apply'), ['coupon_code' => 'SAVE10'])->assertSessionHas('success');

        $this->get(route('cart.index'))
            ->assertStatus(200)
            ->assertSee('Price for ' . $product->title . ' updated')
            ->assertSee('500.00');

        // Checkout uses live price (500), 10% coupon (-50 => taxable 450), 12% GST (54), PIN delivery (25), other (10) => 539.00
        $this->post(route('cart.checkout'), ['address_id' => $addr->id])->assertRedirect();

        $order = Order::where('user_id', $customer->id)->firstOrFail();
        $this->assertEquals(500.00, (float) $order->subtotal);
        $this->assertEquals(50.00, (float) $order->discount_amount);
        $this->assertEquals(54.00, (float) $order->tax_amount);
        $this->assertEquals(25.00, (float) $order->delivery_charge);
        $this->assertEquals(10.00, (float) $order->other_charges);
        $this->assertEquals(539.00, (float) $order->total_amount);

        // Stock reduced & StockAdjustment logged
        $this->assertEquals(3, $product->fresh()->stock_qty);
        $this->assertTrue(StockAdjustment::where('product_id', $product->id)->where('change_qty', -2)->exists());

        // Deactivated product blocks checkout
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $product->update(['is_active' => false]);
        $this->get(route('cart.index'))->assertSee('no longer available');
        $this->post(route('cart.checkout'), ['address_id' => $addr->id])->assertSessionHas('error');
    }

    public function test_concurrent_stock_oversell_is_prevented_at_checkout(): void
    {
        $c1 = $this->makeCustomer('c1@example.com');
        $c2 = $this->makeCustomer('c2@example.com');
        $a1 = CustomerAddress::create([
            'user_id' => $c1->id, 'label' => 'Home', 'recipient_name' => 'C1',
            'phone' => '+919876543210', 'address_line_1' => 'S1', 'city' => 'Hyd', 'is_default' => true,
        ]);
        $a2 = CustomerAddress::create([
            'user_id' => $c2->id, 'label' => 'Home', 'recipient_name' => 'C2',
            'phone' => '+919876543210', 'address_line_1' => 'S2', 'city' => 'Hyd', 'is_default' => true,
        ]);

        $product = $this->makeProduct(['stock_qty' => 2]);

        // Both customers add 2 units to cart while stock is 2
        $this->actingAs($c1, 'web');
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]);

        $this->actingAs($c2, 'web');
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]);

        // Customer 1 checks out first -> succeeds, stock drops to 0
        $this->actingAs($c1, 'web');
        $this->post(route('cart.checkout'), ['address_id' => $a1->id])->assertRedirect();
        $this->assertEquals(0, $product->fresh()->stock_qty);

        // Customer 2 tries to checkout -> blocked cleanly, stock stays 0
        $this->actingAs($c2, 'web');
        $this->post(route('cart.checkout'), ['address_id' => $a2->id])->assertSessionHas('error');
        $this->assertEquals(0, $product->fresh()->stock_qty);
        $this->assertEquals(1, Order::count());
    }
}
