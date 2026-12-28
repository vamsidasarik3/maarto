<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CustomerAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_legacy_register_login_and_password_reset_routes_are_removed(): void
    {
        // GET /register redirects to /login (preserving ?ref=)
        $this->get('/register')->assertRedirect(route('login'));
        $this->get('/register?ref=REF123')->assertRedirect(route('login', ['ref' => 'REF123']));

        // POST /register and POST /login must NOT create accounts or authenticate via password
        $this->assertFalse(Route::has('register.submit'));
        $this->assertFalse(Route::has('login.submit'));
        $this->assertFalse(Route::has('password.request'));
        $this->assertFalse(Route::has('password.email'));
        $this->assertFalse(Route::has('password.reset'));
        $this->assertFalse(Route::has('password.update'));
        $this->assertFalse(Route::has('profile.password'));

        $this->post('/register', [
            'name' => 'Jane Customer',
            'email' => 'jane@example.com',
            'phone' => '+919876543210',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
            'terms' => '1',
        ])->assertStatus(405);
        $this->assertDatabaseMissing('users', ['email' => 'jane@example.com']);

        User::create([
            'name' => 'Legacy Customer',
            'email' => 'legacy@example.com',
            'phone' => '+919876543211',
            'password' => Hash::make('SecurePass123'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->post('/login', [
            'email' => 'legacy@example.com',
            'password' => 'SecurePass123',
        ])->assertStatus(405);
        $this->assertGuest('web');

        $this->get('/forgot-password')->assertNotFound();
        $this->post('/forgot-password', ['email' => 'legacy@example.com'])->assertNotFound();
        $this->get('/reset-password/fake-token')->assertNotFound();
        $this->post('/reset-password', ['email' => 'legacy@example.com'])->assertNotFound();
    }

    public function test_login_always_renders_mobile_otp_even_with_mode_email(): void
    {
        foreach (['/login', '/login?mode=email', '/login/otp'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('Sign In to Maarto')
                ->assertSee('name="phone"', false)
                ->assertDontSee('Sign in with Email')
                ->assertDontSee('Sign In with Email')
                ->assertDontSee('Forgot password')
                ->assertDontSee('Create Account')
                ->assertDontSee('Continue with Google')
                ->assertDontSee('type="password"', false);
        }
    }

    public function test_customer_email_verification_protects_dashboard(): void
    {
        $user = User::create([
            'name' => 'Unverified Customer',
            'email' => 'unverified@example.com',
            'status' => 'active',
        ]);

        // Unverified customer redirected from dashboard
        $this->actingAs($user, 'web')
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->actingAs($user, 'web')
            ->get($verificationUrl)
            ->assertRedirect(route('dashboard'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $this->actingAs($user->fresh(), 'web')
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Unverified Customer');
    }

    public function test_google_oauth_customer_auth_routes_are_unavailable(): void
    {
        $this->assertFalse(Route::has('auth.google'));
        $this->assertFalse(Route::has('auth.google.callback'));
        $this->get('/auth/google')->assertNotFound();
        $this->get('/auth/google/callback')->assertNotFound();

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Continue with Google')
            ->assertDontSee('auth/google')
            ->assertDontSee('Create Account');
    }

    public function test_customer_profile_update_and_email_change_triggers_reverification(): void
    {
        Notification::fake();

        $user = User::create([
            'name' => 'Profile Customer',
            'email' => 'profile@example.com',
            'phone' => '+91 90000 00000',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        // Email change triggers re-verification
        $this->actingAs($user, 'web')
            ->put(route('profile.update'), [
                'name' => 'Profile Updated',
                'email' => 'newprofile@example.com',
                'phone' => '+91 91111 11111',
            ])
            ->assertRedirect(route('verification.notice'));

        $user->refresh();
        $this->assertSame('Profile Updated', $user->name);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_admin_authentication_remains_separate_and_isolated(): void
    {
        $admin = AdminUser::create([
            'name' => 'Admin Only',
            'email' => 'adminonly@example.com',
            'password' => Hash::make('AdminPass123'),
            'status' => 'active',
        ]);
        $admin->assignRole('Super Admin');

        // Customer password login endpoint is unavailable
        $this->post('/login', [
            'email' => 'adminonly@example.com',
            'password' => 'AdminPass123',
        ])->assertStatus(405);
        $this->assertGuest('web');

        // Acting as admin on admin guard does not grant customer dashboard access
        $this->actingAs($admin, 'admin')
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        // Admin login still works on admin guard (clear customer url.intended from check above)
        auth('admin')->logout();
        session()->forget('url.intended');
        $this->post(route('admin.login.submit'), [
            'email' => 'adminonly@example.com',
            'password' => 'AdminPass123',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }
}
