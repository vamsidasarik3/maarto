<?php

namespace Tests\Feature;

use App\Jobs\Integrations\SendPushNotificationJob;
use App\Jobs\Integrations\SendSmsJob;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\EventRequest;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\ShipmentRecord;
use App\Models\User;
use App\Services\Integrations\Shiprocket\ShiprocketService;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\ReferralService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationAutomationTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingSeeder::class, PermissionSeeder::class, AdminUserSeeder::class]);
        $this->admin = AdminUser::firstOrFail();

        $this->customer = User::create([
            'name' => 'Notif Customer',
            'phone' => '+919876590001',
            'phone_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'status' => 'active',
        ]);
    }

    public function test_order_and_payment_notifications_dispatch_on_actual_transitions_only(): void
    {
        Queue::fake();

        $order = Order::create([
            'order_number' => 'MRT-NTF-1001',
            'user_id' => $this->customer->id,
            'subtotal' => 500,
            'total_amount' => 500,
            'payable_amount' => 500,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);

        // Status transition pending -> confirmed + payment pending -> paid
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.orders.status', $order), [
                'status' => 'confirmed',
                'payment_status' => 'paid',
            ])
            ->assertRedirect();

        $this->assertSame(2, $this->customer->notifications()->count());
        Queue::assertPushed(SendSmsJob::class, 2);
        Queue::assertPushed(SendPushNotificationJob::class, 2);

        // Repeating the exact same status update must NOT send duplicate notifications
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.orders.status', $order), [
                'status' => 'confirmed',
                'payment_status' => 'paid',
            ])
            ->assertRedirect();

        $this->assertSame(2, $this->customer->notifications()->count());
        Queue::assertPushed(SendSmsJob::class, 2);
    }

    public function test_shipment_webhook_dispatches_out_for_delivery_and_delivered_once(): void
    {
        Queue::fake();
        config()->set('integrations.shiprocket.webhook_secret', 'sr_test_secret');

        $order = Order::create([
            'order_number' => 'MRT-SR-NTF-1',
            'user_id' => $this->customer->id,
            'subtotal' => 800,
            'total_amount' => 800,
            'payable_amount' => 800,
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'status' => 'shipped',
        ]);
        ShipmentRecord::create([
            'order_id' => $order->id,
            'provider' => 'shiprocket',
            'awb_code' => 'AWB-NTF-1',
            'status' => 'in_transit',
        ]);

        $sr = app(ShiprocketService::class);
        $sr->handleWebhook(['awb' => 'AWB-NTF-1', 'current_status' => 'Out For Delivery'], 'sr_test_secret');
        $sr->handleWebhook(['awb' => 'AWB-NTF-1', 'current_status' => 'Out For Delivery'], 'sr_test_secret');
        $sr->handleWebhook(['awb' => 'AWB-NTF-1', 'current_status' => 'Delivered'], 'sr_test_secret');
        $sr->handleWebhook(['awb' => 'AWB-NTF-1', 'current_status' => 'Delivered'], 'sr_test_secret');

        $this->assertSame(2, $this->customer->notifications()->count());
        $events = $this->customer->notifications()->get()->pluck('data.event_type')->all();
        $this->assertContains('shipment_out_for_delivery', $events);
        $this->assertContains('order_delivered', $events);
    }

    public function test_booking_lifecycle_and_extra_parts_notifications(): void
    {
        Queue::fake();

        $cat = Category::create(['name' => 'Plumbing', 'slug' => 'plumbing-ntf', 'type' => 'service', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'title' => 'Tap Repair',
            'slug' => 'tap-repair-ntf',
            'starting_price' => 299,
            'is_active' => true,
        ]);

        $this->actingAs($this->customer, 'web')
            ->post(route('bookings.store', $service->slug), [
                'scheduled_date' => now()->addDay()->toDateString(),
                'scheduled_slot' => '09:00-11:00',
            ])
            ->assertRedirect(route('bookings.index'));

        $booking = ServiceBooking::where('user_id', $this->customer->id)->firstOrFail();

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.bookings.status', $booking), [
                'status' => 'technician_assigned',
                'technician_name' => 'Ramesh Kumar',
                'technician_phone' => '+919876500099',
            ])
            ->assertRedirect();

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.bookings.extra-parts', $booking), [
                'part_name' => 'Brass Valve',
                'part_amount' => 350,
            ])
            ->assertRedirect();

        $this->actingAs($this->customer, 'web')
            ->post(route('bookings.extra-parts.respond', $booking), ['decision' => 'approve'])
            ->assertRedirect();

        $events = $this->customer->notifications()->get()->pluck('data.event_type')->all();
        $this->assertContains('booking_created', $events);
        $this->assertContains('technician_assigned', $events);
        $this->assertContains('booking_extra_parts_proposed', $events);
        $this->assertContains('booking_extra_parts_responded', $events);

        // Technician private phone number must NOT be exposed in notification body
        $allBodies = $this->customer->notifications()->get()->pluck('data.body')->implode(' ');
        $this->assertStringNotContainsString('9876500099', $allBodies);
    }

    public function test_event_request_notifications_dispatch_on_submit_and_status_change(): void
    {
        Queue::fake();

        $cat = EventCategory::create(['name' => 'Weddings', 'slug' => 'weddings-ntf', 'is_active' => true]);
        $performer = EventPerformer::create([
            'event_category_id' => $cat->id,
            'name' => 'Live Band',
            'slug' => 'live-band-ntf',
            'is_active' => true,
        ]);

        $this->actingAs($this->customer, 'web')
            ->post(route('events.request.store'), [
                'event_category_id' => $cat->id,
                'performer_ids' => [$performer->id],
                'customer_name' => 'Notif Customer',
                'mobile_number' => '+919876590001',
                'event_date' => now()->addDays(10)->toDateString(),
                'address' => '12 Park Lane',
                'city' => 'Hyderabad',
            ])
            ->assertRedirect();

        $evt = EventRequest::where('user_id', $this->customer->id)->firstOrFail();

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.events.requests.update', $evt), ['status' => 'confirmed'])
            ->assertRedirect();

        // Same status repeated -> no duplicate notification
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.events.requests.update', $evt), ['status' => 'confirmed'])
            ->assertRedirect();

        $events = $this->customer->notifications()->get()->pluck('data.event_type')->all();
        $this->assertSame(2, count($events));
        $this->assertContains('event_request_submitted', $events);
        $this->assertContains('event_status_updated', $events);
    }

    public function test_preferences_marketing_opt_out_and_template_disable_are_enforced(): void
    {
        Queue::fake();

        $this->customer->update([
            'notification_preferences' => [
                'orders' => true,
                'bookings' => true,
                'events' => true,
                'promotions' => false,
                'channel_sms' => false,
                'channel_push' => true,
            ],
        ]);

        $dispatcher = app(NotificationDispatcher::class);

        // Marketing offer must NOT deliver when promotions = false
        $dispatcher->dispatch($this->customer, 'promotional_offer', ['title' => 'Sale', 'message' => '50% off'], null, null, 'promo:1', ['marketing' => true]);
        $this->assertSame(0, $this->customer->notifications()->count());

        // Transactional order notification still sends in-app + push, but skips SMS (channel_sms = false)
        $dispatcher->dispatch($this->customer, 'order_placed', ['order_number' => 'MRT-P-1', 'amount' => '100.00', 'status' => 'Pending'], null, '/my-orders', 'pref:1');
        $this->assertSame(1, $this->customer->notifications()->count());
        Queue::assertNotPushed(SendSmsJob::class);
        Queue::assertPushed(SendPushNotificationJob::class, 1);

        // Disabling a template in admin prevents delivery for that event+channel
        NotificationTemplate::seedDefaults();
        NotificationTemplate::where('event_type', 'order_confirmed')->where('channel', 'fcm')->update(['is_enabled' => false]);
        $dispatcher->dispatch($this->customer, 'order_confirmed', ['order_number' => 'MRT-P-2', 'status' => 'Confirmed'], null, '/my-orders', 'tpl:off');
        Queue::assertPushed(SendPushNotificationJob::class, 1); // still 1, not incremented
    }

    public function test_duplicate_prevention_literal_template_escaping_and_read_unread(): void
    {
        Queue::fake();

        $dispatcher = app(NotificationDispatcher::class);

        // Same dedupKey twice creates exactly 1 in-app notification & 1 log per channel
        $dispatcher->dispatch($this->customer, 'wallet_credit', ['amount' => '100.00', 'reference' => 'WAL-1'], null, '/my-wallet', 'wal:1');
        $dispatcher->dispatch($this->customer, 'wallet_credit', ['amount' => '100.00', 'reference' => 'WAL-1'], null, '/my-wallet', 'wal:1');

        $this->assertSame(1, $this->customer->notifications()->count());
        $this->assertSame(1, NotificationLog::where('event_type', 'wallet_credit')->where('channel', 'in_app')->count());

        // Literal placeholder escaping strips tags and never executes Blade/PHP
        $rendered = NotificationTemplate::renderStrings(
            'Order {order_number}',
            'Hi {name}, status {status}',
            ['order_number' => '<b>MRT-1</b>', 'name' => '{{ 1+1 }}', 'status' => '<script>x</script>Paid']
        );
        $this->assertSame('Order MRT-1', $rendered['title']);
        $this->assertSame('Hi {{ 1+1 }}, status xPaid', $rendered['message']);

        // Customer read/unread operations
        $notif = $this->customer->notifications()->firstOrFail();
        $this->actingAs($this->customer, 'web')
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Wallet Credited');

        $this->actingAs($this->customer, 'web')
            ->patch(route('notifications.read', $notif->id))
            ->assertRedirect();
        $this->assertSame(0, $this->customer->unreadNotifications()->count());

        // Mark all read
        $dispatcher->dispatch($this->customer, 'wallet_debit', ['amount' => '50.00', 'reference' => 'WAL-2'], null, '/my-wallet', 'wal:2');
        $this->assertSame(1, $this->customer->unreadNotifications()->count());
        $this->actingAs($this->customer, 'web')
            ->post(route('notifications.readAll'))
            ->assertRedirect();
        $this->assertSame(0, $this->customer->unreadNotifications()->count());
    }

    public function test_admin_notification_management_retry_and_authorization(): void
    {
        Queue::fake();

        // Customer cannot access admin notification routes
        $this->actingAs($this->customer, 'web')
            ->get(route('admin.notifications.index'))
            ->assertRedirect(route('admin.login'));

        $failedLog = NotificationLog::create([
            'user_id' => $this->customer->id,
            'channel' => 'sms',
            'event_type' => 'order_confirmed',
            'target_masked' => '+91****0001',
            'title' => 'Order Confirmed',
            'message' => 'Your order MRT-RETRY-1 is confirmed.',
            'status' => 'failed',
            'error_message' => 'Gateway timeout',
        ]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.notifications.index', ['status' => 'failed']))
            ->assertOk()
            ->assertSee('order_confirmed');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.notifications.retry', $failedLog))
            ->assertRedirect();

        $this->assertSame('queued', $failedLog->fresh()->status);
        Queue::assertPushed(SendSmsJob::class, 1);

        // Admin templates page renders and updates cleanly
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.notifications.templates'))
            ->assertOk()
            ->assertSee('order_placed');

        $tpl = NotificationTemplate::where('event_type', 'order_placed')->where('channel', 'in_app')->firstOrFail();
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.notifications.templates.update', $tpl), [
                'title' => 'Order Received!',
                'message' => 'Order {order_number} received.',
                'is_enabled' => '1',
            ])
            ->assertRedirect();

        $this->assertSame('Order Received!', $tpl->fresh()->title);
    }

    public function test_referral_commission_notification_runs_without_breaking_ledger(): void
    {
        Queue::fake();

        $referred = User::create([
            'name' => 'Friend User',
            'phone' => '+919876590002',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);
        $code = $this->customer->ensureReferralCode();

        app(ReferralService::class)->attributeAndProcessRegistration($referred, $code);

        $events = $this->customer->notifications()->get()->pluck('data.event_type')->all();
        $this->assertContains('referral_registered', $events);
    }
}
