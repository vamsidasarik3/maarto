<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Batch03CancellationAndWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $otherCustomer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->customer = User::create([
            'name' => 'Batch 03 Customer',
            'phone' => '+919876592001',
            'phone_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'status' => 'active',
        ]);

        $this->otherCustomer = User::create([
            'name' => 'Other Customer',
            'phone' => '+919876592002',
            'phone_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'status' => 'active',
        ]);
    }

    public function test_customer_can_cancel_pending_order_restoring_stock_and_reserved_wallet(): void
    {
        $cat = Category::create(['name' => 'Care', 'slug' => 'care-b03', 'type' => 'product', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'title' => 'Cleaner',
            'slug' => 'cleaner-b03',
            'sku' => 'SKU-B03-1',
            'price' => 500,
            'stock_qty' => 4,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'MRT-B03-ORD-1',
            'user_id' => $this->customer->id,
            'subtotal' => 1000,
            'total_amount' => 1000,
            'payable_amount' => 700,
            'wallet_applied' => 300,
            'wallet_status' => 'reserved',
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_title' => $product->title,
            'quantity' => 2,
            'unit_price' => 500,
            'line_total' => 1000,
        ]);
        WalletTransaction::createIdempotent('HOLD-B03-1', 'debit', 'order', [
            'user_id' => $this->customer->id,
            'order_id' => $order->id,
            'amount' => 300,
            'status' => 'reserved',
        ]);

        // Cross-customer cancellation forbidden
        $this->actingAs($this->otherCustomer, 'web')
            ->post(route('orders.cancel', $order))
            ->assertForbidden();

        // Owner sees cancel button and cancels cleanly
        $this->actingAs($this->customer, 'web')
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Cancel Order');

        $this->actingAs($this->customer, 'web')
            ->post(route('orders.cancel', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->wallet_status);
        $this->assertSame(6, (int) $product->fresh()->stock_qty);
        $this->assertSame('reversed', WalletTransaction::where('reference', 'HOLD-B03-1')->value('status'));
        $this->assertSame(1, $this->customer->notifications()->where('data->event_type', 'order_cancelled')->count());

        // Double cancel rejected safely without double-restoring stock
        $this->actingAs($this->customer, 'web')
            ->post(route('orders.cancel', $order))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(6, (int) $product->fresh()->stock_qty);
    }

    public function test_shipped_order_cannot_be_cancelled_by_customer(): void
    {
        $order = Order::create([
            'order_number' => 'MRT-B03-SHIP-1',
            'user_id' => $this->customer->id,
            'subtotal' => 500,
            'total_amount' => 500,
            'payable_amount' => 500,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'status' => 'shipped',
        ]);

        $this->actingAs($this->customer, 'web')
            ->post(route('orders.cancel', $order))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('shipped', $order->fresh()->status);
    }

    public function test_customer_can_cancel_eligible_booking_only_and_is_isolated(): void
    {
        $cat = Category::create(['name' => 'Repair', 'slug' => 'repair-b03', 'type' => 'service', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'title' => 'AC Service',
            'slug' => 'ac-service-b03',
            'starting_price' => 499,
            'is_active' => true,
        ]);

        $booking = ServiceBooking::create([
            'booking_number' => 'MRT-BK-B03-1',
            'user_id' => $this->customer->id,
            'service_id' => $service->id,
            'scheduled_date' => now()->addDays(2)->toDateString(),
            'scheduled_slot' => '09:00-11:00',
            'total_amount' => 499,
            'status' => 'confirmed',
        ]);

        // Cross-customer cancellation forbidden
        $this->actingAs($this->otherCustomer, 'web')
            ->post(route('bookings.cancel', $booking))
            ->assertForbidden();

        // Owner sees Cancel Booking button and cancels cleanly
        $this->actingAs($this->customer, 'web')
            ->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertSee('Cancel Booking');

        $this->actingAs($this->customer, 'web')
            ->post(route('bookings.cancel', $booking))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(1, $this->customer->notifications()->where('data->event_type', 'booking_status_updated')->count());

        // Completed booking cannot be cancelled
        $completed = ServiceBooking::create([
            'booking_number' => 'MRT-BK-B03-2',
            'user_id' => $this->customer->id,
            'service_id' => $service->id,
            'scheduled_date' => now()->subDay()->toDateString(),
            'scheduled_slot' => '09:00-11:00',
            'total_amount' => 499,
            'status' => 'completed',
        ]);

        $this->actingAs($this->customer, 'web')
            ->post(route('bookings.cancel', $completed))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('completed', $completed->fresh()->status);
    }
}
