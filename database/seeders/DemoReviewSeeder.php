<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoReviewSeeder extends Seeder
{
    public function run(): void
    {
        $demoUsers = User::query()
            ->where('email', 'like', '%@maarto.in')
            ->orderBy('id')
            ->get()
            ->values();

        if ($demoUsers->isEmpty()) {
            return;
        }

        $products = Product::query()->where('is_active', true)->orderBy('id')->take(25)->get()->values();
        $services = Service::query()->where('is_active', true)->orderBy('id')->take(15)->get()->values();

        $positiveTitles = [
            'Worth every rupee',
            'Excellent build quality',
            'Fast Hyderabad delivery',
            'Very reliable service',
            'Clean and punctual team',
            'Exceeded expectations',
            'Great value for home use',
            'Highly recommended',
        ];

        $comments = [
            'Used this in our BN Reddy Nagar home and the quality was consistently solid.',
            'Delivered on schedule with neat packaging and clear instructions.',
            'Professional experience from booking to completion. Will order again.',
            'Works smoothly and matches the exact description on Maarto.',
            'Good finish and sturdy materials for everyday household usage.',
            'The technician arrived on time, wore gloves, and cleaned up after finishing.',
        ];

        $reviewCount = 0;

        foreach ($products as $idx => $product) {
            $user = $demoUsers->get($idx % $demoUsers->count());
            $isApproved = $idx < 20;
            $rating = [5, 5, 4, 5, 4, 3][$idx % 6];

            Review::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'reviewable_type' => Product::class,
                    'reviewable_id' => $product->id,
                ],
                [
                    'rating' => $rating,
                    'title' => $positiveTitles[$idx % count($positiveTitles)],
                    'comment' => $comments[$idx % count($comments)],
                    'is_approved' => $isApproved,
                    'status' => $isApproved ? 'approved' : 'pending',
                ]
            );
            $product->recalculateRating();
            $reviewCount++;

            if ($idx < 10) {
                $secondUser = $demoUsers->get(($idx + 3) % $demoUsers->count());
                if ($secondUser->id !== $user->id) {
                    Review::updateOrCreate(
                        [
                            'user_id' => $secondUser->id,
                            'reviewable_type' => Product::class,
                            'reviewable_id' => $product->id,
                        ],
                        [
                            'rating' => 5,
                            'title' => 'Great daily essential',
                            'comment' => 'Bought as a repeat order for family use. Very satisfied.',
                            'is_approved' => true,
                            'status' => 'approved',
                        ]
                    );
                    $product->recalculateRating();
                    $reviewCount++;
                }
            }
        }

        foreach ($services as $idx => $service) {
            $user = $demoUsers->get(($idx + 2) % $demoUsers->count());
            $isApproved = $idx < 12;
            $rating = [5, 5, 4, 5, 4][$idx % 5];

            Review::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'reviewable_type' => Service::class,
                    'reviewable_id' => $service->id,
                ],
                [
                    'rating' => $rating,
                    'title' => $positiveTitles[($idx + 3) % count($positiveTitles)],
                    'comment' => $comments[($idx + 2) % count($comments)],
                    'is_approved' => $isApproved,
                    'status' => $isApproved ? 'approved' : 'pending',
                ]
            );
            $service->recalculateRating();
            $reviewCount++;
        }
    }
}
