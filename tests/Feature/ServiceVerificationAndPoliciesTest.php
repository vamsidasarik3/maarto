<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceVerificationAndPoliciesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_policy_pages_render_and_are_linked_in_footer_and_register(): void
    {
        $this->get('/privacy-policy')->assertStatus(200)->assertSee('Privacy Policy');
        $this->get('/terms')->assertStatus(200)->assertSee('Terms &amp; Conditions', false);
        $this->get('/refund-policy')->assertStatus(200)->assertSee('Refund &amp; Cancellation Policy', false);

        // /register intentionally redirects (302) to unified OTP /login (preserving optional ref code)
        $this->get('/register')
            ->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertStatus(200)
            ->assertSee(route('policies.terms'))
            ->assertSee(route('policies.privacy'));
    }

    public function test_admin_and_customer_service_pin_extra_parts_and_direct_payment_flow(): void
    {
        $permView = Permission::firstOrCreate(['name' => 'bookings.view', 'guard_name' => 'admin']);
        $permUpd = Permission::firstOrCreate(['name' => 'bookings.update_status', 'guard_name' => 'admin']);
        $role = Role::firstOrCreate(['name' => 'Ops Admin', 'guard_name' => 'admin']);
        $role->givePermissionTo([$permView, $permUpd]);

        $admin = AdminUser::create([
            'name' => 'Ops Admin',
            'email' => 'ops@example.com',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);
        $admin->assignRole($role);

        $customer = User::create([
            'name' => 'Booking Customer',
            'email' => 'bkcust@example.com',
            'phone' => '+919800009999',
            'password' => Hash::make('Password123'),
            'email_verified_at' => now(),
            'status' => 'active',
        ]);

        $cat = Category::create(['name' => 'AC Services', 'slug' => 'ac-services', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'title' => 'AC Repair',
            'slug' => 'ac-repair',
            'starting_price' => 599.00,
            'duration_minutes' => 60,
            'is_active' => true,
        ]);

        $booking = ServiceBooking::create([
            'booking_number' => 'MRT-BK-TEST-9001',
            'user_id' => $customer->id,
            'service_id' => $service->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_slot' => '11:00-13:00',
            'total_amount' => 599.00,
            'status' => 'confirmed',
            'verification_pin' => '4321',
        ]);

        // 1. Invalid PIN is rejected
        $this->actingAs($admin, 'admin')
            ->post(route('admin.bookings.verify-pin', $booking), ['pin' => '0000'])
            ->assertSessionHasErrors('pin');
        $this->assertNull($booking->fresh()->pin_verified_at);

        // 2. Valid PIN verifies and transitions confirmed -> in_progress
        $this->actingAs($admin, 'admin')
            ->post(route('admin.bookings.verify-pin', $booking), ['pin' => '4321'])
            ->assertRedirect();
        $booking->refresh();
        $this->assertNotNull($booking->pin_verified_at);
        $this->assertSame('in_progress', $booking->status);

        // 3. Admin proposes extra part -> Customer approves once
        $this->actingAs($admin, 'admin')
            ->post(route('admin.bookings.extra-parts', $booking), [
                'part_name' => 'Capacitor Replacement',
                'part_amount' => 350.00,
            ])
            ->assertRedirect();

        $this->assertSame('pending', $booking->fresh()->extra_parts_status);

        $this->actingAs($customer, 'web')
            ->post(route('bookings.extra-parts.respond', $booking), ['decision' => 'approve'])
            ->assertRedirect();

        $booking->refresh();
        $this->assertSame('approved', $booking->extra_parts_status);
        $this->assertEquals(949.00, (float) $booking->total_amount);

        // Duplicate approve cannot inflate total again
        $this->actingAs($customer, 'web')
            ->post(route('bookings.extra-parts.respond', $booking), ['decision' => 'approve'])
            ->assertSessionHas('error');
        $this->assertEquals(949.00, (float) $booking->fresh()->total_amount);

        // 4. Admin records direct-to-technician payment
        $this->actingAs($admin, 'admin')
            ->post(route('admin.bookings.record-payment', $booking), [
                'payment_method' => 'technician_direct',
                'payment_status' => 'paid',
                'payment_collected_amount' => 949.00,
            ])
            ->assertRedirect();

        $booking->refresh();
        $this->assertSame('technician_direct', $booking->payment_method);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertEquals(949.00, (float) $booking->payment_collected_amount);
    }

    public function test_shiprocket_tracking_sync_works_with_fake_http(): void
    {
        config()->set('integrations.shiprocket.email', 'demo@shiprocket.local');
        config()->set('integrations.shiprocket.password', 'secret');
        config()->set('services.shiprocket.email', 'demo@shiprocket.local');
        config()->set('services.shiprocket.password', 'secret');

        Http::fake([
            '*/auth/login' => Http::response(['token' => 'sr_token_123'], 200),
            '*/courier/track/awb/*' => Http::response([
                'tracking_data' => [
                    'shipment_status_label' => 'Delivered',
                    'courier_name' => 'Delhivery Air',
                ],
            ], 200),
        ]);

        $permView = Permission::firstOrCreate(['name' => 'orders.view', 'guard_name' => 'admin']);
        $permUpd = Permission::firstOrCreate(['name' => 'orders.update_status', 'guard_name' => 'admin']);
        $role = Role::firstOrCreate(['name' => 'Order Admin', 'guard_name' => 'admin']);
        $role->givePermissionTo([$permView, $permUpd]);

        $admin = AdminUser::create([
            'name' => 'Order Admin',
            'email' => 'ordadmin@example.com',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);
        $admin->assignRole($role);

        $customer = User::create([
            'name' => 'Order Customer',
            'email' => 'ordcust@example.com',
            'phone' => '+919800008888',
            'password' => Hash::make('Password123'),
            'status' => 'active',
        ]);

        $order = Order::create([
            'order_number' => 'MRT-ORD-SR-001',
            'user_id' => $customer->id,
            'subtotal' => 500,
            'total_amount' => 500,
            'payable_amount' => 500,
            'status' => 'shipped',
            'payment_status' => 'paid',
            'tracking_number' => 'AWB123456',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.orders.sync-shiprocket', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertSame('Delhivery Air', $order->shipping_carrier);
    }
}
