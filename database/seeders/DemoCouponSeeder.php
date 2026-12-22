<?php

namespace Database\Seeders;

use App\Models\Coupon;
use Illuminate\Database\Seeder;

class DemoCouponSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $coupons = [
            [
                'code' => 'WELCOME10',
                'type' => 'percent',
                'value' => 10.00,
                'min_order_amount' => 499.00,
                'max_discount_amount' => 300.00,
                'is_active' => true,
                'starts_at' => $now->copy()->subDays(30),
                'expires_at' => $now->copy()->addDays(120),
                'usage_limit' => 500,
                'per_user_limit' => 1,
            ],
            [
                'code' => 'MAARTO100',
                'type' => 'fixed',
                'value' => 100.00,
                'min_order_amount' => 799.00,
                'max_discount_amount' => 100.00,
                'is_active' => true,
                'starts_at' => $now->copy()->subDays(15),
                'expires_at' => $now->copy()->addDays(90),
                'usage_limit' => 300,
                'per_user_limit' => 2,
            ],
            [
                'code' => 'HOME15',
                'type' => 'percent',
                'value' => 15.00,
                'min_order_amount' => 1499.00,
                'max_discount_amount' => 500.00,
                'is_active' => true,
                'starts_at' => $now->copy()->subDays(10),
                'expires_at' => $now->copy()->addDays(60),
                'usage_limit' => 200,
                'per_user_limit' => 2,
            ],
            [
                'code' => 'FIRSTORDER',
                'type' => 'fixed',
                'value' => 150.00,
                'min_order_amount' => 999.00,
                'max_discount_amount' => 150.00,
                'is_active' => true,
                'starts_at' => $now->copy()->subDays(20),
                'expires_at' => $now->copy()->addDays(180),
                'usage_limit' => 1000,
                'per_user_limit' => 1,
            ],
            [
                'code' => 'WEEKEND200',
                'type' => 'fixed',
                'value' => 200.00,
                'min_order_amount' => 1999.00,
                'max_discount_amount' => 200.00,
                'is_active' => true,
                'starts_at' => $now->copy()->subDays(7),
                'expires_at' => $now->copy()->addDays(45),
                'usage_limit' => 150,
                'per_user_limit' => 2,
            ],
            [
                'code' => 'FESTIVE20',
                'type' => 'percent',
                'value' => 20.00,
                'min_order_amount' => 2499.00,
                'max_discount_amount' => 750.00,
                'is_active' => true,
                'starts_at' => $now->copy()->subDays(5),
                'expires_at' => $now->copy()->addDays(30),
                'usage_limit' => 100,
                'per_user_limit' => 1,
            ],
            [
                'code' => 'SERVICE50',
                'type' => 'fixed',
                'value' => 50.00,
                'min_order_amount' => 399.00,
                'max_discount_amount' => 50.00,
                'is_active' => true,
                'starts_at' => $now->copy()->subDays(12),
                'expires_at' => $now->copy()->addDays(90),
                'usage_limit' => 400,
                'per_user_limit' => 3,
            ],
            [
                'code' => 'FREESHIP',
                'type' => 'fixed',
                'value' => 49.00,
                'min_order_amount' => 299.00,
                'max_discount_amount' => 49.00,
                'is_active' => true,
                'starts_at' => $now->copy()->subDays(25),
                'expires_at' => $now->copy()->addDays(150),
                'usage_limit' => 600,
                'per_user_limit' => 3,
            ],
            [
                'code' => 'EXPIRED50',
                'type' => 'fixed',
                'value' => 50.00,
                'min_order_amount' => 299.00,
                'max_discount_amount' => 50.00,
                'is_active' => true,
                'starts_at' => $now->copy()->subDays(60),
                'expires_at' => $now->copy()->subDays(10),
                'usage_limit' => 100,
                'per_user_limit' => 1,
            ],
        ];

        foreach ($coupons as $data) {
            Coupon::updateOrCreate(
                ['code' => $data['code']],
                $data
            );
        }
    }
}
