<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        Banner::firstOrCreate(
            ['title' => 'Home services, booked in seconds.'],
            [
                'subtitle' => 'From deep home cleaning and AC repair to plumbing, electrical, and painting — Maarto connects you with verified professionals at transparent upfront prices.',
                'cta_text' => 'Explore Services',
                'cta_url' => '/browse',
                'placement' => 'homepage_hero',
                'sort_order' => 1,
                'is_active' => true,
            ]
        );

        $categories = [
            ['name' => 'Home Cleaning', 'slug' => 'home-cleaning', 'icon' => 'fa-broom', 'sort_order' => 1, 'description' => 'Deep home cleaning, kitchen degreasing, and bathroom sanitization.'],
            ['name' => 'Plumbing', 'slug' => 'plumbing', 'icon' => 'fa-faucet-drip', 'sort_order' => 2, 'description' => 'Tap repair, pipe leakage fixes, and bathroom fittings.'],
            ['name' => 'Electrical Work', 'slug' => 'electrical-work', 'icon' => 'fa-bolt', 'sort_order' => 3, 'description' => 'Switchboard repair, ceiling fan installation, and wiring checks.'],
            ['name' => 'AC Repair', 'slug' => 'ac-repair', 'icon' => 'fa-snowflake', 'sort_order' => 4, 'description' => 'Split & window AC servicing, jet-pump cleaning, and gas refill.'],
            ['name' => 'Painting', 'slug' => 'painting', 'icon' => 'fa-paint-roller', 'sort_order' => 5, 'description' => 'Interior wall painting, waterproofing, and texture finishes.'],
            ['name' => 'Appliance Repair', 'slug' => 'appliance-repair', 'icon' => 'fa-screwdriver-wrench', 'sort_order' => 6, 'description' => 'Washing machine, refrigerator, microwave, and RO purifier service.'],
            ['name' => 'Home Maintenance', 'slug' => 'home-maintenance', 'icon' => 'fa-hammer', 'sort_order' => 7, 'description' => 'Carpentry, door locks, modular fittings, and general repairs.'],
            ['name' => 'Moving Services', 'slug' => 'moving-services', 'icon' => 'fa-truck-fast', 'sort_order' => 8, 'description' => 'Local home shifting, packing, and furniture assembly.'],
        ];

        $catModels = [];
        foreach ($categories as $cat) {
            $catModels[$cat['slug']] = Category::firstOrCreate(
                ['slug' => $cat['slug']],
                array_merge($cat, ['is_active' => true, 'is_featured' => true])
            );
        }

        $subDeep = Category::firstOrCreate(
            ['slug' => 'deep-cleaning'],
            [
                'parent_id' => $catModels['home-cleaning']->id,
                'name' => 'Deep Cleaning',
                'description' => 'Full apartment and villa deep cleaning.',
                'icon' => 'fa-sparkles',
                'sort_order' => 1,
                'is_active' => true,
            ]
        );

        Service::firstOrCreate(
            ['slug' => 'full-home-deep-cleaning'],
            [
                'category_id' => $catModels['home-cleaning']->id,
                'subcategory_id' => $subDeep->id,
                'title' => 'Full Home Deep Cleaning',
                'short_description' => 'Complete living room, bedroom, kitchen, and bathroom deep sanitization.',
                'description' => 'Trained cleaning crew with eco-safe disinfectants, vacuuming, and floor scrubbing.',
                'starting_price' => 2499.00,
                'duration_minutes' => 240,
                'included_features' => ['Floor machine scrubbing', 'Kitchen chimney & stove exterior', 'Bathroom descaling'],
                'addons' => ['Balcony pressure wash', 'Sofa shampooing'],
                'is_featured' => true,
                'is_trending' => true,
                'is_active' => true,
            ]
        );

        Service::firstOrCreate(
            ['slug' => 'split-ac-jet-service'],
            [
                'category_id' => $catModels['ac-repair']->id,
                'title' => 'Split AC Foam-Jet Service',
                'short_description' => 'High-pressure indoor & outdoor unit wash for peak cooling efficiency.',
                'description' => 'Includes filter cleaning, drain pipe flush, cooling coil wash, and airflow check.',
                'starting_price' => 599.00,
                'duration_minutes' => 60,
                'included_features' => ['Indoor cooling coil wash', 'Outdoor condenser cleaning', 'Thermostat check'],
                'addons' => ['Anti-rust coil coat'],
                'is_featured' => true,
                'is_trending' => true,
                'is_active' => true,
            ]
        );

        Service::firstOrCreate(
            ['slug' => 'tap-and-leak-repair'],
            [
                'category_id' => $catModels['plumbing']->id,
                'title' => 'Tap & Pipe Leak Repair',
                'short_description' => 'Quick inspection and repair of dripping taps, sink traps, and pipe joints.',
                'description' => 'Experienced plumber visit with standard sealing washers and inspection.',
                'starting_price' => 249.00,
                'duration_minutes' => 45,
                'included_features' => ['Leak source inspection', 'Washer/seal replacement'],
                'addons' => ['New mixer tap installation'],
                'is_featured' => true,
                'is_active' => true,
            ]
        );

        Product::firstOrCreate(
            ['slug' => 'eco-surface-cleaner-kit'],
            [
                'category_id' => $catModels['home-cleaning']->id,
                'sku' => 'MRT-CLN-001',
                'title' => 'Eco Surface & Floor Cleaner Kit',
                'short_description' => 'Plant-based multi-surface & floor disinfectant pack (2 x 1L).',
                'description' => 'Safe for marble, granite, tile, and pet-friendly homes.',
                'price' => 499.00,
                'compare_at_price' => 649.00,
                'stock_qty' => 50,
                'specifications' => ['Volume: 2 x 1000 ml', 'Fragrance: Lemongrass'],
                'variants' => ['2L Value Pack', '5L Refill Can'],
                'is_featured' => true,
                'is_active' => true,
            ]
        );
    }
}
