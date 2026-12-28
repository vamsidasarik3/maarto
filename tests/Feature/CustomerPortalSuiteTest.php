<?php

namespace Tests\Feature;

use App\Models\CustomerAddress;
use App\Models\CustomerEvent;
use App\Models\CustomerFavourite;
use App\Models\Order;
use App\Models\OtpCode;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Auth\OtpService;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerPortalSuiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_all_customer_portal_pages(): void
    {
        $routes = [
            '/dashboard',
            '/profile',
            '/my-orders',
            '/my-bookings',
            '/my-events',
            '/addresses',
            '/my-wallet',
            '/my-referrals',
            '/my-favourites',
            '/notifications',
            '/support',
            '/account-settings',
        ];

        foreach ($routes as $uri) {
            $this->get($uri)->assertRedirect(route('login'));
        }
    }

    public function test_all_customer_portal_pages_render_inside_maarto_site_shell(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $customer = User::where('email', 'demo.customer@maarto.in')->firstOrFail();
        $order = $customer->orders()->firstOrFail();
        $booking = $customer->bookings()->firstOrFail();
        $ticket = $customer->supportTickets()->firstOrFail();

        $this->actingAs($customer, 'web');

        $urls = [
            route('dashboard'),
            route('profile.edit'),
            route('orders.index'),
            route('orders.show', $order),
            route('bookings.index'),
            route('bookings.show', $booking),
            route('events.index'),
            route('addresses.index'),
            route('wallet.index'),
            route('referrals.index'),
            route('favourites.index'),
            route('notifications.index'),
            route('support.index'),
            route('support.show', $ticket),
            route('account.settings'),
        ];

        foreach ($urls as $url) {
            $this->get($url)
                ->assertStatus(200)
                ->assertSee('mh-navbar')
                ->assertSee('maarto-portal-sidebar')
                ->assertSee('maarto-footer');
        }

        $this->get(route('orders.invoice', $order))
            ->assertStatus(200)
            ->assertSee($order->order_number);
    }

    public function test_customer_data_isolation_prevents_cross_customer_access(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $owner = User::where('email', 'demo.customer@maarto.in')->firstOrFail();
        $otherCustomer = User::create([
            'name' => 'Other Customer',
            'email' => 'other@example.com',
            'phone' => '+919900099000',
            'password' => bcrypt('Secret123!'),
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);

        $order = $owner->orders()->firstOrFail();
        $booking = $owner->bookings()->firstOrFail();
        $address = $owner->addresses()->firstOrFail();
        $ticket = $owner->supportTickets()->firstOrFail();
        $favourite = $owner->favourites()->firstOrFail();
        $notification = $owner->notifications()->firstOrFail();

        $this->actingAs($otherCustomer, 'web');

        $this->get(route('orders.show', $order))->assertStatus(403);
        $this->get(route('orders.invoice', $order))->assertStatus(403);
        $this->get(route('bookings.show', $booking))->assertStatus(403);
        $this->put(route('addresses.update', $address), [
            'label' => 'Hijack',
            'recipient_name' => 'Evil',
            'phone' => '+919900099000',
            'address_line_1' => 'Nowhere',
            'city' => 'Hyderabad',
        ])->assertStatus(403);
        $this->patch(route('addresses.default', $address))->assertStatus(403);
        $this->delete(route('addresses.destroy', $address))->assertStatus(403);
        $this->delete(route('favourites.destroy', $favourite))->assertStatus(403);
        $this->get(route('support.show', $ticket))->assertStatus(403);
        $this->post(route('support.reply', $ticket), ['message' => 'Unauthorized'])->assertStatus(403);
        $this->patch(route('notifications.read', $notification->id))->assertStatus(404);
    }

    public function test_customer_portal_crud_mutations_and_referral_tracking_work(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $customer = User::where('email', 'demo.customer@maarto.in')->firstOrFail();
        $this->actingAs($customer, 'web');

        // 1. Update personal info
        $this->put(route('profile.update'), [
            'name' => 'Demo Updated Name',
            'email' => $customer->email,
            'phone' => $customer->phone,
            'default_city' => 'Bengaluru',
            'date_of_birth' => '1994-05-15',
            'gender' => 'male',
        ])->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame('Demo Updated Name', $customer->name);
        $this->assertSame('Bengaluru', $customer->default_city);
        $this->assertSame('male', $customer->gender);

        // 2. Edit address & add address
        $address = $customer->addresses()->firstOrFail();
        $this->put(route('addresses.update', $address), [
            'label' => 'Studio',
            'recipient_name' => 'Demo Updated Name',
            'phone' => '+919876501234',
            'address_line_1' => 'Updated Street 42',
            'city' => 'Bengaluru',
            'postal_code' => '560001',
        ])->assertSessionHas('success');
        $this->assertSame('Studio', $address->fresh()->label);

        // 3. Submit event request through public events workflow
        $this->seed(\Database\Seeders\EventModuleSeeder::class);
        $evtCat = \App\Models\EventCategory::firstOrFail();
        $evtPerf = \App\Models\EventPerformer::firstOrFail();
        $this->post(route('events.request.store'), [
            'event_category_id' => $evtCat->id,
            'performer_ids' => [$evtPerf->id],
            'customer_name' => $customer->name,
            'mobile_number' => '+919876501234',
            'event_date' => now()->addDays(14)->toDateString(),
            'address' => 'Indiranagar Lawn',
            'city' => 'Bengaluru',
        ])->assertRedirect();
        $this->assertTrue(\App\Models\EventRequest::where('user_id', $customer->id)->where('city', 'Bengaluru')->exists());

        // 4. Favourites toggle
        $service = Service::where('is_active', true)->firstOrFail();
        $this->postJson(route('favourites.toggle'), ['type' => 'service', 'id' => $service->id])
            ->assertStatus(200)
            ->assertJsonStructure(['favourited', 'message']);

        // 5. Notifications mark all read
        $this->assertGreaterThan(0, $customer->unreadNotifications()->count());
        $this->post(route('notifications.readAll'))->assertSessionHas('success');
        $this->assertEquals(0, $customer->unreadNotifications()->count());

        // 6. Support ticket create & reply
        $this->post(route('support.store'), [
            'category' => 'order',
            'priority' => 'high',
            'subject' => 'Need invoice GST correction',
            'message' => 'Please update GST number on order.',
        ])->assertRedirect();

        $ticket = SupportTicket::where('user_id', $customer->id)
            ->where('subject', 'Need invoice GST correction')
            ->firstOrFail();
        $this->post(route('support.reply', $ticket), ['message' => 'Follow-up note'])
            ->assertSessionHas('success');
        $this->assertEquals(2, $ticket->replies()->count());

        // 7. Notification preferences
        $this->patch(route('account.preferences'), [
            'orders' => '1',
            'bookings' => '1',
            'promotions' => '1',
        ])->assertSessionHas('success');
        $this->assertTrue((bool) ($customer->fresh()->notification_preferences['promotions'] ?? false));

        // 8. Referral code attribution via Mobile + OTP signup
        $this->post(route('logout'));
        config()->set('services.sms.demo_otp_enabled', false);
        config()->set('integrations.sms.otp_length', 6);

        $this->get(route('login', ['ref' => $customer->referral_code]))->assertOk();
        $this->post(route('login.otp.send'), ['phone' => '+919811199999'])
            ->assertRedirect(route('login.otp'));

        $otp = OtpCode::where('phone', '+919811199999')->latest('id')->firstOrFail();
        $otp->update(['code_hash' => \Illuminate\Support\Facades\Hash::make('654321')]);

        $this->post(route('login.otp.verify'), [
            'phone' => '+919811199999',
            'code' => '654321',
        ])->assertRedirect(route('onboarding.show'));

        $this->assertTrue(Referral::where('referrer_id', $customer->id)->whereIn('status', ['pending', 'completed'])->exists());
    }

    public function test_demo_mobile_otp_1234_works_without_full_name_and_logo_renders_across_pages(): void
    {
        // Official Maarto PNG logo renders across homepage, customer login, OTP page, and admin login
        foreach (['/', '/login', '/login/otp', '/admin/login'] as $page) {
            $this->get($page)
                ->assertStatus(200)
                ->assertSee('maarto-brand-logo-img', false)
                ->assertSee('assets/images/brand/', false);
        }

        // Full name input must NOT appear on OTP send page
        $this->get('/login/otp')
            ->assertStatus(200)
            ->assertDontSee('name="name"', false);

        config()->set('integrations.sms.provider', 'log');
        config()->set('services.sms.driver', 'log');
        config()->set('services.sms.demo_otp_enabled', true);
        config()->set('services.sms.demo_otp_code', '1234');

        $this->assertTrue(app(OtpService::class)->isDemoOtpActive());

        // Phone-only OTP send succeeds for new registration without name
        $this->post(route('login.otp.send'), [
            'phone' => '+919812345678',
            'mode' => 'register',
        ])->assertRedirect(route('login.otp'));

        // Full name input must NOT appear on OTP verification page either
        $this->get('/login/otp')
            ->assertStatus(200)
            ->assertDontSee('name="name"', false)
            ->assertSee('1234');

        // Wrong code still rejected
        $this->post(route('login.otp.verify'), [
            'phone' => '+919812345678',
            'code' => '9999',
        ])->assertSessionHasErrors('code');

        // Common demo OTP 1234 succeeds without full name
        $this->post(route('login.otp.verify'), [
            'phone' => '+919812345678',
            'code' => '1234',
        ])->assertRedirect(route('onboarding.show'));

        $this->assertAuthenticated('web');
    }
}
