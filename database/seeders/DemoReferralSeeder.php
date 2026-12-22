<?php

namespace Database\Seeders;

use App\Models\ReferralCommissionRule;
use App\Models\ReferralSetting;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Database\Seeder;

class DemoReferralSeeder extends Seeder
{
    public function run(): void
    {
        ReferralSetting::current();
        ReferralCommissionRule::seedDefaults();

        $referralService = app(ReferralService::class);
        $demoUsers = User::query()
            ->where('email', 'like', '%@maarto.in')
            ->orderBy('id')
            ->get()
            ->keyBy('email');

        if ($demoUsers->isEmpty()) {
            return;
        }

        foreach ($demoUsers as $user) {
            $referralService->generateUniqueCodeForUser($user);
        }

        // Build a 3-level demo referral tree:
        // demo.sneha -> demo.aarav (L1) -> demo.ananya (L2) -> demo.divya (L3)
        // demo.sneha -> demo.rohan (L1) -> demo.nikhil (L2)
        // (Keeps demo.customer@maarto.in at its exact 2 wallet transactions for DemoCustomerAndAuthUiTest)
        $edges = [
            ['demo.sneha@maarto.in', 'demo.aarav@maarto.in'],
            ['demo.sneha@maarto.in', 'demo.rohan@maarto.in'],
            ['demo.aarav@maarto.in', 'demo.ananya@maarto.in'],
            ['demo.aarav@maarto.in', 'demo.vikram@maarto.in'],
            ['demo.ananya@maarto.in', 'demo.divya@maarto.in'],
            ['demo.rohan@maarto.in', 'demo.nikhil@maarto.in'],
        ];

        foreach ($edges as [$referrerEmail, $referredEmail]) {
            $referrer = $demoUsers->get($referrerEmail);
            $referred = $demoUsers->get($referredEmail);
            if (! $referrer || ! $referred || $referred->referred_by !== null) {
                continue;
            }

            $referralService->attributeAndProcessRegistration($referred, $referrer->referral_code);
        }
    }
}
