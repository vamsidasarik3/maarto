<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Seeder;

class DemoWalletSeeder extends Seeder
{
    public function run(): void
    {
        $demoUsers = User::query()
            ->where('email', 'like', '%@maarto.in')
            ->orderBy('id')
            ->get()
            ->keyBy('email');

        if ($demoUsers->isEmpty()) {
            return;
        }

        $primary = $demoUsers->get('demo.customer@maarto.in') ?? $demoUsers->first();
        $sampleOrder = Order::where('order_number', 'MRT-ORD-DEMO-2001')->first();

        // Remove legacy demo wallet references if re-seeding
        WalletTransaction::where('reference', 'like', 'DEMO-WALLET-%')->delete();

        $entries = [
            // Primary demo customer: Rs 400.00 across 2 transactions (matches DemoCustomerAndAuthUiTest)
            [
                'reference' => 'DEMO-WALLET-001',
                'user_id' => $primary->id,
                'order_id' => null,
                'type' => 'credit',
                'category' => 'referral',
                'amount' => 250.00,
                'description' => '[DEMO] Referral bonus credited for friend signup',
                'status' => 'completed',
            ],
            [
                'reference' => 'DEMO-WALLET-002',
                'user_id' => $primary->id,
                'order_id' => null,
                'type' => 'credit',
                'category' => 'promo',
                'amount' => 150.00,
                'description' => '[DEMO] Welcome promotional wallet credit',
                'status' => 'completed',
            ],
        ];

        $balances = [
            'demo.priya@maarto.in' => [
                ['DEMO-WALLET-101', 'credit', 'promo', 5100.00, '[DEMO] High-balance wallet test credit'],
                ['DEMO-WALLET-102', 'debit', 'order_payment', 100.00, '[DEMO] Applied toward sample order payment'],
            ],
            'demo.karthik@maarto.in' => [
                ['DEMO-WALLET-103', 'credit', 'referral', 100.00, '[DEMO] Low-balance (Rs 100) wallet test credit'],
            ],
            'demo.sneha@maarto.in' => [
                ['DEMO-WALLET-104', 'credit', 'referral', 500.00, '[DEMO] Referral reward wallet credit (Rs 500)'],
            ],
            'demo.meera@maarto.in' => [
                ['DEMO-WALLET-105', 'credit', 'refund', 1000.00, '[DEMO] Simulated refund wallet credit (Rs 1,000)'],
            ],
        ];

        foreach ($balances as $email => $txns) {
            $user = $demoUsers->get($email);
            if (!$user) {
                continue;
            }
            foreach ($txns as [$ref, $type, $cat, $amt, $desc]) {
                $entries[] = [
                    'reference' => $ref,
                    'user_id' => $user->id,
                    'order_id' => $type === 'debit' ? $sampleOrder?->id : null,
                    'type' => $type,
                    'category' => $cat,
                    'amount' => $amt,
                    'description' => $desc,
                    'status' => 'completed',
                ];
            }
        }

        foreach ($entries as $entry) {
            WalletTransaction::updateOrCreate(
                ['reference' => $entry['reference']],
                $entry
            );
        }
    }
}
