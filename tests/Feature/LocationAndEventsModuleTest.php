<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\CustomerAddress;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\EventRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\EventModuleSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationAndEventsModuleTest extends TestCase
{
    use RefreshDatabase;

    private function createVerifiedCustomer(string $email = 'loc@example.com'): User
    {
        static $phoneSeq = 200;
        $phone = '+9198765' . str_pad((string) ($phoneSeq++), 5, '0', STR_PAD_LEFT);

        return User::create([
            'name' => 'Location Tester',
            'email' => $email,
            'phone' => $phone,
            'password' => bcrypt('Secret123!'),
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);
    }

    public function test_customer_address_crud_default_isolation_and_ajax_inline_add(): void
    {
        $customer = $this->createVerifiedCustomer();
        $other = $this->createVerifiedCustomer('other-loc@example.com');

        $this->actingAs($customer, 'web');

        // Normal POST add with landmark, locality, coordinates
        $this->post(route('addresses.store'), [
            'label' => 'Home',
            'recipient_name' => 'Location Tester',
            'phone' => '+919876543210',
            'address_line_1' => 'Plot 12, Jubilee Hills',
            'landmark' => 'Near KBR Park',
            'locality' => 'Jubilee Hills',
            'city' => 'Hyderabad',
            'state' => 'Telangana',
            'postal_code' => '500033',
            'country' => 'India',
            'latitude' => '17.4239000',
            'longitude' => '78.4138000',
            'place_id' => 'ChIJ_TEST_PLACE_1',
            'is_default' => '1',
        ])->assertSessionHas('success');

        $home = CustomerAddress::where('user_id', $customer->id)->firstOrFail();
        $this->assertTrue($home->is_default);
        $this->assertSame('Near KBR Park', $home->landmark);

        // JSON inline add (used in booking/checkout without losing page state)
        $this->postJson(route('addresses.store'), [
            'label' => 'Work',
            'recipient_name' => 'Location Tester',
            'phone' => '+919876543210',
            'address_line_1' => 'Mindspace Tower 4',
            'city' => 'Hyderabad',
            'is_default' => 0,
        ])->assertStatus(201)->assertJsonPath('address.label', 'Work');

        $work = CustomerAddress::where('user_id', $customer->id)->where('label', 'Work')->firstOrFail();
        $this->assertFalse($work->is_default);

        // Set Work as default -> only Work is default
        $this->patch(route('addresses.default', $work))->assertSessionHas('success');
        $this->assertFalse($home->fresh()->is_default);
        $this->assertTrue($work->fresh()->is_default);

        // Cross-customer isolation
        $this->actingAs($other, 'web');
        $this->put(route('addresses.update', $home), [
            'label' => 'Hack',
            'recipient_name' => 'Hack',
            'phone' => '+919876543210',
            'address_line_1' => 'Hack',
            'city' => 'Hyderabad',
        ])->assertStatus(403);
        $this->delete(route('addresses.destroy', $home))->assertStatus(403);
    }

    public function test_booking_and_cart_checkout_store_immutable_address_snapshots(): void
    {
        $this->seed(CatalogSeeder::class);
        $customer = $this->createVerifiedCustomer('snap@example.com');
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Snap User',
            'phone' => '+919876543210',
            'address_line_1' => 'Original Street 101',
            'landmark' => 'Old Landmark',
            'city' => 'Hyderabad',
            'postal_code' => '500033',
            'is_default' => true,
        ]);

        $this->actingAs($customer, 'web');

        // Service booking snapshot
        $service = Service::active()->firstOrFail();
        $this->post(route('bookings.store', $service->slug), [
            'scheduled_date' => now()->addDays(2)->toDateString(),
            'scheduled_slot' => '09:00-11:00',
            'address_id' => $address->id,
        ])->assertRedirect(route('bookings.index'));

        $booking = ServiceBooking::where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('Original Street 101', $booking->address_snapshot['address_line_1']);

        // Cart checkout snapshot
        $product = Product::active()->firstOrFail();
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1]);
        $this->post(route('cart.checkout'), ['address_id' => $address->id])->assertRedirect();

        $order = Order::where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('Original Street 101', $order->address_snapshot['address_line_1']);

        // Edit saved address later -> historical snapshots remain unchanged
        $this->put(route('addresses.update', $address), [
            'label' => 'Home',
            'recipient_name' => 'Snap User',
            'phone' => '+919876543210',
            'address_line_1' => 'Brand New Street 999',
            'city' => 'Bengaluru',
        ])->assertSessionHas('success');

        $this->assertSame('Original Street 101', $booking->fresh()->address_snapshot['address_line_1']);
        $this->assertSame('Original Street 101', $order->fresh()->address_snapshot['address_line_1']);
    }

    public function test_public_events_multi_performer_request_duplicate_guard_and_customer_history(): void
    {
        $this->seed(EventModuleSeeder::class);
        $customer = $this->createVerifiedCustomer('events@example.com');

        // Public landing & category pages
        $this->get(route('events.landing'))
            ->assertStatus(200)
            ->assertSee('Birthday Party')
            ->assertSee('Popular Performers');

        $category = EventCategory::where('slug', 'birthday-party')->firstOrFail();
        $this->get(route('events.category', $category->slug))
            ->assertStatus(200)
            ->assertSee('Select Performers');

        $performers = EventPerformer::active()->take(2)->pluck('id')->all();

        // Inactive performer rejected
        $inactive = EventPerformer::create([
            'name' => 'Inactive Act',
            'slug' => 'inactive-act',
            'is_active' => false,
        ]);
        $this->actingAs($customer, 'web');
        $this->post(route('events.request.store'), [
            'event_category_id' => $category->id,
            'performer_ids' => [$inactive->id],
            'customer_name' => $customer->name,
            'mobile_number' => '+919876543210',
            'event_date' => now()->addDays(10)->toDateString(),
            'address' => 'Venue Hall 1',
            'city' => 'Hyderabad',
        ])->assertSessionHasErrors('performer_ids');

        // Valid multi-performer submission
        $payload = [
            'event_category_id' => $category->id,
            'performer_ids' => $performers,
            'customer_name' => $customer->name,
            'mobile_number' => '+919876543210',
            'email' => $customer->email,
            'event_date' => now()->addDays(10)->toDateString(),
            'preferred_time' => '7:00 PM',
            'budget_min' => 15000,
            'budget_max' => 30000,
            'guest_count' => 60,
            'address' => 'Taj Banjara Lawn',
            'landmark' => 'Road No 1',
            'city' => 'Hyderabad',
            'latitude' => '17.4156000',
            'longitude' => '78.4482000',
        ];

        $resp = $this->post(route('events.request.store'), $payload);
        $req = EventRequest::firstOrFail();
        $resp->assertRedirect(route('events.confirmation', $req->request_number));
        $this->assertEquals(2, $req->performers()->count());
        $this->assertSame('pending', $req->status);

        // Venue is NOT added to customer_addresses
        $this->assertEquals(0, CustomerAddress::where('user_id', $customer->id)->count());

        // Duplicate submission prevented
        $this->post(route('events.request.store'), $payload)
            ->assertRedirect(route('events.confirmation', $req->request_number));
        $this->assertEquals(1, EventRequest::count());

        // Internal admin notes not leaked to customer event history
        $req->update(['admin_notes' => 'SECRET_INTERNAL_MARGIN_NOTE']);
        $this->get(route('events.index'))
            ->assertStatus(200)
            ->assertSee($req->request_number)
            ->assertDontSee('SECRET_INTERNAL_MARGIN_NOTE');
    }

    public function test_admin_can_audit_addresses_and_manage_events(): void
    {
        $this->seed([PermissionSeeder::class, AdminUserSeeder::class, EventModuleSeeder::class]);
        $admin = AdminUser::firstOrFail();
        $customer = $this->createVerifiedCustomer('adm@example.com');
        $addr = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => 'Adm Target',
            'phone' => '+919876543210',
            'address_line_1' => 'Street 9',
            'city' => 'Pune',
        ]);

        $cat = EventCategory::firstOrFail();
        $req = EventRequest::create([
            'request_number' => 'MRT-EVT-ADM001',
            'user_id' => $customer->id,
            'event_category_id' => $cat->id,
            'customer_name' => $customer->name,
            'mobile_number' => '+919876543210',
            'event_date' => now()->addDays(5)->toDateString(),
            'address' => 'Venue 1',
            'city' => 'Pune',
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'admin');

        $this->get(route('admin.addresses.index', ['city' => 'Pune']))
            ->assertStatus(200)
            ->assertSee('Adm Target');
        $this->get(route('admin.addresses.show', $addr))->assertStatus(200);

        $this->get(route('admin.events.categories.index'))->assertStatus(200);
        $this->get(route('admin.events.banners.index'))->assertStatus(200);
        $this->get(route('admin.events.performers.index'))->assertStatus(200);
        $this->get(route('admin.events.requests.show', $req))->assertStatus(200);

        $this->put(route('admin.events.requests.update', $req), [
            'status' => 'quotation_shared',
            'assigned_admin_id' => $admin->id,
            'admin_notes' => 'Shared ₹22,000 package quote.',
        ])->assertSessionHas('success');

        $req->refresh();
        $this->assertSame('quotation_shared', $req->status);
        $this->assertNotNull($req->contacted_at);
    }
}
