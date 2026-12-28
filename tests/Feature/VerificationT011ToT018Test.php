<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OtpCode;
use App\Models\Product;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerificationT011ToT018Test extends TestCase
{
    use RefreshDatabase;

    public function test_t011_search_matches_brand_and_escapes_sql_wildcards(): void
    {
        $cat = Category::create(['name' => 'Cleaning', 'slug' => 'cleaning', 'is_active' => true]);
        $brand = Brand::create(['name' => 'DysonPro', 'slug' => 'dysonpro', 'is_active' => true]);

        Product::create([
            'category_id' => $cat->id,
            'brand_id' => $brand->id,
            'title' => 'Cordless Vacuum V12',
            'slug' => 'cordless-v12',
            'sku' => 'DYS-V12',
            'price' => 29999,
            'stock_qty' => 5,
            'is_active' => true,
        ]);

        // Brand search
        $this->get(route('search', ['q' => 'DysonPro']))
            ->assertOk()
            ->assertSee('Cordless Vacuum V12');

        // Special SQL wildcard '%' must NOT match unrelated products
        $this->get(route('search', ['q' => '%%%']))
            ->assertOk()
            ->assertDontSee('Cordless Vacuum V12');

        $this->getJson(route('search.autocomplete', ['q' => '%%%']))
            ->assertOk()
            ->assertJson(['results' => []]);
    }

    public function test_t013_expired_and_future_banners_are_hidden_and_homepage_sections_load(): void
    {
        Banner::create([
            'title' => 'Active Spring Offer',
            'placement' => 'homepage_promo',
            'is_active' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
        ]);

        Banner::create([
            'title' => 'Expired Winter Offer',
            'placement' => 'homepage_promo',
            'is_active' => true,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
        ]);

        Banner::create([
            'title' => 'Future Summer Offer',
            'placement' => 'homepage_promo',
            'is_active' => true,
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(10),
        ]);

        HomepageSection::create([
            'title' => 'Featured Picks',
            'type' => 'featured_products',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Active Spring Offer')
            ->assertDontSee('Expired Winter Offer')
            ->assertDontSee('Future Summer Offer');
    }

    public function test_t015_t016_t017_detail_pages_sku_dates_and_duplicate_review_prevention(): void
    {
        $cat = Category::create(['name' => 'AC Care', 'slug' => 'ac-care', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'title' => 'AC Filter Kit',
            'slug' => 'ac-filter-kit',
            'sku' => 'ACF-900',
            'price' => 799,
            'compare_at_price' => 999,
            'stock_qty' => 8,
            'is_active' => true,
        ]);
        $inactiveProduct = Product::create([
            'category_id' => $cat->id,
            'title' => 'Hidden Filter',
            'slug' => 'hidden-filter',
            'sku' => 'HID-1',
            'price' => 199,
            'stock_qty' => 5,
            'is_active' => false,
        ]);

        $customer = User::factory()->create([
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);

        // R009: product review requires a delivered order containing the product
        $order = Order::create([
            'order_number' => 'MRT-T011-REV-1',
            'user_id' => $customer->id,
            'subtotal' => $product->price,
            'total_amount' => $product->price,
            'payable_amount' => $product->price,
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'status' => 'delivered',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_title' => $product->title,
            'quantity' => 1,
            'unit_price' => $product->price,
            'line_total' => $product->price,
        ]);

        // Submit review
        $this->actingAs($customer, 'web')
            ->post(route('reviews.store'), [
                'type' => 'product',
                'id' => $product->id,
                'rating' => 5,
                'title' => 'Great filter',
                'comment' => 'Fits cleanly and works well.',
            ])
            ->assertSessionHas('success');

        // Duplicate review prevented
        $this->actingAs($customer, 'web')
            ->post(route('reviews.store'), [
                'type' => 'product',
                'id' => $product->id,
                'rating' => 4,
                'comment' => 'Second review attempt.',
            ])
            ->assertSessionHas('error');

        // Pending review not visible on public product page, SKU is visible
        $this->get(route('products.show', $product->slug))
            ->assertOk()
            ->assertSee('SKU: ACF-900')
            ->assertDontSee('Fits cleanly and works well.');

        // Inactive product returns 404
        $this->get(route('products.show', $inactiveProduct->slug))
            ->assertNotFound();

        // Approve review -> visible with date
        $review = Review::first();
        $review->update(['is_approved' => true, 'status' => 'approved']);

        $this->get(route('products.show', $product->slug))
            ->assertOk()
            ->assertSee('Fits cleanly and works well.')
            ->assertSee($review->created_at->format('d M Y'));
    }

    public function test_t018_guest_cart_merges_on_login_and_duplicate_booking_is_prevented(): void
    {
        $cat = Category::create(['name' => 'Tools', 'slug' => 'tools', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'title' => 'Smart Wrench',
            'slug' => 'smart-wrench',
            'sku' => 'WR-01',
            'price' => 1200,
            'stock_qty' => 10,
            'is_active' => true,
        ]);

        // Guest adds item
        $this->post(route('cart.add'), [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertRedirect(route('cart.index'));

        $customer = User::factory()->create([
            'email' => 'buyer@maarto.test',
            'phone' => '+919876588888',
            'phone_verified_at' => now(),
            'auth_provider' => 'otp',
            'password' => null,
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);

        // Login via Mobile + OTP and verify guest cart merged
        config()->set('services.sms.demo_otp_enabled', false);
        config()->set('integrations.sms.otp_length', 6);
        $this->post(route('login.otp.send'), ['phone' => '+919876588888'])
            ->assertRedirect(route('login.otp'));
        $otp = OtpCode::where('phone', '+919876588888')->latest('id')->firstOrFail();
        $otp->update(['code_hash' => \Illuminate\Support\Facades\Hash::make('654321')]);

        $this->post(route('login.otp.verify'), [
            'phone' => '+919876588888',
            'code' => '654321',
        ])->assertRedirect(route('dashboard'));

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Smart Wrench');

        // Service booking duplicate prevention
        $service = Service::create([
            'category_id' => $cat->id,
            'title' => 'Tap Repair',
            'slug' => 'tap-repair',
            'starting_price' => 399,
            'is_active' => true,
        ]);

        $date = now()->addDays(2)->toDateString();

        $this->actingAs($customer, 'web')
            ->post(route('bookings.store', $service->slug), [
                'scheduled_date' => $date,
                'scheduled_slot' => '09:00-11:00',
            ])
            ->assertRedirect(route('bookings.index'));

        // Duplicate same slot rejected
        $this->actingAs($customer, 'web')
            ->post(route('bookings.store', $service->slug), [
                'scheduled_date' => $date,
                'scheduled_slot' => '09:00-11:00',
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, ServiceBooking::where('user_id', $customer->id)->count());
    }
}
