<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DemoTestingSeeder extends Seeder
{
    public static bool $allowInProduction = false;

    public function run(): void
    {
        if (app()->environment('production') && !static::$allowInProduction) {
            if ($this->command) {
                $this->command->warn('DemoTestingSeeder skipped in production environment.');
            }
            return;
        }

        DemoDataSeeder::$allowInProduction = static::$allowInProduction;

        $this->call([
            DemoAdminSeeder::class,
            DemoDataSeeder::class,
        ]);
    }
}
