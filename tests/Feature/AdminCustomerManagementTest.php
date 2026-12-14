<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminCustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        $this->superAdmin = AdminUser::create([
            'name' => 'Root Super Admin',
            'email' => 'super@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $this->superAdmin->assignRole('Super Admin');
    }

    public function test_super_admin_can_create_edit_view_status_and_soft_delete_customer(): void
    {
        Notification::fake();

        // Create (must NOT auto-verify email)
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.customers.store'), [
                'name' => 'Test Customer',
                'email' => 'cust@example.com',
                'phone' => '+91 99887 76655',
                'password' => 'CustPass123',
                'password_confirmation' => 'CustPass123',
                'status' => 'active',
            ])
            ->assertRedirect(route('admin.customers.index'));

        $customer = User::where('email', 'cust@example.com')->firstOrFail();
        $this->assertNull($customer->email_verified_at);
        $this->assertSame('active', $customer->status);

        // View
        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.customers.show', $customer))
            ->assertOk()
            ->assertSee('Test Customer');

        // Edit (email change resets verification)
        $customer->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($this->superAdmin, 'admin')
            ->put(route('admin.customers.update', $customer), [
                'name' => 'Updated Customer',
                'email' => 'updated-cust@example.com',
                'phone' => '+91 99887 76644',
                'status' => 'active',
            ])
            ->assertRedirect(route('admin.customers.index'));

        $customer->refresh();
        $this->assertSame('Updated Customer', $customer->name);
        $this->assertNull($customer->email_verified_at);

        // Status: suspend -> inactive -> active
        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.customers.status', $customer), ['status' => 'suspended'])
            ->assertRedirect();
        $this->assertSame('suspended', $customer->fresh()->status);

        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.customers.status', $customer), ['status' => 'inactive'])
            ->assertRedirect();
        $this->assertSame('inactive', $customer->fresh()->status);

        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.customers.status', $customer), ['status' => 'active'])
            ->assertRedirect();
        $this->assertSame('active', $customer->fresh()->status);

        // Reset password
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.customers.reset-password', $customer), [
                'password' => 'ResetCustPass456',
                'password_confirmation' => 'ResetCustPass456',
            ])
            ->assertRedirect();
        $this->assertTrue(Hash::check('ResetCustPass456', $customer->fresh()->password));

        // Soft delete
        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.customers.destroy', $customer))
            ->assertRedirect(route('admin.customers.index'));
        $this->assertSoftDeleted('users', ['id' => $customer->id]);

        // Activity log entries recorded
        $this->assertDatabaseHas('activity_log', ['log_name' => 'customers', 'event' => 'created']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'customers', 'event' => 'updated']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'customers', 'event' => 'suspended']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'customers', 'event' => 'deactivated']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'customers', 'event' => 'activated']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'customers', 'event' => 'password_reset']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'customers', 'event' => 'deleted']);
    }

    public function test_suspended_customer_cannot_login_or_keep_authenticated_session(): void
    {
        $customer = User::create([
            'name' => 'Active Customer',
            'email' => 'active-cust@example.com',
            'password' => Hash::make('CustPass123'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        // Admin suspends customer
        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.customers.status', $customer), ['status' => 'suspended'])
            ->assertRedirect();

        // Customer login rejected
        $this->post(route('login.submit'), [
            'email' => 'active-cust@example.com',
            'password' => 'CustPass123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest('web');

        // Even an already-logged-in session is rejected on next request
        $this->actingAs($customer->fresh(), 'web')
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_customer_listing_search_and_filters_work(): void
    {
        User::create([
            'name' => 'Google Verified',
            'email' => 'gv@example.com',
            'auth_provider' => 'google',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        User::create([
            'name' => 'Email Suspended',
            'email' => 'es@example.com',
            'auth_provider' => 'email',
            'status' => 'suspended',
        ]);

        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.customers.index', [
                'auth_provider' => 'google',
                'verified' => 'yes',
                'status' => 'active',
            ]))
            ->assertOk()
            ->assertSee('Google Verified')
            ->assertDontSee('Email Suspended');
    }

    public function test_ordinary_admin_without_customer_permissions_is_forbidden(): void
    {
        $manager = AdminUser::create([
            'name' => 'No Customer Perms',
            'email' => 'nocust@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $manager->assignRole('Manager');

        $this->actingAs($manager, 'admin')
            ->get(route('admin.customers.index'))
            ->assertForbidden();

        $this->actingAs($manager, 'admin')
            ->get(route('admin.customers.create'))
            ->assertForbidden();
    }

    public function test_dashboard_includes_accurate_customer_counts(): void
    {
        User::create(['name' => 'C1', 'email' => 'c1@example.com', 'status' => 'active', 'auth_provider' => 'google', 'email_verified_at' => now()]);
        User::create(['name' => 'C2', 'email' => 'c2@example.com', 'status' => 'inactive', 'auth_provider' => 'email']);
        User::create(['name' => 'C3', 'email' => 'c3@example.com', 'status' => 'suspended', 'auth_provider' => 'email']);

        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', function (array $stats) {
                return $stats['total_customers'] === 3
                    && $stats['active_customers'] === 1
                    && $stats['inactive_customers'] === 1
                    && $stats['suspended_customers'] === 1
                    && $stats['verified_customers'] === 1
                    && $stats['google_customers'] === 1;
            });
    }
}
