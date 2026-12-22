<?php

namespace App\Console\Commands;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\EventRequest;
use App\Models\HomepageSection;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
use App\Models\WalletTransaction;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Command;

class SeedDemoDataCommand extends Command
{
    protected $signature = 'maarto:seed-demo {--force : Allow running in production environment}';

    protected $description = 'Safely populate Maarto with idempotent, non-destructive demo data across all modules.';

    public function handle(): int
    {
        if (app()->environment('production') && !$this->option('force')) {
            $this->error('Refusing to seed demo data in production without --force.');
            return self::FAILURE;
        }

        DemoDataSeeder::$allowInProduction = (bool) $this->option('force');

        $this->info('Seeding Maarto demo data...');
        $this->call('db:seed', [
            '--class' => DemoDataSeeder::class,
            '--force' => true,
        ]);

        $this->table(
            ['Module / Table', 'Total Records'],
            [
                ['Categories', Category::count()],
                ['Products', Product::count()],
                ['Services', Service::count()],
                ['Event Categories', EventCategory::count()],
                ['Event Performers', EventPerformer::count()],
                ['Event Requests', EventRequest::count()],
                ['Banners', Banner::count()],
                ['Homepage Sections', HomepageSection::count()],
                ['Customers (Users)', User::count()],
                ['Customer Addresses', CustomerAddress::count()],
                ['Coupons', Coupon::count()],
                ['Orders', Order::count()],
                ['Service Bookings', ServiceBooking::count()],
                ['Payments', Payment::count()],
                ['Referrals', Referral::count()],
                ['Wallet Transactions', WalletTransaction::count()],
                ['Reviews', Review::count()],
            ]
        );

        $this->info('Maarto demo data seeded successfully (idempotent, existing non-demo data preserved).');

        return self::SUCCESS;
    }
}
