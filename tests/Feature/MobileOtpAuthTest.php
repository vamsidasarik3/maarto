<?php

namespace Tests\Feature;

use App\Contracts\SmsGatewayInterface;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Auth\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileOtpAuthTest extends TestCase
{
    use RefreshDatabase;

    private string $capturedMessage = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(SmsGatewayInterface::class, function () {
            return new class($this->capturedMessage) implements SmsGatewayInterface {
                public function __construct(private string &$captured)
                {
                }

                public function send(string $phone, string $message): bool
                {
                    $this->captured = $message;

                    return true;
                }
            };
        });
    }

    private function extractOtp(): string
    {
        preg_match('/(\d{6})/', $this->capturedMessage, $m);

        return $m[1] ?? '';
    }

    public function test_new_customer_can_register_via_mobile_otp_and_redirect_to_onboarding(): void
    {
        $this->post(route('login.otp.send'), [
            'phone' => '+91 98765 43210',
            'name' => 'Ravi Kumar',
            'mode' => 'register',
        ])->assertRedirect(route('login.otp'));

        $code = $this->extractOtp();
        $this->assertSame(6, strlen($code));

        $this->post(route('login.otp.verify'), [
            'phone' => '+919876543210',
            'code' => $code,
            'name' => 'Ravi Kumar',
        ])->assertRedirect(route('onboarding.show'));

        $user = User::where('phone', '+919876543210')->firstOrFail();
        $this->assertNotNull($user->phone_verified_at);
        $this->assertSame('otp', $user->auth_provider);
        $this->assertAuthenticatedAs($user, 'web');

        // OTP cannot be reused
        $this->post(route('logout'));
        $this->post(route('login.otp.verify'), [
            'phone' => '+919876543210',
            'code' => $code,
        ])->assertSessionHasErrors('code');
        $this->assertGuest('web');
    }

    public function test_existing_customer_can_login_via_otp_and_duplicate_register_is_blocked(): void
    {
        $user = User::create([
            'name' => 'Existing Mobile',
            'email' => 'existing-mob@example.com',
            'phone' => '+919900011223',
            'phone_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'status' => 'active',
        ]);

        // Duplicate register blocked
        $this->post(route('login.otp.send'), [
            'phone' => '+919900011223',
            'name' => 'Dup',
            'mode' => 'register',
        ])->assertSessionHasErrors('phone');

        // Login flow works
        $this->post(route('login.otp.send'), [
            'phone' => '+919900011223',
            'mode' => 'login',
        ])->assertRedirect(route('login.otp'));

        $code = $this->extractOtp();

        $this->post(route('login.otp.verify'), [
            'phone' => '+919900011223',
            'code' => $code,
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_invalid_expired_and_cooldown_otps_are_rejected(): void
    {
        $this->post(route('login.otp.send'), [
            'phone' => '+919811122233',
            'name' => 'Cooldown Test',
        ])->assertRedirect(route('login.otp'));

        // Cooldown blocks immediate resend
        $this->post(route('login.otp.resend'))
            ->assertSessionHasErrors('phone');

        // Invalid code increments attempts
        $this->post(route('login.otp.verify'), [
            'phone' => '+919811122233',
            'code' => '000000',
        ])->assertSessionHasErrors('code');

        // Expired OTP rejected
        OtpCode::query()->where('phone', '+919811122233')->update([
            'expires_at' => now()->subMinutes(1),
        ]);

        $code = $this->extractOtp();
        $this->post(route('login.otp.verify'), [
            'phone' => '+919811122233',
            'code' => $code,
        ])->assertSessionHasErrors('code');
    }

    public function test_suspended_mobile_customer_cannot_request_otp(): void
    {
        User::create([
            'name' => 'Suspended Mobile',
            'email' => 'susp-mob@example.com',
            'phone' => '+919822233344',
            'status' => 'suspended',
        ]);

        $this->post(route('login.otp.send'), [
            'phone' => '+919822233344',
        ])->assertSessionHasErrors('phone');
    }
}
