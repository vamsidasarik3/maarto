<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Batch02SupportAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private User $customer;

    private User $otherCustomer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingSeeder::class, PermissionSeeder::class, AdminUserSeeder::class]);
        $this->admin = AdminUser::firstOrFail();

        $this->customer = User::create([
            'name' => 'Support Customer',
            'phone' => '+919876591001',
            'phone_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'status' => 'active',
        ]);

        $this->otherCustomer = User::create([
            'name' => 'Other Customer',
            'phone' => '+919876591002',
            'phone_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'status' => 'active',
        ]);
    }

    public function test_support_ticket_full_customer_admin_conversation_and_unread_tracking(): void
    {
        Queue::fake();

        // Customer creates ticket
        $this->actingAs($this->customer, 'web')
            ->post(route('support.store'), [
                'category' => 'order',
                'priority' => 'high',
                'subject' => 'Missing screw pack',
                'message' => 'Please send the missing mounting kit.',
            ])
            ->assertRedirect();

        $ticket = SupportTicket::where('user_id', $this->customer->id)->firstOrFail();
        $this->assertSame('open', $ticket->status);

        // Other customer cannot view or reply (403)
        $this->actingAs($this->otherCustomer, 'web')
            ->get(route('support.show', $ticket))
            ->assertForbidden();
        $this->actingAs($this->otherCustomer, 'web')
            ->post(route('support.reply', $ticket), ['message' => 'Unauthorized'])
            ->assertForbidden();

        // Customer cannot access admin support panel
        $this->actingAs($this->customer, 'web')
            ->get(route('admin.support.index'))
            ->assertRedirect(route('admin.login'));

        // Admin sees unread customer message, opens ticket (marks read), replies (notifies customer)
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.support.index', ['priority' => 'high']))
            ->assertOk()
            ->assertSee($ticket->ticket_number)
            ->assertSee('1 unread');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.support.show', $ticket))
            ->assertOk()
            ->assertSee('Missing screw pack');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.support.reply', $ticket), [
                'message' => 'We have dispatched a replacement kit today.',
            ])
            ->assertRedirect();

        $this->assertSame('in_progress', $ticket->fresh()->status);
        $this->assertSame(1, $this->customer->unreadNotifications()->count());

        // Customer sees unread admin reply badge on support index & unread count on dashboard
        $this->actingAs($this->customer, 'web')
            ->get(route('support.index'))
            ->assertOk()
            ->assertSee('1 unread reply');

        $this->actingAs($this->customer, 'web')
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Notifications');

        // Opening ticket marks admin reply as read
        $this->actingAs($this->customer, 'web')
            ->get(route('support.show', $ticket))
            ->assertOk()
            ->assertSee('We have dispatched a replacement kit today.');

        $this->assertSame(
            0,
            $ticket->replies()->where('sender_type', 'admin')->whereNull('read_at')->count()
        );

        // Admin resolves ticket -> notifies customer; repeating same status does not duplicate
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.support.status', $ticket), ['status' => 'resolved'])
            ->assertRedirect();
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.support.status', $ticket), ['status' => 'resolved'])
            ->assertRedirect();

        $this->assertSame('resolved', $ticket->fresh()->status);
        $this->assertSame(2, $this->customer->notifications()->count());
    }

    public function test_account_settings_preferences_and_policy_pages_are_accessible(): void
    {
        $this->actingAs($this->customer, 'web')
            ->patch(route('account.preferences'), [
                'orders' => '1',
                'bookings' => '1',
                'events' => '0',
                'promotions' => '1',
                'channel_sms' => '0',
                'channel_push' => '1',
            ])
            ->assertRedirect();

        $prefs = $this->customer->fresh()->notification_preferences;
        $this->assertTrue($prefs['orders']);
        $this->assertFalse($prefs['events']);
        $this->assertTrue($prefs['promotions']);
        $this->assertFalse($prefs['channel_sms']);
        $this->assertTrue($prefs['channel_push']);

        $this->actingAs($this->customer, 'web')
            ->get(route('account.settings'))
            ->assertOk()
            ->assertSee(route('policies.privacy'), false)
            ->assertSee(route('policies.terms'), false)
            ->assertSee(route('policies.refund'), false);

        foreach (['policies.privacy', 'policies.terms', 'policies.refund'] as $policyRoute) {
            $this->get(route($policyRoute))->assertOk();
        }
    }
}
