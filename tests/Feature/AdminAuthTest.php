<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    private function createAdmin(array $overrides = [], string $role = 'Super Admin'): AdminUser
    {
        $admin = AdminUser::create(array_merge([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('SecretPass123'),
            'status' => 'active',
        ], $overrides));

        $admin->assignRole($role);

        return $admin;
    }

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $response = $this->get(route('admin.dashboard'));
        $response->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_login_with_valid_credentials_and_records_last_login(): void
    {
        $admin = $this->createAdmin();

        $response = $this->post(route('admin.login.submit'), [
            'email' => 'admin@example.com',
            'password' => 'SecretPass123',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');

        $admin->refresh();
        $this->assertNotNull($admin->last_login_at);
        $this->assertNotNull($admin->last_login_ip);
    }

    public function test_admin_cannot_login_with_invalid_credentials(): void
    {
        $this->createAdmin();

        $response = $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => 'admin@example.com',
            'password' => 'WrongPassword1',
        ]);

        $response->assertRedirect(route('admin.login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_inactive_admin_cannot_login(): void
    {
        $this->createAdmin(['status' => 'inactive']);

        $response = $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => 'admin@example.com',
            'password' => 'SecretPass123',
        ]);

        $response->assertRedirect(route('admin.login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_soft_deleted_admin_cannot_login(): void
    {
        $admin = $this->createAdmin();
        $admin->delete();

        $response = $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => 'admin@example.com',
            'password' => 'SecretPass123',
        ]);

        $response->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_customer_cannot_access_admin_routes_or_authenticate_via_admin_guard(): void
    {
        $customer = User::create([
            'name' => 'Customer User',
            'email' => 'customer@example.com',
            'password' => Hash::make('CustomerPass123'),
            'status' => 'active',
        ]);

        // Even if logged in on the web guard, admin routes stay protected
        $this->actingAs($customer, 'web')
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));

        // Attempting admin login with customer credentials fails
        $this->post(route('admin.login.submit'), [
            'email' => 'customer@example.com',
            'password' => 'CustomerPass123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('admin');
    }

    public function test_admin_can_logout(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.logout'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
    }

    public function test_login_throttling_blocks_excessive_attempts(): void
    {
        $this->createAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.login.submit'), [
                'email' => 'admin@example.com',
                'password' => 'WrongPassword1',
            ]);
        }

        $response = $this->post(route('admin.login.submit'), [
            'email' => 'admin@example.com',
            'password' => 'WrongPassword1',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
    }

    public function test_admin_password_reset_flow_works(): void
    {
        $this->createAdmin();

        $this->post(route('admin.password.email'), ['email' => 'admin@example.com'])
            ->assertSessionHas('success');
    }
}
