<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public static bool $allowInProduction = false;

    public function run(): void
    {
        if (app()->environment('production') && !static::$allowInProduction) {
            if ($this->command) {
                $this->command->warn('DemoDataSeeder skipped in production environment.');
            }
            return;
        }

        $this->call([
            DemoAdminSeeder::class,
            DemoCategorySeeder::class,
            DemoProductSeeder::class,
            DemoServiceSeeder::class,
            DemoEventSeeder::class,
            DemoBannerSeeder::class,
            DemoCustomerSeeder::class,
            DemoAddressSeeder::class,
            DemoCouponSeeder::class,
            DemoOrderSeeder::class,
            DemoReferralSeeder::class,
            DemoWalletSeeder::class,
            DemoReviewSeeder::class,
        ]);
    }
}
