<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoCustomerSeeder extends Seeder
{
    public function run(): void
    {
        $demoPassword = config('app.demo_customer_password') ?: 'Demo@12345';
        $hashedPassword = Hash::make($demoPassword);

        // Primary Client Presentation Demo Account
        $primaryEmail = config('app.demo_customer_email') ?: 'demo.customer@maarto.in';
        User::withTrashed()->updateOrCreate(
            ['email' => $primaryEmail],
            [
                'name' => 'Maarto Demo Customer',
                'phone' => '+919876501234',
                'phone_verified_at' => now(),
                'default_city' => 'Hyderabad',
                'referral_code' => 'MRTDEMO26',
                'onboarding_completed_at' => now(),
                'notification_preferences' => ['orders' => true, 'bookings' => true, 'events' => true, 'promotions' => false],
                'password' => $hashedPassword,
                'auth_provider' => 'email',
                'status' => 'active',
                'email_verified_at' => now(),
                'deleted_at' => null,
            ]
        );

        // 12 Additional Fictional Demo Customers (never touches real non-@maarto.in accounts)
        $profiles = [
            ['Aarav Sharma', 'demo.aarav@maarto.in', '+919876501001', 'MRTAARAV1'],
            ['Priya Nair', 'demo.priya@maarto.in', '+919876501002', 'MRTPRIYA2'],
            ['Karthik Reddy', 'demo.karthik@maarto.in', '+919876501003', 'MRTKARTH3'],
            ['Sneha Kulkarni', 'demo.sneha@maarto.in', '+919876501004', 'MRTSNEHA4'],
            ['Rohan Verma', 'demo.rohan@maarto.in', '+919876501005', 'MRTROHAN5'],
            ['Ananya Iyer', 'demo.ananya@maarto.in', '+919876501006', 'MRTANANY6'],
            ['Vikram Joshi', 'demo.vikram@maarto.in', '+919876501007', 'MRTVIKRA7'],
            ['Divya Menon', 'demo.divya@maarto.in', '+919876501008', 'MRTDIVYA8'],
            ['Siddharth Rao', 'demo.siddharth@maarto.in', '+919876501009', 'MRTSIDDH9'],
            ['Meera Deshmukh', 'demo.meera@maarto.in', '+919876501010', 'MRTMEERA0'],
            ['Nikhil Patel', 'demo.nikhil@maarto.in', '+919876501011', 'MRTNIKHI1'],
            ['Kavya Krishnan', 'demo.kavya@maarto.in', '+919876501012', 'MRTKAVYA2'],
        ];

        foreach ($profiles as [$name, $email, $phone, $refCode]) {
            User::withTrashed()->updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'phone' => $phone,
                    'phone_verified_at' => now(),
                    'default_city' => 'Hyderabad',
                    'referral_code' => $refCode,
                    'onboarding_completed_at' => now(),
                    'password' => $hashedPassword,
                    'auth_provider' => 'email',
                    'status' => 'active',
                    'email_verified_at' => now(),
                    'deleted_at' => null,
                ]
            );
        }
    }
}
