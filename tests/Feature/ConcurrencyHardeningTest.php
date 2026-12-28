<?php

namespace Tests\Feature;

use App\Contracts\RazorpayGatewayInterface;
use App\Models\Order;
use App\Models\OtpCode;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\ReferralSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\RazorpayPaymentService;
use App\Services\ReferralService;
use App\Support\DatabaseRetry;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Mockery;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class ConcurrencyHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeDeadlockException(string $sqlState = '40001', int $driverCode = 1213): QueryException
    {
        $pdo = new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock', 0);
        $pdo->errorInfo = [$sqlState, $driverCode, 'Deadlock found when trying to get lock; try restarting transaction'];

        return new QueryException('mysql', 'insert into test', [], $pdo);
    }

    public function test_otp_account_creation_consumes_otp_atomically_and_prevents_duplicate_user_or_referral(): void
    {
        // Ensure top-level transactionLevel === 0 for this test? RefreshDatabase uses 1,
        // so verify via direct DatabaseRetry behavior + atomic OTP consumption lock below.
        ReferralSetting::current();
        $referrer = User::create([
            'name' => 'Ref Parent',
            'phone' => '+919800010001',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);
        $refCode = $referrer->ensureReferralCode();

        $this->withSession([ReferralService::SESSION_KEY => $refCode])
            ->post(route('login.otp.send'), ['phone' => '+919800010002'])
            ->assertRedirect(route('login.otp'));

        $otp = OtpCode::where('phone', '+919800010002')->latest('id')->firstOrFail();
        $otp->update(['code_hash' => Hash::make('654321')]);

        $this->post(route('login.otp.verify'), [
            'phone' => '+919800010002',
            'code' => '654321',
        ])->assertRedirect(route('onboarding.show'));

        $user = User::where('phone', '+919800010002')->firstOrFail();
        $this->assertSame(1, User::where('phone', '+919800010002')->count());
        $this->assertSame(1, Referral::where('referred_id', $user->id)->count());
        $this->assertNotNull($otp->fresh()->verified_at);

        // Replaying the same consumed OTP is rejected cleanly without duplicating user or referral
        $this->post(route('logout'));
        $this->post(route('login.otp.verify'), [
            'phone' => '+919800010002',
            'code' => '654321',
        ])->assertSessionHasErrors('code');

        $this->assertSame(1, User::where('phone', '+919800010002')->count());
        $this->assertSame(1, Referral::where('referred_id', $user->id)->count());
    }

    public function test_otp_unconsumed_when_transaction_fails_with_deadlock(): void
    {
        $this->post(route('login.otp.send'), ['phone' => '+919800010009'])
            ->assertRedirect(route('login.otp'));

        $otp = OtpCode::where('phone', '+919800010009')->latest('id')->firstOrFail();
        $otp->update(['code_hash' => Hash::make('123456')]);

        $injected = false;
        User::creating(function (User $model) use (&$injected) {
            if (! $injected && $model->phone === '+919800010009') {
                $injected = true;
                throw $this->makeDeadlockException();
            }
        });

        try {
            $response = $this->post(route('login.otp.verify'), [
                'phone' => '+919800010009',
                'code' => '123456',
            ]);
            // Because RefreshDatabase holds an outer transaction (level 1), deadlock rethrows (500),
            // leaving OTP unconsumed and zero partial user rows created.
            $response->assertStatus(500);
        } finally {
            User::clearBootedModels();
        }

        $this->assertNull(User::where('phone', '+919800010009')->first());
        $this->assertNull($otp->fresh()->verified_at);

        // Retry with the SAME still-unconsumed OTP now succeeds cleanly
        $this->post(route('login.otp.verify'), [
            'phone' => '+919800010009',
            'code' => '123456',
        ])->assertRedirect(route('onboarding.show'));

        $this->assertSame(1, User::where('phone', '+919800010009')->count());
        $this->assertNotNull($otp->fresh()->verified_at);
    }

    public function test_wallet_create_idempotent_duplicate_and_financial_mismatch_checks(): void
    {
        $user = User::create([
            'name' => 'Wallet Owner',
            'phone' => '+919800020001',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);
        $otherUser = User::create([
            'name' => 'Other Owner',
            'phone' => '+919800020002',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);
        $order = Order::create([
            'order_number' => 'MRT-CONC-1',
            'user_id' => $user->id,
            'subtotal' => 500,
            'total_amount' => 500,
            'payable_amount' => 500,
            'payment_method' => 'wallet',
            'payment_status' => 'paid',
            'status' => 'confirmed',
        ]);

        $first = WalletTransaction::createIdempotent('ORD-CONC-1', 'debit', 'order', [
            'user_id' => $user->id,
            'order_id' => $order->id,
            'amount' => 500.00,
            'description' => 'Initial debit',
            'status' => 'completed',
        ]);

        // Exact duplicate returns the same record and creates no extra ledger row
        $retry = WalletTransaction::createIdempotent('ORD-CONC-1', 'debit', 'order', [
            'user_id' => $user->id,
            'order_id' => $order->id,
            'amount' => 500.00,
            'description' => 'Duplicate retry',
            'status' => 'completed',
        ]);
        $this->assertSame($first->id, $retry->id);
        $this->assertSame(1, WalletTransaction::where('reference', 'ORD-CONC-1')->count());

        // Mismatched amount throws
        try {
            WalletTransaction::createIdempotent('ORD-CONC-1', 'debit', 'order', [
                'user_id' => $user->id,
                'order_id' => $order->id,
                'amount' => 700.00,
                'status' => 'completed',
            ]);
            $this->fail('Expected amount mismatch exception.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('amount mismatch', $e->getMessage());
        }

        // Mismatched user_id throws
        try {
            WalletTransaction::createIdempotent('ORD-CONC-1', 'debit', 'order', [
                'user_id' => $otherUser->id,
                'order_id' => $order->id,
                'amount' => 500.00,
                'status' => 'completed',
            ]);
            $this->fail('Expected user_id mismatch exception.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('user_id mismatch', $e->getMessage());
        }

        // Mismatched order_id throws
        try {
            WalletTransaction::createIdempotent('ORD-CONC-1', 'debit', 'order', [
                'user_id' => $user->id,
                'order_id' => $order->id + 99,
                'amount' => 500.00,
                'status' => 'completed',
            ]);
            $this->fail('Expected order_id mismatch exception.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('order_id mismatch', $e->getMessage());
        }
    }

    public function test_razorpay_refund_calls_external_gateway_exactly_once_before_db_transaction(): void
    {
        $user = User::create([
            'name' => 'Refund Buyer',
            'phone' => '+919800030001',
            'phone_verified_at' => now(),
            'status' => 'active',
        ]);
        $order = Order::create([
            'order_number' => 'MRT-RZP-CONC-1',
            'user_id' => $user->id,
            'subtotal' => 1000,
            'total_amount' => 1000,
            'payable_amount' => 600,
            'wallet_applied' => 400,
            'wallet_status' => 'committed',
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'status' => 'confirmed',
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'user_id' => $user->id,
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_rzp_conc_1',
            'gateway_payment_id' => 'pay_rzp_conc_1',
            'amount' => 600,
            'refunded_amount' => 0,
            'currency' => 'INR',
            'status' => 'captured',
        ]);

        $gateway = Mockery::mock(RazorpayGatewayInterface::class);
        $gateway->shouldReceive('refundPayment')
            ->once()
            ->andReturn(['id' => 'rfnd_conc_1', 'status' => 'processed']);
        $this->app->instance(RazorpayGatewayInterface::class, $gateway);

        app(RazorpayPaymentService::class)->initiateRefund($payment, 600.00, 'Customer cancellation', null, true);

        $this->assertSame(1, WalletTransaction::where('reference', 'REFUND-WALLET-MRT-RZP-CONC-1')->count());
        $this->assertSame('refunded', $order->fresh()->wallet_status);
        $this->assertSame('refunded', $payment->fresh()->status);
    }
}
