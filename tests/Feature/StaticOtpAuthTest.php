<?php

namespace Tests\Feature;

use App\Contracts\SmsGatewayInterface;
use App\Models\AdminUser;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Auth\OtpService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaticOtpAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        Config::set('services.sms.otp_delivery_mode', 'static');
        Config::set('services.sms.static_otp', '1234');
        Config::set('services.sms.demo_otp_enabled', false);
    }

    public function test_static_mode_does_not_call_sms_gateway_and_shows_testing_notice(): void
    {
        $spy = new class implements SmsGatewayInterface {
            public int $calls = 0;

            public function send(string $phone, string $message): bool
            {
                $this->calls++;
                return true;
            }
        };
        $this->app->instance(SmsGatewayInterface::class, $spy);

        $this->post(route('login.otp.send'), [
            'country_code' => '+91',
            'phone' => '9876543210',
        ])->assertRedirect(route('login.otp'));

        $this->assertSame(0, $spy->calls, 'SMS gateway must not be called in static OTP mode.');
        $this->assertDatabaseMissing('users', ['phone' => '+919876543210']);

        $this->get(route('login.otp'))
            ->assertOk()
            ->assertSee('Testing Mode Active')
            ->assertSee('1234');
    }

    public function test_existing_customer_logs_in_with_static_otp(): void
    {
        $existing = User::create([
            'name' => 'Existing User',
            'phone' => '+919876500001',
            'phone_verified_at' => now(),
            'status' => 'active',
            'onboarding_completed_at' => now(),
        ]);

        $this->post(route('login.otp.send'), [
            'country_code' => '+91',
            'phone' => '9876500001',
        ])->assertRedirect(route('login.otp'));

        $this->post(route('login.otp.verify'), [
            'phone' => '+919876500001',
            'code' => '1234',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($existing, 'web');
    }

    public function test_new_customer_created_only_after_static_otp_verification(): void
    {
        $this->post(route('login.otp.send'), [
            'country_code' => '+91',
            'phone' => '9876500002',
        ])->assertRedirect(route('login.otp'));

        $this->assertDatabaseMissing('users', ['phone' => '+919876500002']);

        $this->post(route('login.otp.verify'), [
            'phone' => '+919876500002',
            'code' => '1234',
        ])->assertRedirect(route('onboarding.show'));

        $this->assertDatabaseHas('users', ['phone' => '+919876500002', 'auth_provider' => 'otp']);
    }

    public function test_incorrect_expired_and_max_attempts_otp_are_rejected(): void
    {
        $this->post(route('login.otp.send'), [
            'country_code' => '+91',
            'phone' => '9876500003',
        ]);

        // Incorrect code rejected
        $this->post(route('login.otp.verify'), [
            'phone' => '+919876500003',
            'code' => '9999',
        ])->assertSessionHasErrors('code');

        // Exceed max attempts rejected
        $otp = OtpCode::where('phone', '+919876500003')->latest('id')->firstOrFail();
        $otp->update(['attempts' => $otp->max_attempts]);
        $this->post(route('login.otp.verify'), [
            'phone' => '+919876500003',
            'code' => '1234',
        ])->assertSessionHasErrors('code');

        // Expired OTP rejected
        $otp->update(['attempts' => 0, 'expires_at' => now()->subMinute()]);
        $this->post(route('login.otp.verify'), [
            'phone' => '+919876500003',
            'code' => '1234',
        ])->assertSessionHasErrors('code');
    }

    public function test_static_otp_is_strictly_disabled_in_production_and_sms_mode_calls_gateway(): void
    {
        $this->app['env'] = 'production';
        $service = app(OtpService::class);
        $this->assertFalse($service->isStaticOtpActive());
        $this->assertFalse($service->isDemoOtpActive());
        $this->app['env'] = 'testing';

        Config::set('services.sms.otp_delivery_mode', 'sms');
        $spy = new class implements SmsGatewayInterface {
            public int $calls = 0;

            public function send(string $phone, string $message): bool
            {
                $this->calls++;
                return true;
            }
        };
        $this->app->instance(SmsGatewayInterface::class, $spy);

        $this->post(route('login.otp.send'), [
            'country_code' => '+91',
            'phone' => '9876500004',
        ])->assertRedirect(route('login.otp'));

        $this->assertSame(1, $spy->calls, 'SMS gateway must be called when OTP_DELIVERY_MODE=sms.');
    }

    public function test_register_redirects_to_login_and_admin_login_unaffected(): void
    {
        $this->get('/register')->assertRedirect(route('login'));

        $admin = AdminUser::create([
            'name' => 'Admin Test',
            'email' => 'admin-static-otp@maarto.local',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);
        $admin->assignRole('Super Admin');

        $this->post(route('admin.login.submit'), [
            'email' => 'admin-static-otp@maarto.local',
            'password' => 'AdminPass123!',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
    }
}
