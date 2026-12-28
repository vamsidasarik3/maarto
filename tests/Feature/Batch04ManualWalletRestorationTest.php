<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\User;
use App\Models\WalletTransaction;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Batch04ManualWalletRestorationTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->seed([SettingSeeder::class, PermissionSeeder::class, AdminUserSeeder::class]);
        $this->admin = AdminUser::firstOrFail();

        $this->customer = User::create([
            'name' => 'Wallet Buyer',
            'phone' => '+919876593001',
            'phone_verified_at' => now(),
            'onboarding_completed_at' => now(),
            'status' => 'active',
        ]);
    }

    public function test_admin_can_manually_restore_wallet_once_for_orphan_full_refund_and_customer_sees_status(): void
    {
        $order = Order::create([
            'order_number' => 'MRT-B04-1',
            'user_id' => $this->customer->id,
            'subtotal' => 1000,
            'total_amount' => 1000,
            'payable_amount' => 600,
            'wallet_applied' => 400,
            'wallet_status' => 'committed',
            'payment_method' => 'razorpay',
            'payment_status' => 'refunded',
            'status' => 'cancelled',
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'user_id' => $this->customer->id,
            'payment_gateway' => 'razorpay',
            'gateway_order_id' => 'order_b04_1',
            'gateway_payment_id' => 'pay_b04_1',
            'amount' => 600,
            'amount_paise' => 60000,
            'refunded_amount' => 600,
            'currency' => 'INR',
            'status' => 'refunded',
            'signature_verified' => true,
            'paid_at' => now(),
        ]);
        $refund = PaymentRefund::create([
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'gateway_refund_id' => 'rfnd_b04_orphan_1',
            'amount' => 600,
            'wallet_restored' => 0,
            'reason' => 'Reconciled from Razorpay webhook',
            'status' => 'processed',
            'processed_at' => now(),
        ]);

        // Unauthorized customer cannot call restore-wallet
        $this->actingAs($this->customer, 'web')
            ->post(route('admin.payments.restore-wallet', $payment), ['reason' => 'Hack'])
            ->assertRedirect(route('admin.login'));

        // Admin sees the Manual Wallet Restoration Review card
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.payments.show', $payment))
            ->assertOk()
            ->assertSee('Manual Wallet Restoration Review');

        // Admin approves manual wallet restoration
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.payments.restore-wallet', $payment), [
                'reason' => 'Confirmed cancellation per support review',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, WalletTransaction::where('reference', 'REFUND-WALLET-MRT-B04-1')->count());
        $this->assertEquals(400.00, (float) $this->customer->walletBalance());
        $this->assertSame('refunded', $order->fresh()->wallet_status);
        $this->assertEquals(400.00, (float) $refund->fresh()->wallet_restored);
        $this->assertSame($this->admin->id, (int) $refund->fresh()->admin_user_id);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'payments',
            'event' => 'wallet_restored',
        ]);

        // Repeat call is rejected cleanly and NEVER creates a second credit
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.payments.restore-wallet', $payment), [
                'reason' => 'Duplicate click',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(1, WalletTransaction::where('reference', 'REFUND-WALLET-MRT-B04-1')->count());
        $this->assertEquals(400.00, (float) $this->customer->walletBalance());

        // Customer order detail page displays Refund Status & restored wallet amount
        $this->actingAs($this->customer, 'web')
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Refund Status')
            ->assertSee('rfnd_b04_orphan_1')
            ->assertSee('Wallet restored');
    }
}
