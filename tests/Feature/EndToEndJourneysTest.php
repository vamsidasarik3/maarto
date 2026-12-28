<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Banner;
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
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EndToEndJourneysTest extends TestCase
{
    use RefreshDatabase;

    public function test_journey_1_new_customer_registration_otp_onboarding_profile_homepage(): void
    {
        // Step 1: Open OTP registration/login page & request OTP
        $this->get(route('login.otp'))->assertOk();

        $this->post(route('login.otp.send'), [
            'phone' => '+91 98765 44444',
            'mode' => 'register',
            'name' => 'Aarav Sharma',
        ])->assertRedirect(route('login.otp'));

        $otp = OtpCode::where('phone', '+919876544444')->latest('id')->first();
        $this->assertNotNull($otp);

        // Set known hash to simulate SMS code entry
        $otp->update(['code_hash' => Hash::make('654321')]);

        // Step 2: Verify OTP -> creates user & redirects to onboarding
        $this->post(route('login.otp.verify'), [
            'phone' => '+919876544444',
            'code' => '654321',
            'name' => 'Aarav Sharma',
        ])->assertRedirect(route('onboarding.show'));

        $user = User::where('phone', '+919876544444')->firstOrFail();
        $this->assertNotNull($user->phone_verified_at);

        // Step 3: Complete onboarding
        $this->actingAs($user, 'web')
            ->post(route('onboarding.store'), [
                'name' => 'Aarav Sharma',
                'email' => 'aarav@example.com',
                'default_city' => 'Hyderabad',
            ])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertNotNull($user->onboarding_completed_at);
        $this->assertSame('Hyderabad', $user->default_city);

        // Step 4: Update profile & visit homepage
        $this->actingAs($user, 'web')
            ->put(route('profile.update'), [
                'name' => 'Aarav S.',
                'email' => 'aarav@example.com',
                'phone' => '+919876544444',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($user, 'web')->get(route('home'))->assertOk();
    }

    public function test_journey_2_returning_customer_login_session_profile_logout(): void
    {
        $customer = User::factory()->create([
            'email' => 'returning@example.com',
            'phone' => '+919876599999',
            'phone_verified_at' => now(),
            'auth_provider' => 'otp',
            'password' => null,
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);

        // Returning customer logs in via Mobile + OTP
        $this->post(route('login.otp.send'), ['phone' => '+919876599999'])
            ->assertRedirect(route('login.otp'));
        $otp = OtpCode::where('phone', '+919876599999')->latest('id')->firstOrFail();
        $otp->update(['code_hash' => Hash::make('654321')]);

        $this->post(route('login.otp.verify'), [
            'phone' => '+919876599999',
            'code' => '654321',
        ])->assertRedirect(route('dashboard'));

        // Session persists across pages
        $this->get(route('home'))->assertOk();
        $this->get(route('profile.edit'))->assertOk()->assertSee($customer->email);

        // Logout invalidates session
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_journey_3_and_4_product_discovery_and_cart_lifecycle(): void
    {
        $parent = Category::create(['name' => 'Home Electronics', 'slug' => 'home-electronics', 'is_active' => true]);
        $sub = Category::create(['parent_id' => $parent->id, 'name' => 'Air Purifiers', 'slug' => 'air-purifiers', 'is_active' => true]);

        $purifier = Product::create([
            'category_id' => $parent->id,
            'subcategory_id' => $sub->id,
            'title' => 'HEPA Air Purifier Pro',
            'slug' => 'hepa-air-purifier-pro',
            'sku' => 'AIR-PRO-1',
            'price' => 8999,
            'compare_at_price' => 10999,
            'stock_qty' => 6,
            'variants' => ['White', 'Charcoal'],
            'is_active' => true,
        ]);

        // Journey 3: Homepage -> Category -> Browse + Search + Filter + Sort
        $this->get(route('home'))->assertOk()->assertSee('Home Electronics');
        $this->get(route('categories.show', $parent->slug))->assertOk()->assertSee('HEPA Air Purifier Pro');
        $this->get(route('categories.show', $sub->slug))->assertOk()->assertSee('HEPA Air Purifier Pro');
        $this->get(route('search', ['q' => 'HEPA']))->assertOk()->assertSee('HEPA Air Purifier Pro');
        $this->get(route('browse', [
            'type' => 'products',
            'category' => $parent->slug,
            'min_price' => 5000,
            'max_price' => 10000,
            'in_stock' => '1',
            'sort' => 'price_asc',
        ]))->assertOk()->assertSee('HEPA Air Purifier Pro');

        // Journey 4: Detail -> Add to Cart -> Update -> Remove
        $this->get(route('products.show', $purifier->slug))
            ->assertOk()
            ->assertSee('SKU: AIR-PRO-1')
            ->assertSee('White')
            ->assertSee('Charcoal');

        $this->post(route('cart.add'), [
            'product_id' => $purifier->id,
            'quantity' => 2,
            'variant' => 'White',
        ])->assertRedirect(route('cart.index'));

        $this->get(route('cart.index'))->assertOk()->assertSee('HEPA Air Purifier Pro');

        $itemId = \App\Models\CartItem::first()->id;
        $this->patch(route('cart.update', $itemId), ['quantity' => 3])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cart_items', ['id' => $itemId, 'quantity' => 3]);

        $this->delete(route('cart.remove', $itemId))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('cart_items', ['id' => $itemId]);
    }

    public function test_journey_5_service_discovery_and_booking_initiation(): void
    {
        $cat = Category::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'title' => 'Full Bathroom Plumbing Check',
            'slug' => 'bathroom-plumbing-check',
            'starting_price' => 499,
            'duration_minutes' => 60,
            'addons' => ['Pipe Sealant', 'Tap Washer Kit'],
            'is_active' => true,
        ]);

        $customer = User::factory()->create([
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);

        $this->get(route('home'))->assertOk()->assertSee('Plumbing');
        $this->get(route('services.show', $service->slug))
            ->assertOk()
            ->assertSee('Pipe Sealant')
            ->assertSee('60 mins');

        $this->actingAs($customer, 'web')
            ->post(route('bookings.store', $service->slug), [
                'scheduled_date' => now()->addDays(3)->toDateString(),
                'scheduled_slot' => '11:00-13:00',
                'addons' => ['Pipe Sealant'],
                'requirements' => 'Check shower mixer leak.',
            ])
            ->assertRedirect(route('bookings.index'));

        $this->assertDatabaseHas('service_bookings', [
            'user_id' => $customer->id,
            'service_id' => $service->id,
            'status' => 'pending',
        ]);
    }

    public function test_journey_6_7_8_admin_catalog_homepage_and_reviews_workflow(): void
    {
        Storage::fake('public');
        $this->seed(PermissionSeeder::class);

        $superRole = Role::where('name', 'Super Admin')->where('guard_name', 'admin')->firstOrFail();
        $admin = AdminUser::create([
            'name' => 'QA Super Admin',
            'email' => 'qaadmin@maarto.test',
            'password' => 'AdminPass123!',
            'status' => 'active',
        ]);
        $admin->assignRole($superRole);

        // Journey 6: Admin creates category, subcategory, and product with image & stock
        $this->actingAs($admin, 'admin')
            ->post(route('admin.categories.store'), [
                'name' => 'Kitchen Care',
                'slug' => 'kitchen-care',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'));

        $cat = Category::where('slug', 'kitchen-care')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.categories.store'), [
                'parent_id' => $cat->id,
                'name' => 'Chimney Filters',
                'slug' => 'chimney-filters',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'));

        $sub = Category::where('slug', 'chimney-filters')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.store'), [
                'category_id' => $cat->id,
                'subcategory_id' => $sub->id,
                'title' => 'Baffle Chimney Filter',
                'slug' => 'baffle-chimney-filter',
                'sku' => 'KIT-FIL-1',
                'price' => 1499,
                'stock_qty' => 12,
                'image' => UploadedFile::fake()->image('filter.jpg', 300, 300),
                'is_active' => '1',
                'is_featured' => '1',
            ])
            ->assertRedirect(route('admin.products.index'));

        $product = Product::where('sku', 'KIT-FIL-1')->firstOrFail();
        $this->get(route('products.show', $product->slug))->assertOk()->assertSee('Baffle Chimney Filter');

        // Journey 7: Admin creates banner & homepage section -> visible on homepage
        $this->actingAs($admin, 'admin')
            ->post(route('admin.banners.store'), [
                'title' => 'Kitchen Monsoon Sale',
                'placement' => 'homepage_promo',
                'is_active' => '1',
                'starts_at' => now()->subHour()->toDateTimeString(),
                'ends_at' => now()->addDays(5)->toDateTimeString(),
            ])
            ->assertRedirect(route('admin.banners.index'));

        $this->actingAs($admin, 'admin')
            ->post(route('admin.homepage-sections.store'), [
                'title' => 'Top Kitchen Picks',
                'type' => 'featured_products',
                'sort_order' => 1,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.homepage-sections.index'));

        for ($i = 1; $i <= 3; $i++) {
            Product::create([
                'category_id' => $cat->id,
                'title' => "Kitchen Addon {$i}",
                'slug' => "kitchen-addon-{$i}",
                'sku' => "KIT-ADD-{$i}",
                'price' => 499 + $i,
                'stock_qty' => 5,
                'is_active' => true,
                'is_featured' => true,
            ]);
        }

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Kitchen Monsoon Sale')
            ->assertSee('Baffle Chimney Filter');

        // Journey 8: Customer submits review -> Admin approves -> Public rating recalculated
        $customer = User::factory()->create([
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);

        // R009: product review requires a delivered order containing the product
        $order = Order::create([
            'order_number' => 'MRT-E2E-REV-1',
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

        $this->actingAs($customer, 'web')
            ->post(route('reviews.store'), [
                'type' => 'product',
                'id' => $product->id,
                'rating' => 5,
                'comment' => 'Solid stainless steel baffle filter.',
            ])
            ->assertSessionHas('success');

        $review = Review::where('reviewable_id', $product->id)->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.reviews.moderate', $review), ['status' => 'approved'])
            ->assertSessionHas('success');

        $product->refresh();
        $this->assertSame(1, $product->rating_count);
        $this->assertEquals(5.0, (float) $product->rating_avg);

        $this->get(route('products.show', $product->slug))
            ->assertOk()
            ->assertSee('Solid stainless steel baffle filter.');
    }
}
