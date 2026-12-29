<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\OtpCode;
use App\Models\Product;
use App\Models\Referral;
use App\Models\ReferralCommission;
use App\Models\ReferralCommissionRule;
use App\Models\ReferralRelationship;
use App\Models\ReferralSetting;
use App\Models\ReferralTree;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Commerce\PricingService;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReferralProgrammeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferralSetting::current();
        ReferralCommissionRule::seedDefaults();
    }

    private function registerCustomer(string $name, string $email, string $phone, ?string $refCode = null): User
    {
        static $ipOctet = 10;
        $ip = '10.0.0.' . ($ipOctet++);
        if ($ipOctet > 240) {
            $ipOctet = 10;
        }

        config()->set('services.sms.demo_otp_enabled', false);
        config()->set('integrations.sms.otp_length', 6);

        auth('web')->logout();
        $client = $this->withServerVariables(['REMOTE_ADDR' => $ip]);

        if ($refCode !== null) {
            $client->get(route('login', ['ref' => $refCode]))->assertOk();
        }

        $client->post(route('login.otp.send'), [
            'phone' => $phone,
            'name' => $name,
        ])->assertRedirect(route('login.otp'));

        $otp = OtpCode::where('phone', $phone)->latest('id')->firstOrFail();
        $otp->update(['code_hash' => Hash::make('654321')]);

        $client->post(route('login.otp.verify'), [
            'phone' => $phone,
            'code' => '654321',
        ])->assertRedirect(route('onboarding.show'));

        $user = User::where('phone', $phone)->firstOrFail();
        $user->forceFill(['email' => $email])->save();

        return $user->fresh();
    }

    public function test_1_2_3_multilevel_referral_tree_and_commissions_a_b_e_k(): void
    {
        $a = $this->registerCustomer('Customer A', 'a@example.com', '+919800000001');
        $b = $this->registerCustomer('Customer B', 'b@example.com', '+919800000002', $a->referral_code);

        // Test 1: Direct referral (A -> B, L1 = 100)
        $this->assertSame($a->id, $b->referred_by);
        $this->assertDatabaseHas('referral_relationships', ['referrer_user_id' => $a->id, 'referred_user_id' => $b->id, 'level' => 1]);
        $this->assertEquals(100.00, $a->walletBalance());

        // Test 2: Second-level referral (B -> E: L1=100 to B, L2=30 to A)
        $e = $this->registerCustomer('Customer E', 'e@example.com', '+919800000003', $b->referral_code);
        $this->assertSame($b->id, $e->referred_by);
        $this->assertDatabaseHas('referral_tree', ['ancestor_id' => $a->id, 'descendant_id' => $e->id, 'depth' => 2]);
        $this->assertEquals(100.00, $b->walletBalance());
        $this->assertEquals(130.00, $a->walletBalance());

        // Test 3: Third-level referral (E -> K: L1=100 to E, L2=30 to B, L3=10 to A)
        $k = $this->registerCustomer('Customer K', 'k@example.com', '+919800000004', $e->referral_code);
        $this->assertDatabaseHas('referral_tree', ['ancestor_id' => $a->id, 'descendant_id' => $k->id, 'depth' => 3]);
        $this->assertDatabaseHas('referral_tree', ['ancestor_id' => $b->id, 'descendant_id' => $k->id, 'depth' => 2]);
        $this->assertEquals(100.00, $e->walletBalance());
        $this->assertEquals(130.00, $b->walletBalance());
        $this->assertEquals(140.00, $a->walletBalance());
    }

    public function test_4_self_referral_is_rejected(): void
    {
        $a = User::create([
            'name' => 'Self Ref',
            'email' => 'self@example.com',
            'phone' => '+919800000010',
            'password' => Hash::make('Password123'),
            'status' => 'active',
        ]);
        $code = $a->ensureReferralCode();

        $service = app(ReferralService::class);
        $res = $service->attributeAndProcessRegistration($a, $code);

        $this->assertFalse($res['attributed']);
        $this->assertNull($a->fresh()->referred_by);
        $this->assertEquals(0, ReferralCommission::count());
    }

    public function test_5_invalid_referral_code_is_rejected_on_registration(): void
    {
        // Legacy POST /register is removed and cannot create accounts
        $this->post('/register', [
            'name' => 'Bad Code User',
            'email' => 'badcode@example.com',
            'phone' => '+919800000011',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'referral_code' => 'NO_SUCH_CODE',
            'terms' => '1',
        ])->assertStatus(405);
        $this->assertDatabaseMissing('users', ['email' => 'badcode@example.com']);

        // Invalid referral code during OTP registration creates customer cleanly with NO referral attribution
        $user = $this->registerCustomer('Bad Code User', 'badcode@example.com', '+919800000011', 'NO_SUCH_CODE');
        $this->assertNull($user->referred_by);
        $this->assertSame(0, ReferralCommission::where('referred_user_id', $user->id)->count());
    }

    public function test_6_duplicate_commission_is_prevented(): void
    {
        $a = $this->registerCustomer('Parent A', 'parenta@example.com', '+919800000021');
        $b = $this->registerCustomer('Child B', 'childb@example.com', '+919800000022', $a->referral_code);

        $service = app(ReferralService::class);
        $rel = ReferralRelationship::where('referred_user_id', $b->id)->firstOrFail();

        $secondRun = $service->attributeAndProcessRegistration($b, $a->referral_code);
        $thirdRun = $service->processRegistrationCommissions($b, $rel);

        $this->assertFalse($secondRun['attributed']);
        $this->assertSame(0, $thirdRun);
        $this->assertEquals(1, ReferralCommission::where('beneficiary_user_id', $a->id)->where('referred_user_id', $b->id)->count());
        $this->assertEquals(100.00, $a->walletBalance());
    }

    public function test_7_missing_commission_rule_is_skipped_without_redistribution(): void
    {
        ReferralCommissionRule::where('level', 2)->update(['is_active' => false]);

        $a = $this->registerCustomer('Root A', 'roota@example.com', '+919800000031');
        $b = $this->registerCustomer('Mid B', 'midb@example.com', '+919800000032', $a->referral_code);
        $e = $this->registerCustomer('Leaf E', 'leafe@example.com', '+919800000033', $b->referral_code);

        // A got 100 for B, but 0 for E because Level 2 is inactive (not redistributed)
        $this->assertEquals(100.00, $a->walletBalance());
        $this->assertEquals(100.00, $b->walletBalance());
        $this->assertDatabaseMissing('referral_commissions', [
            'beneficiary_user_id' => $a->id,
            'referred_user_id' => $e->id,
        ]);
    }

    public function test_8_disabled_referral_programme_prevents_attribution_and_commission(): void
    {
        $a = $this->registerCustomer('Active A', 'activea@example.com', '+919800000041');
        ReferralSetting::current()->update(['is_enabled' => false]);

        $service = app(ReferralService::class);
        $b = User::create([
            'name' => 'No Ref B',
            'email' => 'norefb@example.com',
            'phone' => '+919800000042',
            'password' => Hash::make('Password123'),
            'status' => 'active',
        ]);
        $res = $service->attributeAndProcessRegistration($b, $a->referral_code);

        $this->assertFalse($res['attributed']);
        $this->assertEquals(0.00, $a->walletBalance());
    }

    public function test_9_wallet_integration_and_audited_commission_reversal(): void
    {
        $a = $this->registerCustomer('Wallet A', 'walleta@example.com', '+919800000051');
        $b = $this->registerCustomer('Wallet B', 'walletb@example.com', '+919800000052', $a->referral_code);

        $commission = ReferralCommission::where('beneficiary_user_id', $a->id)->firstOrFail();
        $this->assertSame('credited', $commission->status);
        $this->assertNotNull($commission->wallet_transaction_id);
        $this->assertEquals(100.00, $a->walletBalance());

        $admin = AdminUser::create([
            'name' => 'Auditor Admin',
            'email' => 'auditor@example.com',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);

        $reversed = app(ReferralService::class)->reverseCommission($commission, $admin, 'Suspected duplicate test account');
        $this->assertSame('reversed', $reversed->status);
        $this->assertSame($admin->id, $reversed->reversed_by_admin_id);
        $this->assertEquals(0.00, $a->walletBalance());
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $a->id,
            'type' => 'debit',
            'reference' => 'REF-REV-' . $commission->id,
        ]);
    }

    public function test_10_customer_privacy_and_admin_route_protection(): void
    {
        $a = $this->registerCustomer('Privacy A', 'privacya@example.com', '+919800000061');
        $b = $this->registerCustomer('Privacy B', 'privacyb@example.com', '+919800000062', $a->referral_code);

        $a->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($a, 'web');
        $res = $this->get('/account/referrals');
        $res->assertStatus(200);
        // Consolidated customer referral view must hide downline/tree/level breakdown and member PII
        $res->assertDontSee('Level 1');
        $res->assertDontSee('Total Downline');
        $res->assertDontSee('My Referral Network Tree');
        $res->assertDontSee('privacyb@example.com');
        $res->assertDontSee('9800000062');

        // Customer cannot access admin referral endpoints
        $this->get('/admin/referrals')->assertRedirect(route('admin.login'));
    }

    public function test_11_admin_configuration_applies_prospectively_only(): void
    {
        $a = $this->registerCustomer('Config A', 'configa@example.com', '+919800000071');
        $b = $this->registerCustomer('Config B', 'configb@example.com', '+919800000072', $a->referral_code);
        $this->assertEquals(100.00, $a->walletBalance());

        $permView = Permission::firstOrCreate(['name' => 'settings.view', 'guard_name' => 'admin']);
        $permEdit = Permission::firstOrCreate(['name' => 'settings.edit', 'guard_name' => 'admin']);
        $permWallet = Permission::firstOrCreate(['name' => 'wallet.view', 'guard_name' => 'admin']);
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'admin']);
        $role->givePermissionTo([$permView, $permEdit, $permWallet]);

        $admin = AdminUser::create([
            'name' => 'Config Admin',
            'email' => 'cfgadmin@example.com',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);
        $admin->assignRole($role);

        $this->actingAs($admin, 'admin')
            ->put('/admin/referrals/settings', [
                'is_enabled' => '1',
                'referral_code_prefix' => 'MAARTO',
                'maximum_levels' => 3,
                'commission_trigger' => 'registration',
                'allow_direct_commission' => '1',
                'allow_multilevel_commission' => '1',
                'allow_referral_checkout_benefit' => '1',
                'rules' => [
                    ['level' => 1, 'commission_type' => 'fixed', 'commission_value' => 250, 'is_active' => '1'],
                    ['level' => 2, 'commission_type' => 'fixed', 'commission_value' => 50, 'is_active' => '1'],
                    ['level' => 3, 'commission_type' => 'fixed', 'commission_value' => 20, 'is_active' => '1'],
                ],
            ])
            ->assertRedirect();

        // Historical commission for B remains 100
        $this->assertEquals(100.00, (float) ReferralCommission::where('referred_user_id', $b->id)->value('commission_amount'));

        // New registration C uses new L1 rate (250) -> A total = 100 + 250 = 350
        $this->registerCustomer('Config C', 'configc@example.com', '+919800000073', $a->referral_code);
        $this->assertEquals(350.00, $a->walletBalance());
    }

    public function test_12_checkout_referral_benefit_is_separate_from_commission_earnings(): void
    {
        $a = $this->registerCustomer('Checkout A', 'cka@example.com', '+919800000081');
        $b = $this->registerCustomer('Checkout B', 'ckb@example.com', '+919800000082', $a->referral_code);

        $pricing = app(PricingService::class);
        $eligible = $pricing->findEligibleReferral($b);
        $this->assertNotNull($eligible);

        ReferralSetting::current()->update(['allow_referral_checkout_benefit' => false]);
        $this->assertNull($pricing->findEligibleReferral($b));
        // Commission earnings in wallet remain unaffected
        $this->assertEquals(100.00, $a->walletBalance());
    }
}
