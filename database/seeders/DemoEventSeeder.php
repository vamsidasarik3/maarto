<?php

namespace Database\Seeders;

use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\EventRequest;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoEventSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['Birthday Parties', 'birthday-party', 'Themed decor, magicians, hosts, and celebration acts for kids & milestone birthdays.', 'assets/images/events/birthdays.webp', 1],
            ['Weddings', 'weddings', 'Live wedding bands, sangeet choreographers, dhol teams, and reception photography.', 'assets/images/events/weddings.webp', 2],
            ['Engagements', 'engagements', 'Acoustic singers, candid photographers, and elegant ring-ceremony entertainment.', 'assets/images/events/weddings.webp', 3],
            ['House Parties', 'house-party', 'Intimate living-room live vocalists, DJs, and interactive entertainers at home.', 'assets/images/events/performers.webp', 4],
            ['Anniversary Celebrations', 'anniversary-celebrations', 'Romantic instrumentalists, couple hosts, and curated home celebration setups.', 'assets/images/events/weddings.webp', 5],
            ['Family Functions', 'family-function', 'Clean family comedy, traditional folk acts, and emcees for all age groups.', 'assets/images/events/performers.webp', 6],
            ['Corporate Events', 'corporate-events', 'Stand-up comedians, professional anchors, and live bands for team offsites.', 'assets/images/events/performers.webp', 7],
            ['Private Events', 'private-events', 'Bespoke performer lineups tailored for private gatherings across Hyderabad.', 'assets/images/events/birthdays.webp', 8],
        ];

        $catIds = [];
        foreach ($categories as [$name, $slug, $desc, $img, $order]) {
            $catIds[$slug] = EventCategory::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'description' => $desc,
                    'image' => $img,
                    'banner_image' => $img,
                    'is_active' => true,
                    'display_order' => $order,
                ]
            )->id;
        }

        $performers = [
            ['Illusionist & Stage Magician', 'Magician', 'birthday-party', 'Close-up card tricks and stage magic for kids & family parties.', 'assets/images/events/birthdays.webp', 5500],
            ['Unplugged Bollywood & Telugu Singer', 'Professional Singer', 'house-party', 'Live acoustic vocalist performing soulful hits.', 'assets/images/events/performers.webp', 8500],
            ['Club & Sangeet DJ Pro', 'DJ', 'house-party', 'Custom party playlists with pro console and ambient lighting.', 'assets/images/events/performers.webp', 12000],
            ['Classical Kuchipudi & Bharatanatyam Artist', 'Classical Dancer', 'weddings', 'Graceful traditional dance recital for weddings and pujas.', 'assets/images/events/weddings.webp', 14000],
            ['Contemporary & Hip-Hop Dance Crew', 'Western Dancer', 'engagements', 'High-energy choreographed stage numbers for receptions.', 'assets/images/events/weddings.webp', 16000],
            ['Voice & Celebrity Mimicry Artist', 'Mimicry Artist', 'family-function', 'Clean family humor and iconic film voice impressions.', 'assets/images/events/performers.webp', 7000],
            ['4-Piece Live Fusion Music Band', 'Live Music Band', 'weddings', 'Full band with lead vocals, guitar, percussion, and keys.', 'assets/images/events/weddings.webp', 24000],
            ['Bilingual Event Anchor & Emcee', 'Anchor', 'corporate-events', 'Engaging host for games, ceremonies, and corporate galas.', 'assets/images/events/birthdays.webp', 9500],
            ['Clean Stand-up Comedian', 'Stand-up Comedian', 'corporate-events', 'Relatable observational comedy tailored for private audiences.', 'assets/images/events/performers.webp', 15000],
            ['Candid Wedding & Event Photographer', 'Wedding Photographer', 'weddings', 'Full coverage with edited digital gallery delivery.', 'assets/images/events/weddings.webp', 18000],
            ['Rajasthani & Telangana Folk Troupe', 'Folk Performer', 'family-function', 'Vibrant traditional folk music and welcome troupe.', 'assets/images/events/weddings.webp', 13500],
            ['Flute & Violin Instrumental Duo', 'Instrumental Musician', 'anniversary-celebrations', 'Serene instrumental melodies for anniversaries and dinners.', 'assets/images/events/performers.webp', 9000],
            ['Bollywood Celebrity Lookalike Host', 'Celebrity Lookalike', 'private-events', 'Fun photo-op and surprise guest entrance act.', 'assets/images/events/birthdays.webp', 11000],
            ['Kids Balloon Art & Mascot Entertainer', 'Kids Entertainer', 'birthday-party', 'Balloon twisting, face painting, and interactive kids games.', 'assets/images/events/birthdays.webp', 4500],
            ['Sangeet & Family Dance Choreographer', 'Choreographer', 'engagements', 'Home rehearsal sessions and stage coordination.', 'assets/images/events/weddings.webp', 12500],
        ];

        $perfIds = [];
        foreach ($performers as $idx => [$name, $label, $catSlug, $desc, $img, $price]) {
            $perfIds[] = EventPerformer::updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'event_category_id' => $catIds[$catSlug] ?? null,
                    'category_label' => $label,
                    'description' => $desc,
                    'image' => $img,
                    'starting_price' => $price,
                    'is_active' => true,
                    'display_order' => $idx + 1,
                ]
            )->id;
        }

        $demoUsers = User::where('email', 'like', '%@maarto.in')->get();
        if ($demoUsers->isEmpty()) {
            return;
        }

        $statuses = ['pending', 'contacted', 'discussion_in_progress', 'quotation_shared', 'awaiting_confirmation', 'confirmed', 'cancelled', 'pending', 'contacted', 'confirmed'];
        $areas = ['Madhapur', 'Gachibowli', 'Kukatpally', 'LB Nagar', 'Jubilee Hills', 'Kondapur', 'Dilsukhnagar', 'Ameerpet', 'Miyapur', 'Uppal'];
        $catList = array_values($catIds);

        for ($i = 0; $i < 10; $i++) {
            $reqNum = sprintf('MRT-EVT-DEMO-%03d', $i + 1);
            $user = $demoUsers[$i % $demoUsers->count()];

            $req = EventRequest::updateOrCreate(
                ['request_number' => $reqNum],
                [
                    'user_id' => $user->id,
                    'event_category_id' => $catList[$i % count($catList)],
                    'customer_name' => $user->name,
                    'mobile_number' => $user->phone ?: '+919876501234',
                    'email' => $user->email,
                    'event_date' => now()->addDays(7 + ($i * 4))->toDateString(),
                    'preferred_time' => $i % 2 === 0 ? '6:30 PM - 9:30 PM' : '11:30 AM - 2:30 PM',
                    'budget_min' => 15000 + ($i * 2500),
                    'budget_max' => 30000 + ($i * 5000),
                    'guest_count' => 35 + ($i * 15),
                    'address' => "[DEMO] Celebration Lawn {$areas[$i]}",
                    'landmark' => 'Near Main Circle',
                    'city' => 'Hyderabad',
                    'postal_code' => '5000' . (30 + $i),
                    'additional_requirements' => 'Demo event enquiry record for showcase.',
                    'status' => $statuses[$i],
                    'admin_notes' => '[DEMO] Coordinator follow-up note.',
                ]
            );

            $req->performers()->sync([
                $perfIds[$i % count($perfIds)],
                $perfIds[($i + 3) % count($perfIds)],
            ]);
        }
    }
}
