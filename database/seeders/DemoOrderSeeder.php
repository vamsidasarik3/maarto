<?php

namespace Database\Seeders;

use App\Models\CustomerAddress;
use App\Models\CustomerFavourite;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoOrderSeeder extends Seeder
{
    public function run(): void
    {
        $demoUsers = User::query()
            ->where('email', 'like', '%@maarto.in')
            ->where('email', '!=', 'demo.siddharth@maarto.in')
            ->orderBy('id')
            ->get()
            ->values();

        if ($demoUsers->isEmpty()) {
            return;
        }

        $products = Product::query()->where('is_active', true)->orderBy('id')->get()->values();
        $services = Service::query()->where('is_active', true)->orderBy('id')->get()->values();

        if ($products->isEmpty()) {
            return;
        }

        $primaryUser = User::where('email', 'demo.customer@maarto.in')->first() ?? $demoUsers->first();

        // Preserve MRT-ORD-DEMO-2001 for CustomerPortalSuiteTest & DemoCustomerAndAuthUiTest
        $this->seedSingleOrder(
            'MRT-ORD-DEMO-2001',
            $primaryUser,
            [$products->get(0)],
            [1],
            'confirmed',
            'pending',
            'cod',
            null,
            0.00,
            0.00,
            10
        );

        // 18 realistic product orders across all statuses (including 6 pending)
        $orderSpecs = [
            ['MRT-ORD-DEMO-3001', 'pending', 'pending', 'cod', null, 0, 0, 1],
            ['MRT-ORD-DEMO-3002', 'pending', 'pending', 'razorpay', 'WELCOME10', 10, 0, 2],
            ['MRT-ORD-DEMO-3003', 'pending', 'pending', 'cod', null, 0, 50, 1],
            ['MRT-ORD-DEMO-3004', 'pending', 'failed', 'razorpay', 'MAARTO100', 100, 0, 3],
            ['MRT-ORD-DEMO-3005', 'pending', 'pending', 'cod', null, 0, 0, 2],
            ['MRT-ORD-DEMO-3006', 'pending', 'pending', 'razorpay', null, 0, 100, 1],
            ['MRT-ORD-DEMO-3007', 'confirmed', 'paid', 'razorpay', 'WELCOME10', 10, 0, 4],
            ['MRT-ORD-DEMO-3008', 'confirmed', 'paid', 'wallet', null, 0, 0, 5],
            ['MRT-ORD-DEMO-3009', 'processing', 'paid', 'razorpay', 'HOME15', 15, 0, 6],
            ['MRT-ORD-DEMO-3010', 'processing', 'cod', 'cod', null, 0, 0, 7],
            ['MRT-ORD-DEMO-3011', 'shipped', 'paid', 'razorpay', 'FIRSTORDER', 150, 0, 8],
            ['MRT-ORD-DEMO-3012', 'shipped', 'paid', 'razorpay', null, 0, 150, 9],
            ['MRT-ORD-DEMO-3013', 'delivered', 'paid', 'razorpay', 'WEEKEND200', 200, 0, 12],
            ['MRT-ORD-DEMO-3014', 'delivered', 'paid', 'cod', null, 0, 0, 14],
            ['MRT-ORD-DEMO-3015', 'delivered', 'paid', 'razorpay', 'MAARTO100', 100, 0, 16],
            ['MRT-ORD-DEMO-3016', 'delivered', 'paid', 'wallet', null, 0, 0, 18],
            ['MRT-ORD-DEMO-3017', 'cancelled', 'refunded', 'razorpay', null, 0, 0, 20],
            ['MRT-ORD-DEMO-3018', 'cancelled', 'pending', 'cod', null, 0, 0, 22],
        ];

        foreach ($orderSpecs as $idx => [$orderNum, $status, $payStatus, $method, $coupon, $discParam, $walletApplied, $daysAgo]) {
            $user = $demoUsers->get($idx % $demoUsers->count());
            $p1 = $products->get(($idx * 2) % $products->count());
            $p2 = $products->get(($idx * 2 + 1) % $products->count());
            $items = $idx % 3 === 0 ? [$p1, $p2] : [$p1];
            $qtys = $idx % 3 === 0 ? [1, 2] : [($idx % 2) + 1];

            $this->seedSingleOrder(
                $orderNum,
                $user,
                $items,
                $qtys,
                $status,
                $payStatus,
                $method,
                $coupon,
                $discParam,
                (float) $walletApplied,
                $daysAgo
            );
        }

        // Seed demo service bookings for primary demo user & others
        if ($services->isNotEmpty()) {
            $primaryAddress = CustomerAddress::where('user_id', $primaryUser->id)->first();
            $snapshot = $primaryAddress ? $primaryAddress->toSnapshot() : [
                'label' => '[DEMO] Home',
                'recipient_name' => $primaryUser->name,
                'phone' => $primaryUser->phone,
                'address_line_1' => 'Plot 42, Gayatri Nagar',
                'locality' => 'BN Reddy Nagar',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500070',
                'country' => 'India',
            ];

            $bookings = [
                ['MRT-BK-DEMO-1001', $primaryUser, $services->get(0), 'confirmed', 'pending', 2, '10:00 AM - 12:00 PM', 'Ramesh Kumar', '9849012345', '4821'],
                ['MRT-BK-DEMO-1002', $primaryUser, $services->get(1 % $services->count()), 'completed', 'paid', -5, '02:00 PM - 04:00 PM', 'Suresh Babu', '9849023456', '1934'],
                ['MRT-BK-DEMO-1003', $demoUsers->get(1 % $demoUsers->count()), $services->get(2 % $services->count()), 'pending', 'pending', 3, '11:00 AM - 01:00 PM', null, null, null],
                ['MRT-BK-DEMO-1004', $demoUsers->get(2 % $demoUsers->count()), $services->get(3 % $services->count()), 'in_progress', 'paid', 0, '04:00 PM - 06:00 PM', 'Mahesh Yadav', '9849034567', '7612'],
                ['MRT-BK-DEMO-1005', $demoUsers->get(3 % $demoUsers->count()), $services->get(4 % $services->count()), 'cancelled', 'refunded', -2, '09:00 AM - 11:00 AM', null, null, null],
            ];

            foreach ($bookings as [$bkNum, $bkUser, $srv, $bkStatus, $bkPay, $dayOffset, $slot, $techName, $techPhone, $pin]) {
                ServiceBooking::updateOrCreate(
                    ['booking_number' => $bkNum],
                    [
                        'user_id' => $bkUser->id,
                        'service_id' => $srv->id,
                        'address_id' => $primaryAddress?->id,
                        'address_snapshot' => $snapshot,
                        'scheduled_date' => now()->addDays($dayOffset)->toDateString(),
                        'scheduled_slot' => $slot,
                        'selected_addons' => [],
                        'requirements' => 'Demo booking request for client walkthrough.',
                        'total_amount' => $srv->starting_price ?? 499.00,
                        'payment_status' => $bkPay,
                        'status' => $bkStatus,
                        'technician_name' => $techName,
                        'technician_phone' => $techPhone,
                        'verification_pin' => $pin,
                    ]
                );
            }
        }

        // Support tickets for primary demo user
        $ticket1 = SupportTicket::updateOrCreate(
            ['ticket_number' => 'MRT-TKT-DEMO-3001'],
            [
                'category' => 'booking',
                'priority' => 'medium',
                'user_id' => $primaryUser->id,
                'subject' => 'Reschedule AC Deep Service slot',
                'message' => 'Could I move my upcoming technician visit from 10 AM to 2 PM?',
                'status' => 'open',
            ]
        );
        SupportTicketReply::firstOrCreate(
            ['support_ticket_id' => $ticket1->id, 'sender_type' => 'admin'],
            [
                'message' => 'Your request has been noted and our Hyderabad coordinator is updating the technician slot.',
            ]
        );

        // Favourites for primary demo user
        if ($services->isNotEmpty()) {
            CustomerFavourite::firstOrCreate([
                'user_id' => $primaryUser->id,
                'favourable_type' => Service::class,
                'favourable_id' => $services->first()->id,
            ]);
        }
        CustomerFavourite::firstOrCreate([
            'user_id' => $primaryUser->id,
            'favourable_type' => Product::class,
            'favourable_id' => $products->first()->id,
        ]);

        // Notification for primary demo user
        $hasWelcomeNotif = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $primaryUser->id)
            ->where('type', 'App\\Notifications\\DemoWelcomeNotification')
            ->exists();

        if (!$hasWelcomeNotif) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\DemoWelcomeNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $primaryUser->id,
                'data' => json_encode([
                    'title' => 'Welcome to Maarto!',
                    'message' => 'Your demo account is active with saved Hyderabad addresses, orders, and wallet credits.',
                    'url' => '/dashboard',
                ]),
                'read_at' => null,
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDays(2),
            ]);
        }
    }

    private function seedSingleOrder(
        string $orderNumber,
        User $user,
        array $products,
        array $quantities,
        string $status,
        string $paymentStatus,
        string $paymentMethod,
        ?string $couponCode,
        float $discountParam,
        float $walletApplied,
        int $daysAgo
    ): void {
        $address = CustomerAddress::where('user_id', $user->id)->first();
        $snapshot = $address ? $address->toSnapshot() : [
            'label' => '[DEMO] Home',
            'recipient_name' => $user->name,
            'phone' => $user->phone,
            'address_line_1' => 'Plot 12, Main Road',
            'locality' => 'BN Reddy Nagar',
            'city' => 'Hyderabad',
            'state' => 'Telangana',
            'postal_code' => '500070',
            'country' => 'India',
        ];

        $subtotal = 0.0;
        $lineItems = [];
        foreach ($products as $i => $product) {
            if (!$product) {
                continue;
            }
            $qty = $quantities[$i] ?? 1;
            $unitPrice = (float) ($product->sale_price ?? $product->price);
            $lineTotal = round($unitPrice * $qty, 2);
            $subtotal += $lineTotal;

            $lineItems[] = [
                'product' => $product,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
            ];
        }

        $discountAmount = 0.0;
        if ($couponCode && $discountParam > 0) {
            $discountAmount = $discountParam <= 25
                ? round($subtotal * ($discountParam / 100), 2)
                : min($discountParam, $subtotal);
        }

        $taxable = max(0, $subtotal - $discountAmount);
        $taxAmount = round($taxable * 0.05, 2);
        $deliveryCharge = $taxable >= 999 ? 0.00 : 49.00;
        $totalAmount = round($taxable + $taxAmount + $deliveryCharge, 2);
        $walletUsed = min($walletApplied, $totalAmount);
        $payableAmount = round(max(0, $totalAmount - $walletUsed), 2);
        $createdAt = now()->subDays($daysAgo);

        $order = Order::updateOrCreate(
            ['order_number' => $orderNumber],
            [
                'user_id' => $user->id,
                'address_id' => $address?->id,
                'address_snapshot' => $snapshot,
                'coupon_code' => $couponCode,
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'referral_discount' => 0.00,
                'tax_amount' => $taxAmount,
                'delivery_charge' => $deliveryCharge,
                'other_charges' => 0.00,
                'wallet_applied' => $walletUsed,
                'total_amount' => $totalAmount,
                'payable_amount' => $payableAmount,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'wallet_status' => $walletUsed > 0 ? 'debited' : 'none',
                'status' => $status,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]
        );

        foreach ($lineItems as $item) {
            OrderItem::updateOrCreate(
                [
                    'order_id' => $order->id,
                    'product_id' => $item['product']->id,
                ],
                [
                    'product_title' => $item['product']->title,
                    'product_image' => $item['product']->image_url,
                    'variant' => 'Standard',
                    'quantity' => $item['qty'],
                    'unit_price' => $item['unit_price'],
                    'line_total' => $item['line_total'],
                ]
            );
        }

        // Simulated payment record (never fabricate Razorpay pay_/order_ IDs)
        $mappedPayStatus = match ($paymentStatus) {
            'paid' => 'captured',
            'failed' => 'failed',
            'refunded' => 'refunded',
            default => 'pending',
        };

        Payment::updateOrCreate(
            ['order_id' => $order->id],
            [
                'user_id' => $user->id,
                'payment_gateway' => 'simulated_demo',
                'gateway_order_id' => null,
                'gateway_payment_id' => null,
                'amount' => $payableAmount > 0 ? $payableAmount : $totalAmount,
                'amount_paise' => (int) round(($payableAmount > 0 ? $payableAmount : $totalAmount) * 100),
                'refunded_amount' => $mappedPayStatus === 'refunded' ? $payableAmount : 0.00,
                'currency' => 'INR',
                'payment_method' => $paymentMethod,
                'status' => $mappedPayStatus,
                'signature_verified' => false,
                'failure_reason' => $mappedPayStatus === 'failed' ? 'Simulated demo payment failure for QA testing.' : null,
                'paid_at' => $mappedPayStatus === 'captured' ? $createdAt : null,
            ]
        );
    }
}
