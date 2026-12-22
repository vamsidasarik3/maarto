<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\HomepageSection;
use Illuminate\Database\Seeder;

class DemoBannerSeeder extends Seeder
{
    public function run(): void
    {
        $banners = [
            ['Welcome to Maarto', 'Verified home services, live event acts, and everyday essentials across Hyderabad.', 'Explore Services', '/browse?type=services', 'assets/images/hero-indian-home.jpg', 'homepage_hero', 1],
            ['Home Essentials', 'Curated cleaning, kitchen, and home living products delivered fast.', 'Shop Products', '/browse?type=products', 'assets/images/services/home-cleaning.jpg', 'homepage_promo', 2],
            ['Special Weekend Offers', 'Save up to 20% with demo coupons on home care and appliances.', 'View Offers', '/browse?type=products', 'assets/images/services/appliance-repair.jpg', 'homepage_promo', 3],
            ['Home Services', 'AC jet wash, plumbing, electrical, and deep cleaning at upfront prices.', 'Book Service', '/browse?type=services', 'assets/images/services/ac-repair.jpg', 'homepage_promo', 4],
            ['Birthday Celebrations', 'Book magicians, hosts, and decor coordinators for unforgettable birthdays.', 'Plan Birthday', '/events/birthday-party', 'assets/images/events/birthdays.jpg', 'homepage_promo', 5],
            ['Wedding Events', 'Live bands, sangeet choreographers, and candid photographers.', 'Explore Weddings', '/events/weddings', 'assets/images/events/weddings.jpg', 'homepage_promo', 6],
            ['Beauty at Home', 'Salon grooming and skincare rituals at your doorstep.', 'Explore Beauty', '/categories/beauty-services', 'assets/images/services/home-cleaning.jpg', 'homepage_promo', 7],
            ['New Arrivals', 'Fresh lifestyle, electronics, and smart home additions in our catalog.', 'Shop New', '/browse?type=products&sort=newest', 'assets/images/services/painting.jpg', 'homepage_promo', 8],
        ];

        foreach ($banners as [$title, $subtitle, $cta, $url, $img, $placement, $order]) {
            Banner::updateOrCreate(
                ['title' => $title],
                [
                    'subtitle' => $subtitle,
                    'cta_text' => $cta,
                    'cta_url' => $url,
                    'image' => $img,
                    'placement' => $placement,
                    'sort_order' => $order,
                    'is_active' => true,
                ]
            );
        }

        $sections = [
            ['Popular Categories', 'featured_categories', 'Browse trusted home service & shopping categories.', 1],
            ['Featured Services', 'featured_services', 'Most-booked doorstep services across Hyderabad.', 2],
            ['Featured Products', 'featured_products', 'Curated home essentials with transparent pricing.', 3],
            ['Trending Now', 'trending', 'Popular picks loved by customers this week.', 4],
            ['New Arrivals', 'new_arrivals', 'Latest additions across electronics and home care.', 5],
        ];

        foreach ($sections as [$title, $type, $subtitle, $order]) {
            HomepageSection::updateOrCreate(
                ['type' => $type],
                [
                    'title' => $title,
                    'subtitle' => $subtitle,
                    'sort_order' => $order,
                    'is_active' => true,
                ]
            );
        }
    }
}
