<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class CustomerAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'https://example.test/auth/google/callback',
        ]);
    }

    private function mockGoogleUser(
        string $id = 'google-123',
        string $email = 'guser@example.com',
        string $name = 'Google Customer',
        bool $emailVerified = true,
        string $avatar = 'https://example.test/avatar.png'
    ): void {
        $socialiteUser = Mockery::mock(SocialiteUser::class);
        $socialiteUser->shouldReceive('getId')->andReturn($id);
        $socialiteUser->shouldReceive('getEmail')->andReturn($email);
        $socialiteUser->shouldReceive('getName')->andReturn($name);
        $socialiteUser->shouldReceive('getAvatar')->andReturn($avatar);
        $socialiteUser->shouldReceive('getRaw')->andReturn([
            'sub' => $id,
            'email' => $email,
            'email_verified' => $emailVerified,
            'name' => $name,
            'picture' => $avatar,
        ]);

        $provider = Mockery::mock('Laravel\Socialite\Contracts\Provider');
        $provider->shouldReceive('scopes')->andReturnSelf();
        $provider->shouldReceive('with')->andReturnSelf();
        $provider->shouldReceive('redirect')->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));
        $provider->shouldReceive('user')->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_customer_can_register_and_receives_verification_email(): void
    {
        Notification::fake();

        $response = $this->post(route('register.submit'), [
            'name' => 'Jane Customer',
            'email' => 'jane@example.com',
            'phone' => '+91 98765 43210',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
            'terms' => '1',
        ]);

        $response->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertSame('active', $user->status);
        $this->assertSame('email', $user->auth_provider);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check('SecurePass123', $user->password));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertGuest('admin');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_duplicate_email_and_missing_terms_are_rejected(): void
    {
        User::create([
            'name' => 'Existing User',
            'email' => 'existing@example.com',
            'password' => Hash::make('SecurePass123'),
            'status' => 'active',
        ]);

        $this->post(route('register.submit'), [
            'name' => 'Duplicate',
            'email' => 'existing@example.com',
            'phone' => '+91 98765 43210',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ])->assertSessionHasErrors(['email', 'terms']);
    }

    public function test_customer_can_login_logout_and_invalid_login_fails(): void
    {
        $user = User::create([
            'name' => 'Login Customer',
            'email' => 'login@example.com',
            'password' => Hash::make('SecurePass123'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        // Invalid password
        $this->post(route('login.submit'), [
            'email' => 'login@example.com',
            'password' => 'WrongPass1',
        ])->assertSessionHasErrors('email');
        $this->assertGuest('web');

        // Valid login
        $this->post(route('login.submit'), [
            'email' => 'login@example.com',
            'password' => 'SecurePass123',
            'remember' => '1',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->fresh()->last_login_at);

        // Logout
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_suspended_customer_cannot_login(): void
    {
        User::create([
            'name' => 'Suspended Customer',
            'email' => 'suspended@example.com',
            'password' => Hash::make('SecurePass123'),
            'status' => 'inactive',
            'email_verified_at' => now(),
        ]);

        $this->post(route('login.submit'), [
            'email' => 'suspended@example.com',
            'password' => 'SecurePass123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_customer_forgot_password_and_reset_flow(): void
    {
        $user = User::create([
            'name' => 'Reset Customer',
            'email' => 'reset@example.com',
            'password' => Hash::make('OldPass123'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        // Generic response prevents email enumeration
        $this->post(route('password.email'), ['email' => 'nonexistent@example.com'])
            ->assertSessionHas('success');

        $token = Password::broker('users')->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'reset@example.com',
            'password' => 'NewPass456',
            'password_confirmation' => 'NewPass456',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewPass456', $user->fresh()->password));
    }

    public function test_customer_email_verification_protects_dashboard(): void
    {
        $user = User::create([
            'name' => 'Unverified Customer',
            'email' => 'unverified@example.com',
            'password' => Hash::make('SecurePass123'),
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

    public function test_google_oauth_redirect(): void
    {
        $this->mockGoogleUser();

        $this->get(route('auth.google'))
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_new_google_customer_registration_marks_verified(): void
    {
        $this->mockGoogleUser('gid-new-1', 'newgoogle@example.com', 'New Google User', true);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('dashboard'));

        $user = User::where('email', 'newgoogle@example.com')->firstOrFail();
        $this->assertSame('gid-new-1', $user->google_id);
        $this->assertSame('google', $user->auth_provider);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_existing_google_user_can_login(): void
    {
        $user = User::create([
            'name' => 'Returning Google',
            'email' => 'returning@example.com',
            'google_id' => 'gid-return',
            'auth_provider' => 'google',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->mockGoogleUser('gid-return', 'returning@example.com', 'Returning Google', true);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_existing_verified_email_account_links_safely_with_google(): void
    {
        $user = User::create([
            'name' => 'Email First',
            'email' => 'linkme@example.com',
            'password' => Hash::make('SecurePass123'),
            'auth_provider' => 'email',
            'status' => 'active',
        ]);

        $this->mockGoogleUser('gid-link-1', 'linkme@example.com', 'Email First', true);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertSame('gid-link-1', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_unverified_google_email_is_not_silently_linked(): void
    {
        User::create([
            'name' => 'Email Owner',
            'email' => 'owner@example.com',
            'password' => Hash::make('SecurePass123'),
            'auth_provider' => 'email',
            'status' => 'active',
        ]);

        $this->mockGoogleUser('gid-unverified', 'owner@example.com', 'Email Owner', false);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_customer_profile_update_and_email_change_triggers_reverification(): void
    {
        Notification::fake();

        $user = User::create([
            'name' => 'Profile Customer',
            'email' => 'profile@example.com',
            'phone' => '+91 90000 00000',
            'password' => Hash::make('SecurePass123'),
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

    public function test_admin_cannot_authenticate_as_customer_and_customer_cannot_access_admin(): void
    {
        $admin = AdminUser::create([
            'name' => 'Admin Only',
            'email' => 'adminonly@example.com',
            'password' => Hash::make('AdminPass123'),
            'status' => 'active',
        ]);
        $admin->assignRole('Super Admin');

        // Admin credentials fail on customer login
        $this->post(route('login.submit'), [
            'email' => 'adminonly@example.com',
            'password' => 'AdminPass123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest('web');

        // Acting as admin on admin guard does not grant customer dashboard access
        $this->actingAs($admin, 'admin')
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }
}
