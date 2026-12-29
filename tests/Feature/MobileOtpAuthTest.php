<?php

namespace Tests\Feature;

use App\Contracts\SmsGatewayInterface;
use App\Models\Cart;
use App\Models\Category;
use App\Models\OtpCode;
use App\Models\Product;
use App\Models\Referral;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MobileOtpAuthTest extends TestCase
{
    use RefreshDatabase;

    private string $capturedMessage = '';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.sms.otp_delivery_mode', 'sms');
        config()->set('services.sms.demo_otp_enabled', false);
        config()->set('integrations.sms.otp_length', 6);
        config()->set('integrations.sms.otp_expiry', 300);
        config()->set('integrations.sms.otp_resend_interval', 60);

        $this->app->bind(SmsGatewayInterface::class, function () {
            $test = $this;

            return new class($this->capturedMessage, $test) implements SmsGatewayInterface {
                public function __construct(private string &$captured, private \Tests\TestCase $test)
                {
                }

                public function send(string $phone, string $message): bool
                {
                    $this->captured = $message;

                    return $this->test->fakeSmsReturnValue();
                }
            };
        });
    }

    private function extractOtp(): string
    {
        preg_match('/(\d{6})/', $this->capturedMessage, $m);

        return $m[1] ?? '';
    }

    private function createActiveProduct(): Product
    {
        $cat = Category::create(['name' => 'Home Care', 'slug' => 'home-care-otp', 'type' => 'product', 'is_active' => true]);

        return Product::create([
            'category_id' => $cat->id,
            'title' => 'Floor Cleaner',
            'slug' => 'floor-cleaner-otp',
            'sku' => 'SKU-OTP-1',
            'price' => 250.00,
            'stock_qty' => 10,
            'is_active' => true,
        ]);
    }

    // Covers: (3) new mobile receives OTP, (4) new customer created only after OTP succeeds
    public function test_new_customer_can_register_via_mobile_otp_and_redirect_to_onboarding(): void
    {
        $this->post(route('login.otp.send'), [
            'phone' => '+91 98765 43210',
            'name' => 'Ravi Kumar',
        ])->assertRedirect(route('login.otp'));

        // Account must NOT exist before OTP verification
        $this->assertNull(User::where('phone', '+919876543210')->first());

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

    // Covers: (1) existing customer receives OTP, (2) existing customer verifies & logs in, (7) duplicate mobile prevented
    public function test_existing_customer_receives_otp_and_logs_in_without_duplicate_account(): void
    {
        $user = User::create([
            'name' => 'Existing Mobile',
            'email' => 'existing-mob@example.com',
            'phone' => '+919900011223',
            'phone_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'status' => 'active',
        ]);

        // Unified Mobile+OTP flow: entering an existing mobile sends OTP instead of rejecting with duplicate error
        $this->post(route('login.otp.send'), [
            'phone' => '+919900011223',
        ])->assertRedirect(route('login.otp'));

        $code = $this->extractOtp();
        $this->assertSame(6, strlen($code));

        $this->post(route('login.otp.verify'), [
            'phone' => '+919900011223',
            'code' => $code,
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame(1, User::where('phone', '+919900011223')->count());
    }

    // Covers: (5) invalid OTP does not create account, (6) expired OTP does not create account, (11) failed OTP does not merge cart
    public function test_invalid_expired_and_cooldown_otps_are_rejected_without_creating_account_or_merging_cart(): void
    {
        $product = $this->createActiveProduct();
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2]);

        $this->post(route('login.otp.send'), [
            'phone' => '+919811122233',
            'name' => 'Cooldown Test',
        ])->assertRedirect(route('login.otp'));

        // Cooldown blocks immediate resend
        $this->post(route('login.otp.resend'))
            ->assertSessionHasErrors('phone');

        // Invalid code increments attempts, does not create user or merge cart
        $this->post(route('login.otp.verify'), [
            'phone' => '+919811122233',
            'code' => '000000',
        ])->assertSessionHasErrors('code');
        $this->assertNull(User::where('phone', '+919811122233')->first());
        $this->assertSame(1, Cart::whereNull('user_id')->firstOrFail()->items()->count());

        // Expired OTP rejected, does not create user or merge cart
        OtpCode::query()->where('phone', '+919811122233')->update([
            'expires_at' => now()->subMinutes(1),
        ]);

        $code = $this->extractOtp();
        $this->post(route('login.otp.verify'), [
            'phone' => '+919811122233',
            'code' => $code,
        ])->assertSessionHasErrors('code');
        $this->assertNull(User::where('phone', '+919811122233')->first());
        $this->assertSame(1, Cart::whereNull('user_id')->firstOrFail()->items()->count());
        $this->assertGuest('web');
    }

    // Covers: (8) concurrent verification cannot create duplicate accounts
    public function test_concurrent_otp_verification_handles_unique_constraint_without_duplicate(): void
    {
        $this->post(route('login.otp.send'), [
            'phone' => '+919844455566',
        ])->assertRedirect(route('login.otp'));
        $code = $this->extractOtp();

        // Commit the concurrent winner row outside the inner SAVEPOINT before verify() runs
        \Illuminate\Support\Facades\DB::table('users')->insert([
            'name' => 'Winner Customer',
            'email' => null,
            'phone' => '+919844455566',
            'phone_verified_at' => now(),
            'auth_provider' => 'otp',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Simulate stale pre-insert snapshot on the first lookup only, then race on INSERT
        $staleUsed = false;
        User::addGlobalScope('simulate_race_snapshot', function ($builder) use (&$staleUsed) {
            if (! $staleUsed) {
                $staleUsed = true;
                $builder->whereRaw('1 = 0');
            }
        });

        $injected = false;
        User::creating(function (User $model) use (&$injected) {
            if (! $injected && $model->phone === '+919844455566') {
                $injected = true;
                throw new UniqueConstraintViolationException('sqlite', 'insert into users', [], new \RuntimeException('UNIQUE constraint failed'));
            }
        });

        try {
            $this->post(route('login.otp.verify'), [
                'phone' => '+919844455566',
                'code' => $code,
            ])->assertRedirect(route('onboarding.show'));
        } finally {
            User::clearBootedModels();
        }

        $this->assertSame(1, User::where('phone', '+919844455566')->count());
        $this->assertAuthenticatedAs(User::where('phone', '+919844455566')->firstOrFail(), 'web');
    }

    // Covers: (9) guest cart merges after OTP auth, (10) referral attribution happens once
    public function test_guest_cart_merges_and_referral_is_attributed_only_once_after_otp(): void
    {
        $product = $this->createActiveProduct();
        $referrer = User::create([
            'name' => 'Referrer',
            'phone' => '+919800000001',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);
        $refCode = $referrer->ensureReferralCode();

        // Add guest cart item and visit /login?ref=...
        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 3]);
        $this->get(route('login', ['ref' => $refCode]))->assertOk();

        $this->post(route('login.otp.send'), ['phone' => '+919855566677'])->assertRedirect(route('login.otp'));
        $code = $this->extractOtp();

        $this->post(route('login.otp.verify'), [
            'phone' => '+919855566677',
            'code' => $code,
        ])->assertRedirect(route('onboarding.show'));

        $newUser = User::where('phone', '+919855566677')->firstOrFail();
        $this->assertSame($referrer->id, $newUser->referred_by);
        $this->assertSame(1, Referral::where('referred_id', $newUser->id)->count());
        $this->assertSame(3, (int) Cart::where('user_id', $newUser->id)->firstOrFail()->items()->first()->quantity);

        // Logging in again with another referral code in session must NOT re-attribute referral
        $otherReferrer = User::create([
            'name' => 'Other Referrer',
            'phone' => '+919800000002',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);
        $otherCode = $otherReferrer->ensureReferralCode();
        $this->post(route('logout'));
        $this->travel(65)->seconds();

        $this->withSession([ReferralService::SESSION_KEY => $otherCode])
            ->post(route('login.otp.send'), ['phone' => '+919855566677'])
            ->assertRedirect(route('login.otp'));
        $secondCode = $this->extractOtp();

        $this->post(route('login.otp.verify'), [
            'phone' => '+919855566677',
            'code' => $secondCode,
        ]);

        $newUser->refresh();
        $this->assertSame($referrer->id, $newUser->referred_by);
        $this->assertSame(1, Referral::where('referred_id', $newUser->id)->count());
    }

    // Covers: (12) /register redirects to /login, (13) Google OAuth customer login/register is unavailable
    public function test_register_redirects_to_login_and_google_oauth_is_unavailable(): void
    {
        $this->get('/register')->assertRedirect(route('login'));
        $this->get('/register?ref=TESTCODE')->assertRedirect(route('login', ['ref' => 'TESTCODE']));

        $this->assertFalse(Route::has('auth.google'));
        $this->assertFalse(Route::has('auth.google.callback'));
        $this->get('/auth/google')->assertNotFound();
        $this->get('/auth/google/callback')->assertNotFound();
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

    public function test_otp_resend_rate_limiting_failed_delivery_and_stray_sms_http_block(): void
    {
        // 1. Stray real HTTP request to SMS provider is blocked by global safeguard
        $blocked = false;
        try {
            \Illuminate\Support\Facades\Http::get('https://www.smslogin.co/api/send.php');
        } catch (\RuntimeException $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Expected stray outbound SMS HTTP request to be blocked in PHPUnit.');

        // 2. Resend after cooldown succeeds via fake gateway
        $this->post(route('login.otp.send'), ['phone' => '+919833344455'])
            ->assertRedirect(route('login.otp'));
        $firstOtp = $this->extractOtp();

        $this->travel(65)->seconds();
        $this->post(route('login.otp.resend'))
            ->assertRedirect(route('login.otp'));
        $secondOtp = $this->extractOtp();
        $this->assertSame(6, strlen($secondOtp));
        $this->assertNotEmpty($firstOtp);

        // 3. Failed gateway return (false) MUST show failure message and invalidate the unsent OTP
        $this->fakeSmsResult = false;
        $this->travel(65)->seconds();
        $this->post(route('login.otp.resend'))
            ->assertSessionHasErrors(['phone' => 'Unable to send OTP. Please try again.']);
        $latestFailedOtp = OtpCode::where('phone', '+919833344455')->latest('id')->firstOrFail();
        $this->assertNotNull($latestFailedOtp->verified_at);
        $this->fakeSmsResult = true;

        // 4. Per-phone rate limit (SEND_PHONE_LIMIT = 5 within 15 minutes) blocks 6th request
        $this->travel(65)->seconds();
        $this->post(route('login.otp.resend'))->assertRedirect(route('login.otp'));
        $this->travel(65)->seconds();
        $this->post(route('login.otp.resend'))->assertRedirect(route('login.otp'));
        $this->travel(65)->seconds();
        $this->post(route('login.otp.resend'))->assertSessionHasErrors('phone');
    }

    public function test_sms_success_invalid_credentials_provider_error_and_timeout_messages(): void
    {
        $this->app->bind(\App\Contracts\SmsGatewayInterface::class, \App\Services\Integrations\SMS\SmsService::class);
        config()->set('integrations.sms.provider', 'smslogin');
        config()->set('integrations.sms.smslogin', [
            'base_url' => 'https://www.smslogin.co/api/send.php',
            'username' => 'TESTUSER',
            'api_key' => 'test_api_key',
            'sender' => 'MAARTO',
            'route' => '1',
            'template_id' => '1707177642432683408',
            'pe_id' => '1701177581478050787',
        ]);

        // Queue all 4 sequential responses for the same SMS endpoint
        \Illuminate\Support\Facades\Http::fakeSequence('https://www.smslogin.co/*')
            ->push(['status' => 'success', 'message_id' => 'msg_ok_1'], 200)
            ->push(['error' => 'Invalid API key'], 401)
            ->push(['status' => 'error', 'message' => 'Invalid template ID'], 200)
            ->pushFailedConnection('cURL error 28: timed out');

        // 1. Successful SMS API response -> exact success message
        $this->post(route('login.otp.send'), ['phone' => '+919844400001'])
            ->assertRedirect(route('login.otp'))
            ->assertSessionHas('success', 'OTP sent successfully. Please check your mobile.');

        // 2. Invalid credentials (401) -> failure message, OTP invalidated
        $this->post(route('login.otp.send'), ['phone' => '+919844400002'])
            ->assertSessionHasErrors(['phone' => 'Unable to send OTP. Please try again.']);
        $this->assertNotNull(OtpCode::where('phone', '+919844400002')->latest('id')->value('verified_at'));

        // 3. Provider error response (200 with error body) -> failure message, OTP invalidated
        $this->post(route('login.otp.send'), ['phone' => '+919844400003'])
            ->assertSessionHasErrors(['phone' => 'Unable to send OTP. Please try again.']);
        $this->assertNotNull(OtpCode::where('phone', '+919844400003')->latest('id')->value('verified_at'));

        // 4. Provider timeout (ConnectionException) -> failure message, OTP invalidated
        $this->post(route('login.otp.send'), ['phone' => '+919844400004'])
            ->assertSessionHasErrors(['phone' => 'Unable to send OTP. Please try again.']);
        $this->assertNotNull(OtpCode::where('phone', '+919844400004')->latest('id')->value('verified_at'));
    }
}
