<?php

namespace Database\Seeders;

use App\Models\EventBanner;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use Illuminate\Database\Seeder;

class EventModuleSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Birthday Party',
                'slug' => 'birthday-party',
                'description' => 'Themed decor, hosts, magicians, photography, and entertainment tailored for kids and milestone birthdays.',
                'image' => 'assets/images/events/birthdays.webp',
                'banner_image' => 'assets/images/events/birthdays.webp',
                'display_order' => 1,
            ],
            [
                'name' => 'Wedding & Engagement',
                'slug' => 'wedding-engagement',
                'description' => 'Live acoustic ensembles, sangeet choreographers, emcees, and curated celebration acts.',
                'image' => 'assets/images/events/weddings.webp',
                'banner_image' => 'assets/images/events/weddings.webp',
                'display_order' => 2,
            ],
            [
                'name' => 'House Party',
                'slug' => 'house-party',
                'description' => 'Intimate living-room live singers, DJs, and interactive performers for memorable evenings at home.',
                'image' => 'assets/images/events/performers.webp',
                'banner_image' => 'assets/images/events/performers.webp',
                'display_order' => 3,
            ],
            [
                'name' => 'Family Function',
                'slug' => 'family-function',
                'description' => 'Traditional music, family-friendly hosts, and celebration coordination for anniversaries and reunions.',
                'image' => 'assets/images/events/weddings.webp',
                'banner_image' => 'assets/images/events/weddings.webp',
                'display_order' => 4,
            ],
            [
                'name' => 'Private Events',
                'slug' => 'private-events',
                'description' => 'Custom-curated performers, bands, and celebration setups for corporate mixers and private gatherings.',
                'image' => 'assets/images/events/performers.webp',
                'banner_image' => 'assets/images/events/performers.webp',
                'display_order' => 5,
            ],
        ];

        $categoryMap = [];
        foreach ($categories as $cat) {
            $record = EventCategory::updateOrCreate(
                ['slug' => $cat['slug']],
                array_merge($cat, ['is_active' => true])
            );
            $categoryMap[$cat['slug']] = $record->id;
        }

        EventBanner::updateOrCreate(
            ['title' => 'Curated Live Performers for Every Celebration'],
            [
                'subtitle' => 'Select your favourite entertainers, share your event date and venue, and get a tailored callback from the Maarto Events team.',
                'image' => 'assets/images/events/weddings.webp',
                'mobile_image' => 'assets/images/events/weddings.webp',
                'button_text' => 'Plan Your Event',
                'button_link' => '#event-categories',
                'is_active' => true,
                'display_order' => 1,
            ]
        );

        EventBanner::updateOrCreate(
            ['title' => 'Weekend Birthday & House Party Packages'],
            [
                'subtitle' => 'Combine a magician, host, or live acoustic singer for seamless home celebrations.',
                'image' => 'assets/images/events/birthdays.webp',
                'mobile_image' => 'assets/images/events/birthdays.webp',
                'button_text' => 'Explore Birthday Acts',
                'button_link' => '/events/birthday-party',
                'is_active' => true,
                'display_order' => 2,
            ]
        );

        $performers = [
            [
                'name' => 'Illusionist & Stage Magician',
                'slug' => 'illusionist-stage-magician',
                'event_category_id' => $categoryMap['birthday-party'] ?? null,
                'category_label' => 'Magician',
                'description' => 'Interactive close-up magic and stage illusions ideal for kids birthdays and family gatherings.',
                'image' => 'assets/images/events/birthdays.webp',
                'starting_price' => 5500,
                'display_order' => 1,
            ],
            [
                'name' => 'Acoustic Live Vocalist',
                'slug' => 'acoustic-live-vocalist',
                'event_category_id' => $categoryMap['house-party'] ?? null,
                'category_label' => 'Singer',
                'description' => 'Soulful Hindi, Telugu, and English unplugged melodies for house parties and intimate dinners.',
                'image' => 'assets/images/events/performers.webp',
                'starting_price' => 8500,
                'display_order' => 2,
            ],
            [
                'name' => 'Contemporary & Folk Dance Troupe',
                'slug' => 'contemporary-folk-dance-troupe',
                'event_category_id' => $categoryMap['wedding-engagement'] ?? null,
                'category_label' => 'Dancer',
                'description' => 'High-energy choreographed performances for sangeet nights, receptions, and milestone functions.',
                'image' => 'assets/images/events/weddings.webp',
                'starting_price' => 14000,
                'display_order' => 3,
            ],
            [
                'name' => 'Comedy & Mimicry Entertainer',
                'slug' => 'comedy-mimicry-entertainer',
                'event_category_id' => $categoryMap['family-function'] ?? null,
                'category_label' => 'Mimicry Artist',
                'description' => 'Clean family comedy, voice impressions, and crowd engagement for all age groups.',
                'image' => 'assets/images/events/performers.webp',
                'starting_price' => 7000,
                'display_order' => 4,
            ],
            [
                'name' => 'Celebrity Emcee & Character Actor',
                'slug' => 'celebrity-emcee-character-actor',
                'event_category_id' => $categoryMap['private-events'] ?? null,
                'category_label' => 'Actor',
                'description' => 'Charismatic event anchor and theatrical performer to host games and keep guests engaged.',
                'image' => 'assets/images/events/birthdays.webp',
                'starting_price' => 9500,
                'display_order' => 5,
            ],
            [
                'name' => 'Club & Wedding DJ Setup',
                'slug' => 'club-wedding-dj-setup',
                'event_category_id' => $categoryMap['house-party'] ?? null,
                'category_label' => 'DJ',
                'description' => 'Custom Bollywood, Tollywood, and house playlists with pro console and party lighting.',
                'image' => 'assets/images/events/performers.webp',
                'starting_price' => 12000,
                'display_order' => 6,
            ],
            [
                'name' => '4-Piece Live Music Band',
                'slug' => '4-piece-live-music-band',
                'event_category_id' => $categoryMap['wedding-engagement'] ?? null,
                'category_label' => 'Music Band',
                'description' => 'Full live band with vocals, guitar, percussion, and keyboards for weddings and private events.',
                'image' => 'assets/images/events/weddings.webp',
                'starting_price' => 24000,
                'display_order' => 7,
            ],
        ];

        foreach ($performers as $perf) {
            EventPerformer::updateOrCreate(
                ['slug' => $perf['slug']],
                array_merge($perf, ['is_active' => true])
            );
        }
    }
}
