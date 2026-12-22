<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoProductSeeder extends Seeder
{
    public function run(): void
    {
        $brandNames = ['Maarto Essentials', 'Philips Home', 'Prestige Kitchen', 'UrbanCraft', 'FitPulse', 'PureBotanics'];
        $brands = [];
        foreach ($brandNames as $bName) {
            $brands[$bName] = Brand::firstOrCreate(
                ['slug' => Str::slug($bName)],
                ['name' => $bName, 'is_active' => true]
            )->id;
        }

        // 40 verified HTTP 200 Unsplash images
        $images = [
            'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1546868871-7041f2a55e12?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1588872657578-7efd1f1555ed?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1593642632559-0c6d3fc62b89?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1527864550417-7fd91fc51a46?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1526170375885-4d8ecf77b99f?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1586023492125-27b2c045efd7?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1555041469-a586c61ea9bc?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1540574163026-643ea20ade25?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1507473885765-e6ed057f782c?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1556909114-f6e7ad7d3136?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1556910103-1c02745aae4d?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1514228742587-6b1558fcca3d?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1585515320310-259814833e62?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1585386959984-a4155224a1ad?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1556228578-0d85b1a4d571?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1596462502278-27bfdc403348?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1571781926291-c477ebfd024b?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1608248597279-f99d160bfcbc?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1572635196237-14b3f281503f?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1584917865442-de89df76afd3?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1583743814966-8936f5b7be1a?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1591047139829-d91aecb6caea?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1560343090-f0409e92791a?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1549465220-1a8b9238cd48?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1513885535751-8b9238bd345a?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1512909006721-3d6018887383?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1517649763962-0c623066013b?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1517836357463-d25dfeac3438?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1584735935682-2f2b69dff9d2?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1574269909862-7e1d70bb8078?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1570222094114-d054a817e56b?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1515488042361-ee00e0ddd4e4?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1566576912321-d58ddd7a6088?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1596461404969-9ae70f2830c1?auto=format&fit=crop&w=700&q=80',
            'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?auto=format&fit=crop&w=700&q=80',
        ];

        $catalog = [
            // Electronics
            ['electronics', 'Wireless ANC Headphones', 2999, 3999, 18, ['Matte Black', 'Midnight Blue'], 'Philips Home', 0],
            ['electronics', 'AMOLED Fitness Smartwatch', 3499, 4499, 18, ['42mm Black', '46mm Silver'], 'Philips Home', 1],
            ['electronics', 'Minimalist Analog Smart Band', 1899, 2499, 18, ['Charcoal', 'Teal'], 'Philips Home', 2],
            ['electronics', 'Ergonomic Wireless Mouse', 899, 1199, 18, ['Graphite', 'Pearl White'], 'UrbanCraft', 5],
            // Home & Living
            ['home-and-living', 'Nordic Lounge Accent Chair', 6999, 8999, 18, ['Teal Velvet', 'Warm Beige'], 'UrbanCraft', 8],
            ['home-and-living', '3-Seater Linen Living Sofa', 18999, 22999, 18, ['Olive', 'Sandstone'], 'UrbanCraft', 9],
            ['home-and-living', 'Tufted Cotton Throw Cushion Set', 1299, 1699, 12, ['Set of 2', 'Set of 4'], 'Maarto Essentials', 10],
            ['home-and-living', 'Warm LED Bedside Table Lamp', 1499, 1999, 18, ['Warm White', 'Brass Finish'], 'UrbanCraft', 11],
            // Kitchen & Dining
            ['kitchen-and-dining', 'Non-Stick Cookware 5-Piece Set', 2799, 3499, 12, ['Granite Grey', 'Copper'], 'Prestige Kitchen', 12],
            ['kitchen-and-dining', 'Modular Spice & Jar Organizer', 799, 999, 12, ['6-Jar Set', '12-Jar Set'], 'Prestige Kitchen', 13],
            ['kitchen-and-dining', 'Handcrafted Ceramic Coffee Mug Pair', 599, 799, 12, ['Sage Green', 'Cream'], 'UrbanCraft', 14],
            ['kitchen-and-dining', 'Electric Nutri-Blend Mixer 600W', 2499, 3199, 18, ['2 Jars', '3 Jars'], 'Prestige Kitchen', 15],
            // Beauty & Personal Care
            ['beauty-and-personal-care', 'Botanical Daily Glow Serum', 699, 899, 18, ['30ml', '50ml'], 'PureBotanics', 16],
            ['beauty-and-personal-care', 'Hydrating Aloe & Tea Tree Kit', 1199, 1499, 18, ['Normal Skin', 'Oily Skin'], 'PureBotanics', 17],
            ['beauty-and-personal-care', 'Mineral Matte Makeup Palette', 1399, 1799, 18, ['Warm Nude', 'Rose'], 'PureBotanics', 18],
            ['beauty-and-personal-care', 'Vitamin C Cleansing Foam', 449, 599, 18, ['150ml', '250ml'], 'PureBotanics', 19],
            // Fashion & Accessories
            ['fashion-and-accessories', 'UV400 Polarized Classic Sunglasses', 999, 1399, 18, ['Tortoise', 'Jet Black'], 'UrbanCraft', 21],
            ['fashion-and-accessories', 'Lightweight Knit Running Sneakers', 2299, 2999, 12, ['UK 8', 'UK 9', 'UK 10'], 'FitPulse', 22],
            ['fashion-and-accessories', 'Vegan Leather Everyday Tote Bag', 1699, 2199, 18, ['Tan', 'Espresso'], 'UrbanCraft', 23],
            ['fashion-and-accessories', 'Combed Cotton Crew T-Shirt Pack', 899, 1199, 5, ['M', 'L', 'XL'], 'UrbanCraft', 24],
            // Gifts
            ['gifts', 'Festive Luxury Gift Hamper Box', 1499, 1899, 12, ['Classic Ribbon', 'Gold Foil'], 'Maarto Essentials', 28],
            ['gifts', 'Artisan Scented Soy Candle Trio', 899, 1199, 12, ['Vanilla & Oud', 'Lavender'], 'PureBotanics', 29],
            ['gifts', 'Personalized Celebration Keepsake Box', 1099, 1499, 12, ['Standard', 'Deluxe'], 'Maarto Essentials', 30],
            ['gifts', 'Commuter Laptop & Gift Backpack', 1799, 2399, 18, ['20L Navy', '24L Charcoal'], 'UrbanCraft', 25],
            // Sports & Fitness
            ['sports-and-fitness', 'High-Density 6mm Yoga & Workout Mat', 799, 1099, 12, ['Teal', 'Charcoal'], 'FitPulse', 31],
            ['sports-and-fitness', 'Neoprene Hex Dumbbell Pair (2x5kg)', 1699, 2199, 12, ['2x3kg', '2x5kg'], 'FitPulse', 32],
            ['sports-and-fitness', '5-Level Resistance Loop Band Set', 549, 799, 12, ['Standard', 'Heavy Pro'], 'FitPulse', 33],
            ['sports-and-fitness', 'Insulated Steel Sports Bottle 1L', 649, 899, 18, ['Matte Teal', 'Black'], 'FitPulse', 27],
            // Home Appliances
            ['home-appliances', 'Cordless Stick Vacuum Cleaner', 7999, 9999, 18, ['Standard', 'Pro HEPA'], 'Philips Home', 34],
            ['home-appliances', 'True HEPA Room Air Purifier', 8499, 10499, 18, ['250 sq.ft', '450 sq.ft'], 'Philips Home', 35],
            ['home-appliances', 'Rapid Boil 1.8L Steel Kettle', 1299, 1699, 18, ['1.5L', '1.8L'], 'Prestige Kitchen', 36],
            ['home-appliances', 'Steam Garment & Shirt Iron', 1599, 1999, 18, ['1600W', '2000W'], 'Philips Home', 3],
            // Baby & Kids
            ['baby-and-kids', 'Wooden Montessori Learning Blocks', 899, 1199, 12, ['36 Pieces', '60 Pieces'], 'Maarto Essentials', 37],
            ['baby-and-kids', 'Soft Plush Activity Play Set', 1299, 1699, 12, ['Pastel', 'Bright'], 'Maarto Essentials', 38],
            ['baby-and-kids', 'Kids Creative Art & Craft Kit', 649, 899, 12, ['Starter', 'Deluxe'], 'Maarto Essentials', 39],
            ['baby-and-kids', 'Organic Cotton Baby Nursery Blanket', 799, 999, 5, ['Mint', 'Butter Yellow'], 'Maarto Essentials', 20],
            // Lifestyle
            ['lifestyle', 'Minimalist Daily Planner & Journal', 499, 699, 12, ['Hardcover A5', 'Dot Grid'], 'UrbanCraft', 40],
            ['lifestyle', 'All-Weather Commuter Windbreaker', 1999, 2599, 12, ['M', 'L', 'XL'], 'UrbanCraft', 26],
            ['lifestyle', 'Compact Mirrorless Travel Camera Bag', 1499, 1899, 18, ['Small', 'Medium'], 'UrbanCraft', 7],
            ['lifestyle', 'Smart Home Aluminum Laptop Stand', 1199, 1599, 18, ['Silver', 'Space Grey'], 'Philips Home', 6],
        ];

        $catMap = Category::pluck('id', 'slug');

        foreach ($catalog as $idx => [$catSlug, $title, $price, $comparePrice, $taxRate, $variants, $brandName, $imgIdx]) {
            $sku = sprintf('MRT-DEMO-P%03d', $idx + 1);
            $slug = Str::slug($title);

            Product::updateOrCreate(
                ['sku' => $sku],
                [
                    'category_id' => $catMap[$catSlug] ?? $catMap->first(),
                    'brand_id' => $brands[$brandName] ?? null,
                    'title' => $title,
                    'slug' => $slug,
                    'short_description' => "{$title} — curated demo home & lifestyle product by {$brandName}.",
                    'description' => "{$title} crafted for modern Indian homes. Demo catalog record with verified specifications and multi-variant support.",
                    'image' => $images[$imgIdx],
                    'price' => $price,
                    'compare_at_price' => $comparePrice,
                    'tax_rate' => $taxRate,
                    'stock_qty' => 15 + (($idx * 7) % 60),
                    'specifications' => [
                        'Brand: ' . $brandName,
                        'Warranty: 1 Year Standard',
                        'Origin: Demo Catalog',
                    ],
                    'variants' => $variants,
                    'is_featured' => $idx < 12,
                    'is_trending' => $idx % 3 === 0,
                    'is_recommended' => $idx % 4 === 0,
                    'is_new_arrival' => $idx >= 28,
                    'is_active' => true,
                ]
            );
        }
    }
}
