<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Service;
use Illuminate\Database\Seeder;

class DemoServiceSeeder extends Seeder
{
    public function run(): void
    {
        $catMap = Category::pluck('id', 'slug');

        $services = [
            ['home-cleaning', 'Full Home Deep Cleaning', 'full-home-deep-cleaning', 2499, 240, 'assets/images/services/home-cleaning.webp', ['Kitchen degreasing', 'Bathroom descaling', 'Floor scrubbing'], ['Balcony pressure wash', 'Sofa shampooing']],
            ['home-cleaning', 'Kitchen & Chimney Deep Clean', 'kitchen-chimney-deep-clean', 1199, 120, 'assets/images/services/home-cleaning.webp', ['Chimney filter soak', 'Stove & tile degreasing'], ['Oven interior sanitize']],
            ['plumbing', 'Tap & Pipe Leak Repair', 'tap-and-leak-repair', 249, 45, 'assets/images/services/plumbing.webp', ['Leak source inspection', 'Washer/seal replacement'], ['New mixer tap installation']],
            ['plumbing', 'Overhead Tank & Motor Plumbing', 'overhead-tank-motor-plumbing', 799, 90, 'assets/images/services/plumbing.webp', ['Valve check', 'Float switch setup'], ['Pipe insulation wrap']],
            ['electrical-work', 'Switchboard & MCB Repair', 'switchboard-mcb-repair', 299, 45, 'assets/images/services/electrical-work.webp', ['Load & earthing test', 'Faulty socket replacement'], ['New regulator install']],
            ['electrical-work', 'Ceiling Fan & Chandelier Install', 'ceiling-fan-chandelier-install', 449, 60, 'assets/images/services/electrical-work.webp', ['Safe bracket mounting', 'Wiring & balance check'], ['Old fan uninstallation']],
            ['ac-repair', 'Split AC Foam-Jet Service', 'split-ac-jet-service', 599, 60, 'assets/images/services/ac-repair.webp', ['Indoor coil foam wash', 'Outdoor condenser wash'], ['Anti-rust coil coat']],
            ['ac-repair', 'AC Gas Refill & Cooling Check', 'ac-gas-refill-cooling-check', 2199, 90, 'assets/images/services/ac-repair.webp', ['Nitrogen leak test', 'Refrigerant top-up'], ['Drain pipe replacement']],
            ['painting', '1BHK Interior Fresh Paint', '1bhk-interior-fresh-paint', 4999, 300, 'assets/images/services/painting.webp', ['Putty touch-up', '2 coats washable emulsion'], ['Ceiling accent coat']],
            ['painting', 'Exterior Damp-Proof Coating', 'exterior-damp-proof-coating', 3499, 240, 'assets/images/services/painting.webp', ['Crack filling', 'Waterproof primer seal'], ['Anti-fungal topcoat']],
            ['appliance-repair', 'Washing Machine Repair & Service', 'washing-machine-repair-service', 499, 60, 'assets/images/services/appliance-repair.webp', ['Drum & motor diagnostics', 'Inlet valve clean'], ['Descaling powder wash']],
            ['appliance-repair', 'RO Water Purifier Filter Service', 'ro-water-purifier-service', 699, 60, 'assets/images/services/appliance-repair.webp', ['TDS & pressure test', 'Sediment & carbon clean'], ['RO membrane replacement']],
            ['beauty-services', 'Glow Facial & Skincare Ritual', 'glow-facial-skincare-ritual', 1299, 75, 'assets/images/services/home-cleaning.webp', ['Cleanse & exfoliate', 'Vitamin-C mask'], ['Under-eye collagen patch']],
            ['beauty-services', 'Full Body Waxing & Threading', 'full-body-waxing-threading', 999, 90, 'assets/images/services/home-cleaning.webp', ['Rica roll-on wax', 'Soothing aloe gel'], ['Eyebrow & upper-lip threading']],
            ['salon-at-home', 'Men Haircut & Beard Grooming', 'men-haircut-beard-grooming', 399, 45, 'assets/images/services/home-maintenance.webp', ['Precision haircut', 'Beard trim & hot towel'], ['Relaxing head massage']],
            ['salon-at-home', 'Women Hair Spa & Blowdry', 'women-hair-spa-blowdry', 1099, 75, 'assets/images/services/home-maintenance.webp', ['Deep nourishing mask', 'Steam & blowdry'], ['Split-end trim']],
            ['pest-control', 'Complete Cockroach & Ant Control', 'complete-cockroach-ant-control', 899, 60, 'assets/images/services/home-cleaning.webp', ['Odorless gel baiting', 'Kitchen & drain spray'], ['30-day follow-up check']],
            ['pest-control', 'Termite Wood & Wall Treatment', 'termite-wood-wall-treatment', 2499, 150, 'assets/images/services/home-cleaning.webp', ['Drill-fill-seal barrier', 'Wardrobe spray'], ['1-year protection certificate']],
            ['home-maintenance', 'Carpentry & Door Lock Repair', 'carpentry-door-lock-repair', 349, 45, 'assets/images/services/home-maintenance.webp', ['Hinge & latch alignment', 'Smart lock fitting'], ['Door closer installation']],
            ['home-maintenance', 'Modular Wardrobe & Shelf Assembly', 'modular-wardrobe-shelf-assembly', 749, 90, 'assets/images/services/home-maintenance.webp', ['Level & anchor mounting', 'Drawer channel tuning'], ['Wall TV bracket mount']],
        ];

        foreach ($services as $idx => [$catSlug, $title, $slug, $price, $duration, $img, $features, $addons]) {
            Service::updateOrCreate(
                ['slug' => $slug],
                [
                    'category_id' => $catMap[$catSlug] ?? $catMap->first(),
                    'title' => $title,
                    'short_description' => "Verified {$title} at transparent upfront pricing across Hyderabad.",
                    'description' => "Professional {$title} performed by background-checked Maarto specialists with sanitized tools.",
                    'image' => $img,
                    'starting_price' => $price,
                    'duration_minutes' => $duration,
                    'included_features' => $features,
                    'addons' => $addons,
                    'is_featured' => $idx < 8,
                    'is_trending' => $idx % 2 === 0,
                    'is_active' => true,
                ]
            );
        }
    }
}
