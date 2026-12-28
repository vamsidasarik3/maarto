<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Cart;
use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\IdentityVerificationRecord;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OtpCode;
use App\Models\Product;
use App\Models\Referral;
use App\Models\ReferralSetting;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Auth\OtpService;
use App\Services\Commerce\PricingService;
use App\Services\ReferralService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Batch01BRemediationTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;
    private Category $productCat;
    private Category $serviceCat;
    private Product $product;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingSeeder::class, PermissionSeeder::class, AdminUserSeeder::class]);
        $this->admin = AdminUser::firstOrFail();

        $this->productCat = Category::create(['name' => 'Appliances', 'slug' => 'appliances-b01b', 'type' => 'product', 'is_active' => true]);
        $this->serviceCat = Category::create(['name' => 'Repair', 'slug' => 'repair-b01b', 'type' => 'service', 'is_active' => true]);

        $this->product = Product::create([
            'category_id' => $this->productCat->id,
            'title' => 'Water Heater',
            'slug' => 'water-heater-b01b',
            'sku' => 'SKU-B01B-1',
            'price' => 1000.00,
            'tax_rate' => 18.00,
            'stock_qty' => 10,
            'is_active' => true,
        ]);

        $this->service = Service::create([
            'category_id' => $this->serviceCat->id,
            'title' => 'Geyser Service',
            'slug' => 'geyser-service-b01b',
            'starting_price' => 399.00,
            'duration_minutes' => 60,
            'is_active' => true,
        ]);
    }

    private function makeCustomer(string $email, string $phone): User
    {
        return User::create([
            'name' => 'Customer ' . substr($phone, -4),
            'email' => $email,
            'phone' => $phone,
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
        ]);
    }

    // ------------------------------------------------------------------
    // R005: Technician assignment & booking lifecycle
    // ------------------------------------------------------------------
    public function test_r005_technician_assignment_transitions_notifications_and_guards(): void
    {
        $customer = $this->makeCustomer('bk-r005@example.com', '+919100000005');
        $booking = ServiceBooking::create([
            'booking_number' => 'MRT-BK-R005',
            'user_id' => $customer->id,
            'service_id' => $this->service->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_slot' => '09:00-11:00',
            'total_amount' => 399.00,
            'status' => 'confirmed',
            'verification_pin' => '5678',
        ]);

        // Customer cannot access admin booking endpoint
        $this->actingAs($customer, 'web')
            ->patch(route('admin.bookings.status', $booking), ['status' => 'technician_assigned'])
            ->assertRedirect(route('admin.login'));

        // Missing technician name/phone rejected for technician_assigned
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.bookings.status', $booking), [
                'status' => 'technician_assigned',
                'technician_name' => '',
                'technician_phone' => '',
            ])->assertSessionHasErrors('technician_name');

        // Valid technician assignment updates status, timeline index, activity log & notification
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.bookings.status', $booking), [
                'status' => 'technician_assigned',
                'technician_name' => 'Ramesh Kumar',
                'technician_phone' => '+919888877777',
            ])->assertSessionHas('success');

        $booking->refresh();
        $this->assertSame('technician_assigned', $booking->status);
        $this->assertSame(2, $booking->timelineStageIndex());
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $customer->id]);

        // Invalid jump directly technician_assigned -> completed is rejected
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.bookings.status', $booking), ['status' => 'completed'])
            ->assertSessionHasErrors('status');

        // Valid PIN verification transitions technician_assigned -> in_progress
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.bookings.verify-pin', $booking), ['pin' => '5678'])
            ->assertSessionHas('success');
        $this->assertSame('in_progress', $booking->fresh()->status);
    }

    // ------------------------------------------------------------------
    // R006: OTP length consistency from config
    // ------------------------------------------------------------------
    public function test_r006_otp_generation_and_verification_use_configured_length(): void
    {
        config()->set('integrations.sms.provider', 'log');
        config()->set('services.sms.demo_otp_enabled', false);
        config()->set('integrations.sms.otp_length', 4);
        config()->set('integrations.sms.otp_expiry', 300);

        $otp = app(OtpService::class);
        $this->assertSame(4, $otp->otpLength());

        // Sending stores pending session and rejects wrong length (6 digits when 4 configured)
        $this->post(route('login.otp.send'), ['country_code' => '+91', 'phone' => '9876500004'])
            ->assertRedirect(route('login.otp'));

        $this->post(route('login.otp.verify'), ['code' => '123456'])
            ->assertSessionHasErrors('code');

        // 4-digit wrong code hits attempt counter cleanly without 6-digit validation failure
        $this->post(route('login.otp.verify'), ['code' => '0000'])
            ->assertSessionHasErrors('code');

        $record = DB::table('otp_codes')->where('phone', '+919876500004')->latest('id')->first();
        $this->assertSame(1, (int) $record->attempts);
    }

    // ------------------------------------------------------------------
    // R007 (Updated per Final Correction): Google OAuth removed;
    // Mobile OTP merges guest cart and attributes referral once.
    // ------------------------------------------------------------------
    public function test_r007_google_oauth_removed_and_otp_merges_guest_cart_and_attributes_referral(): void
    {
        // Google OAuth customer login/register routes are no longer registered
        $this->get('/auth/google')->assertNotFound();
        $this->get('/auth/google/callback')->assertNotFound();

        config()->set('services.sms.demo_otp_enabled', false);
        config()->set('integrations.sms.otp_length', 6);
        config()->set('integrations.sms.otp_expiry', 300);

        $referrer = $this->makeCustomer('ref-r007@example.com', '+919100000007');
        $refCode = $referrer->ensureReferralCode();

        // Add guest cart item + capture referral in session
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 2]);
        $this->withSession([ReferralService::SESSION_KEY => $refCode]);

        $this->post(route('login.otp.send'), [
            'country_code' => '+91',
            'phone' => '9876500007',
        ])->assertRedirect(route('login.otp'));

        $otp = OtpCode::where('phone', '+919876500007')->latest('id')->firstOrFail();
        $otp->update(['code_hash' => Hash::make('654321')]);

        // Failed OTP must NOT create user or merge cart
        $this->post(route('login.otp.verify'), ['phone' => '+919876500007', 'code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertNull(User::where('phone', '+919876500007')->first());
        $this->assertSame(1, Cart::whereNull('user_id')->firstOrFail()->items()->count());

        // Successful OTP creates user, merges guest cart, attributes referral once
        $this->post(route('login.otp.verify'), ['phone' => '+919876500007', 'code' => '654321'])
            ->assertRedirect(route('onboarding.show'));

        $created = User::where('phone', '+919876500007')->firstOrFail();
        $this->assertSame($referrer->id, $created->referred_by);
        $this->assertSame(1, Cart::where('user_id', $created->id)->firstOrFail()->items()->count());
        $this->assertSame(2, (int) Cart::where('user_id', $created->id)->firstOrFail()->items()->first()->quantity);
        $this->assertSame(1, Referral::where('referred_id', $created->id)->count());
    }

    // ------------------------------------------------------------------
    // R008: CartController::index passes $customer to PricingService
    // ------------------------------------------------------------------
    public function test_r008_cart_index_passes_customer_context_for_wallet_and_referral_consistency(): void
    {
        $referrer = $this->makeCustomer('ref-r008@example.com', '+919100000008');
        $customer = $this->makeCustomer('cart-r008@example.com', '+919100000018');

        WalletTransaction::createIdempotent('SEED-R008', 'credit', 'promo', [
            'user_id' => $customer->id,
            'amount' => 500.00,
            'description' => 'Wallet balance',
            'status' => 'completed',
        ]);

        Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => $customer->id,
            'code' => 'REF-R008',
            'status' => 'completed',
            'reward_amount' => 50,
            'credited_at' => now(),
        ]);

        $this->actingAs($customer, 'web');
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);
        $cart = Cart::where('user_id', $customer->id)->firstOrFail();
        $cart->update(['apply_wallet' => true, 'apply_referral' => true]);

        $pricing = app(PricingService::class)->calculate($cart, null, $customer);
        $this->assertEquals(500.0, $pricing['wallet_balance']);
        $this->assertEquals(500.0, $pricing['wallet_applied']);
        $this->assertGreaterThan(0.0, $pricing['referral_discount']);

        $this->get(route('cart.index'))
            ->assertStatus(200)
            ->assertSee('Water Heater');
    }

    // ------------------------------------------------------------------
    // R009: Review eligibility (delivered order / completed booking only)
    // ------------------------------------------------------------------
    public function test_r009_review_requires_delivered_order_or_completed_booking(): void
    {
        $buyer = $this->makeCustomer('buyer-r009@example.com', '+919100000009');
        $nonBuyer = $this->makeCustomer('nonbuyer-r009@example.com', '+919100000019');

        // Non-buyer rejected
        $this->actingAs($nonBuyer, 'web')
            ->post(route('reviews.store'), ['type' => 'product', 'id' => $this->product->id, 'rating' => 5, 'comment' => 'Fake!'])
            ->assertSessionHas('error');
        $this->assertSame(0, Review::count());

        // Pending order rejected
        $pendingOrder = Order::create([
            'order_number' => 'MRT-R009-PEND', 'user_id' => $buyer->id,
            'subtotal' => 1000, 'total_amount' => 1000, 'payable_amount' => 1000,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending',
        ]);
        OrderItem::create(['order_id' => $pendingOrder->id, 'product_id' => $this->product->id, 'product_title' => 'Water Heater', 'quantity' => 1, 'unit_price' => 1000, 'line_total' => 1000]);

        $this->actingAs($buyer, 'web')
            ->post(route('reviews.store'), ['type' => 'product', 'id' => $this->product->id, 'rating' => 5, 'comment' => 'Not delivered yet'])
            ->assertSessionHas('error');
        $this->assertSame(0, Review::count());

        // Delivered order accepted (pending moderation)
        $pendingOrder->update(['status' => 'delivered']);
        $this->actingAs($buyer, 'web')
            ->post(route('reviews.store'), ['type' => 'product', 'id' => $this->product->id, 'rating' => 5, 'comment' => 'Great heater!'])
            ->assertSessionHas('success');
        $this->assertSame(1, Review::where('user_id', $buyer->id)->count());

        // Duplicate review blocked
        $this->actingAs($buyer, 'web')
            ->post(route('reviews.store'), ['type' => 'product', 'id' => $this->product->id, 'rating' => 4, 'comment' => 'Second'])
            ->assertSessionHas('error');

        // Service: pending booking rejected, completed accepted
        $booking = ServiceBooking::create([
            'booking_number' => 'MRT-BK-R009', 'user_id' => $buyer->id, 'service_id' => $this->service->id,
            'scheduled_date' => now()->addDay()->toDateString(), 'scheduled_slot' => '09:00-11:00',
            'total_amount' => 399, 'status' => 'pending',
        ]);
        $this->actingAs($buyer, 'web')
            ->post(route('reviews.store'), ['type' => 'service', 'id' => $this->service->id, 'rating' => 5, 'comment' => 'Too early'])
            ->assertSessionHas('error');

        $booking->update(['status' => 'completed']);
        $this->actingAs($buyer, 'web')
            ->post(route('reviews.store'), ['type' => 'service', 'id' => $this->service->id, 'rating' => 5, 'comment' => 'Excellent service'])
            ->assertSessionHas('success');
        $this->assertSame(2, Review::count());
    }

    // ------------------------------------------------------------------
    // R010: DigiLocker callback state, session binding, replay & expiry
    // ------------------------------------------------------------------
    public function test_r010_digilocker_callback_enforces_state_user_expiry_and_replay_protection(): void
    {
        config()->set('integrations.surepass.mode', 'sandbox');
        config()->set('integrations.surepass.base_url', 'https://sandbox.surepass.app');
        config()->set('integrations.surepass.token', 'mock_sp_token');

        $user = $this->makeCustomer('dl-r010@example.com', '+919100000010');
        $other = $this->makeCustomer('dl-other@example.com', '+919100000020');

        Http::fake([
            'https://sandbox.surepass.app/api/v1/digilocker/status/dl_r010_1' => Http::response([
                'success' => true, 'data' => ['completed' => true],
            ], 200),
        ]);

        IdentityVerificationRecord::create([
            'user_id' => $user->id, 'provider' => 'surepass', 'environment' => 'sandbox',
            'verification_type' => 'digilocker', 'reference_id' => 'REF-DL-R010',
            'client_id' => 'dl_r010_1', 'status' => 'initiated',
        ]);

        $state = 'valid_state_token_r010_1234567890';
        $statePayload = [
            'state_hash' => hash('sha256', $state),
            'client_id' => 'dl_r010_1',
            'user_id' => $user->id,
            'expires_at' => now()->addMinutes(20)->toIso8601String(),
            'consumed' => false,
        ];

        // Missing state -> 403
        $this->getJson(route('surepass.digilocker.callback', ['client_id' => 'dl_r010_1']))
            ->assertStatus(403);

        // Unauthorized different user -> 403
        $this->actingAs($other, 'web')
            ->withSession(["surepass_digilocker_states.{$state}" => $statePayload])
            ->getJson(route('surepass.digilocker.callback', ['client_id' => 'dl_r010_1', 'state' => $state]))
            ->assertStatus(403);

        // Temporary provider timeout/error does NOT consume state -> customer can safely retry!
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://sandbox.surepass.app/api/v1/digilocker/status/dl_r010_1' => Http::sequence()
                ->push(['message' => 'Temporary outage'], 503)
                ->push(['success' => true, 'data' => ['completed' => true]], 200),
        ]);

        $this->actingAs($user, 'web')
            ->withSession(["surepass_digilocker_states.{$state}" => $statePayload])
            ->getJson(route('surepass.digilocker.callback', ['client_id' => 'dl_r010_1', 'state' => $state]))
            ->assertStatus(503);

        // Retry after temporary error succeeds and consumes state!
        $this->actingAs($user, 'web')
            ->getJson(route('surepass.digilocker.callback', ['client_id' => 'dl_r010_1', 'state' => $state]))
            ->assertStatus(200)
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertJsonPath('status', 'verified');

        // Replay with same consumed state -> 409 Conflict
        $this->actingAs($user, 'web')
            ->getJson(route('surepass.digilocker.callback', ['client_id' => 'dl_r010_1', 'state' => $state]))
            ->assertStatus(409);

        // Expired state -> 403
        $expiredState = 'expired_state_r010_1234567890';
        $this->actingAs($user, 'web')
            ->withSession(["surepass_digilocker_states.{$expiredState}" => array_merge($statePayload, [
                'state_hash' => hash('sha256', $expiredState),
                'expires_at' => now()->subMinute()->toIso8601String(),
                'consumed' => false,
            ])])
            ->getJson(route('surepass.digilocker.callback', ['client_id' => 'dl_r010_1', 'state' => $expiredState]))
            ->assertStatus(403);
    }

    // ------------------------------------------------------------------
    // R011: Admin order payment_status & ledger integrity
    // ------------------------------------------------------------------
    public function test_r011_admin_order_blocks_arbitrary_razorpay_and_wallet_payment_status_changes(): void
    {
        $customer = $this->makeCustomer('ord-r011@example.com', '+919100000011');

        $rzpOrder = Order::create([
            'order_number' => 'MRT-RZP-R011', 'user_id' => $customer->id,
            'subtotal' => 500, 'total_amount' => 500, 'payable_amount' => 500,
            'payment_method' => 'razorpay', 'payment_status' => 'pending', 'status' => 'pending',
        ]);

        // Manual flip pending -> paid on Razorpay order blocked!
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.orders.status', $rzpOrder), ['status' => 'confirmed', 'payment_status' => 'paid'])
            ->assertSessionHasErrors('payment_status');
        $this->assertSame('pending', $rzpOrder->fresh()->payment_status);

        // Fulfillment update keeping payment_status unchanged succeeds & writes activity log
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.orders.status', $rzpOrder), ['status' => 'cancelled', 'payment_status' => 'pending'])
            ->assertSessionHas('success');
        $this->assertSame('cancelled', $rzpOrder->fresh()->status);

        // COD pending -> paid allowed; paid -> pending regression blocked!
        $codOrder = Order::create([
            'order_number' => 'MRT-COD-R011', 'user_id' => $customer->id,
            'subtotal' => 300, 'total_amount' => 300, 'payable_amount' => 300,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'shipped',
        ]);
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.orders.status', $codOrder), ['status' => 'delivered', 'payment_status' => 'paid'])
            ->assertSessionHas('success');
        $this->assertSame('paid', $codOrder->fresh()->payment_status);

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.orders.status', $codOrder), ['status' => 'delivered', 'payment_status' => 'pending'])
            ->assertSessionHasErrors('payment_status');
        $this->assertSame('paid', $codOrder->fresh()->payment_status);
    }

    // ------------------------------------------------------------------
    // R012: /register redirects cleanly to unified OTP /login preserving ref
    // ------------------------------------------------------------------
    public function test_r012_register_redirects_to_login_preserving_referral_and_policy_links(): void
    {
        $this->get('/register?ref=MAARTO123')
            ->assertRedirect(route('login', ['ref' => 'MAARTO123']));

        $this->get('/privacy-policy')->assertStatus(200);
        $this->get('/terms')->assertStatus(200);
        $this->get('/refund-policy')->assertStatus(200);
    }
}
