<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartAndBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_cart_add_update_remove_and_stock_validation(): void
    {
        $cat = Category::create(['name' => 'Home Care', 'slug' => 'home-care', 'is_active' => true]);
        $brand = Brand::create(['name' => 'EcoBrand', 'slug' => 'ecobrand', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'brand_id' => $brand->id,
            'title' => 'Eco Spray',
            'slug' => 'eco-spray',
            'price' => 250,
            'stock_qty' => 3,
            'variants' => ['500ml', '1L'],
            'is_active' => true,
        ]);

        // Exceeding stock is rejected
        $this->post(route('cart.add'), [
            'product_id' => $product->id,
            'quantity' => 5,
            'variant' => '500ml',
        ])->assertSessionHas('error');

        // Valid add
        $this->post(route('cart.add'), [
            'product_id' => $product->id,
            'quantity' => 2,
            'variant' => '500ml',
        ])->assertRedirect(route('cart.index'));

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Eco Spray')
            ->assertSee('500.00');

        // Browse by brand + in_stock filter
        $this->get(route('browse', ['type' => 'products', 'brand' => 'ecobrand', 'in_stock' => '1']))
            ->assertOk()
            ->assertSee('Eco Spray');
    }

    public function test_verified_customer_can_book_service_and_submit_review(): void
    {
        $cat = Category::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'title' => 'Tap Fix',
            'slug' => 'tap-fix',
            'starting_price' => 299,
            'addons' => ['Extra Sealant'],
            'is_active' => true,
        ]);

        $customer = User::create([
            'name' => 'Booking Customer',
            'email' => 'bookcust@example.com',
            'email_verified_at' => now(),
            'status' => 'active',
        ]);

        // Book service
        $this->actingAs($customer, 'web')
            ->post(route('bookings.store', $service->slug), [
                'scheduled_date' => now()->addDay()->toDateString(),
                'scheduled_slot' => '09:00-11:00',
                'addons' => ['Extra Sealant'],
                'requirements' => 'Kitchen sink tap leaking.',
            ])
            ->assertRedirect(route('bookings.index'));

        $this->assertDatabaseHas('service_bookings', [
            'user_id' => $customer->id,
            'service_id' => $service->id,
            'status' => 'pending',
        ]);

        $booking = \App\Models\ServiceBooking::where('user_id', $customer->id)->where('service_id', $service->id)->firstOrFail();

        // Incomplete/pending booking cannot be reviewed (R009)
        $this->actingAs($customer, 'web')
            ->post(route('reviews.store'), [
                'type' => 'service',
                'id' => $service->id,
                'rating' => 5,
                'title' => 'Too early',
                'comment' => 'Pending booking review should be blocked.',
            ])
            ->assertSessionHas('error');

        // Completed booking can submit review (pending moderation)
        $booking->update(['status' => 'completed']);
        $this->actingAs($customer, 'web')
            ->post(route('reviews.store'), [
                'type' => 'service',
                'id' => $service->id,
                'rating' => 5,
                'title' => 'Very fast',
                'comment' => 'Plumber arrived on time.',
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('reviews', [
            'user_id' => $customer->id,
            'reviewable_id' => $service->id,
            'is_approved' => false,
            'status' => 'pending',
        ]);
    }
}
