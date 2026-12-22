<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class DemoCategorySeeder extends Seeder
{
    public function run(): void
    {
        $productCategories = [
            ['name' => 'Electronics', 'slug' => 'electronics', 'icon' => 'fa-plug', 'sort_order' => 11, 'description' => 'Smart home gadgets, audio accessories, and everyday electronics.'],
            ['name' => 'Home & Living', 'slug' => 'home-and-living', 'icon' => 'fa-couch', 'sort_order' => 12, 'description' => 'Decor, cushions, organizers, and living room essentials.'],
            ['name' => 'Kitchen & Dining', 'slug' => 'kitchen-and-dining', 'icon' => 'fa-utensils', 'sort_order' => 13, 'description' => 'Cookware, storage containers, and modern kitchen tools.'],
            ['name' => 'Beauty & Personal Care', 'slug' => 'beauty-and-personal-care', 'icon' => 'fa-spa', 'sort_order' => 14, 'description' => 'Skincare, grooming kits, and bath essentials.'],
            ['name' => 'Fashion & Accessories', 'slug' => 'fashion-and-accessories', 'icon' => 'fa-bag-shopping', 'sort_order' => 15, 'description' => 'Everyday bags, watches, footwear, and wardrobe staples.'],
            ['name' => 'Gifts', 'slug' => 'gifts', 'icon' => 'fa-gift', 'sort_order' => 16, 'description' => 'Curated gift hampers, candles, and celebration keepsakes.'],
            ['name' => 'Sports & Fitness', 'slug' => 'sports-and-fitness', 'icon' => 'fa-dumbbell', 'sort_order' => 17, 'description' => 'Home workout mats, resistance bands, and fitness gear.'],
            ['name' => 'Home Appliances', 'slug' => 'home-appliances', 'icon' => 'fa-blender', 'sort_order' => 18, 'description' => 'Compact blenders, vacuums, air purifiers, and kettles.'],
            ['name' => 'Baby & Kids', 'slug' => 'baby-and-kids', 'icon' => 'fa-baby', 'sort_order' => 19, 'description' => 'Safe toys, kids organizers, and gentle baby care.'],
            ['name' => 'Lifestyle', 'slug' => 'lifestyle', 'icon' => 'fa-sun', 'sort_order' => 20, 'description' => 'Travel bottles, desk accessories, and daily lifestyle picks.'],
        ];

        foreach ($productCategories as $cat) {
            Category::updateOrCreate(
                ['slug' => $cat['slug']],
                array_merge($cat, [
                    'image_alt' => $cat['name'],
                    'is_active' => true,
                    'is_featured' => true,
                ])
            );
        }

        $serviceCategories = [
            ['name' => 'Home Cleaning', 'slug' => 'home-cleaning', 'icon' => 'fa-broom', 'image' => 'assets/images/categories/home-cleaning.webp', 'sort_order' => 1, 'description' => 'Deep home cleaning, kitchen degreasing, and bathroom sanitization.'],
            ['name' => 'Plumbing', 'slug' => 'plumbing', 'icon' => 'fa-faucet-drip', 'image' => 'assets/images/categories/plumbing.webp', 'sort_order' => 2, 'description' => 'Tap repair, pipe leakage fixes, and bathroom fittings.'],
            ['name' => 'Electrical Repairs', 'slug' => 'electrical-work', 'icon' => 'fa-bolt', 'image' => 'assets/images/categories/electrical-work.webp', 'sort_order' => 3, 'description' => 'Switchboard repair, ceiling fan installation, and wiring checks.'],
            ['name' => 'AC Services', 'slug' => 'ac-repair', 'icon' => 'fa-snowflake', 'image' => 'assets/images/categories/ac-repair.webp', 'sort_order' => 4, 'description' => 'Split & window AC servicing, jet-pump cleaning, and gas refill.'],
            ['name' => 'Painting', 'slug' => 'painting', 'icon' => 'fa-paint-roller', 'image' => 'assets/images/categories/painting.webp', 'sort_order' => 5, 'description' => 'Interior wall painting, waterproofing, and texture finishes.'],
            ['name' => 'Appliance Repair', 'slug' => 'appliance-repair', 'icon' => 'fa-screwdriver-wrench', 'image' => 'assets/images/categories/appliance-repair.webp', 'sort_order' => 6, 'description' => 'Washing machine, refrigerator, microwave, and RO purifier service.'],
            ['name' => 'Beauty Services', 'slug' => 'beauty-services', 'icon' => 'fa-wand-magic-sparkles', 'image' => 'assets/images/categories/home-cleaning.webp', 'sort_order' => 7, 'description' => 'At-home facials, threading, waxing, and skincare rituals.'],
            ['name' => 'Salon at Home', 'slug' => 'salon-at-home', 'icon' => 'fa-scissors', 'image' => 'assets/images/categories/home-maintenance.webp', 'sort_order' => 8, 'description' => 'Haircut, styling, manicure, and grooming at your doorstep.'],
            ['name' => 'Pest Control', 'slug' => 'pest-control', 'icon' => 'fa-shield-virus', 'image' => 'assets/images/categories/home-cleaning.webp', 'sort_order' => 9, 'description' => 'Odorless cockroach, ant, termite, and mosquito control.'],
            ['name' => 'Home Maintenance', 'slug' => 'home-maintenance', 'icon' => 'fa-hammer', 'image' => 'assets/images/categories/home-maintenance.webp', 'sort_order' => 10, 'description' => 'Carpentry, door locks, modular fittings, and general repairs.'],
        ];

        foreach ($serviceCategories as $cat) {
            Category::updateOrCreate(
                ['slug' => $cat['slug']],
                array_merge($cat, [
                    'image_alt' => $cat['name'],
                    'is_active' => true,
                    'is_featured' => true,
                ])
            );
        }
    }
}
