<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class HeroMediaSettings
{
    public const CACHE_KEY = 'maarto_hero_media_settings';

    public const DEFAULTS = [
        'hero_video_enabled' => true,
        'hero_video_autoplay' => true,
        'hero_video_muted' => true,
        'hero_video_loop' => true,
        'hero_gallery_enabled' => true,
        'hero_gallery_max_active' => 4,
        'hero_gallery_interval_ms' => 4600,
        'hero_gallery_transition_ms' => 1050,
        'hero_gallery_transition_style' => 'focus_blur',
        // Right Promotional Banner (existing Hero Media Management module)
        'hero_promo_enabled' => true,
        'hero_promo_heading_primary' => 'Maarto',
        'hero_promo_heading_secondary' => 'Services',
        'hero_promo_subtitle' => '',
        'hero_promo_link_url' => '/browse?type=services',
        'hero_promo_image' => '',
        // Statistics Strip (DB-backed by default, zero hardcoded fake values)
        'hero_stats_enabled' => true,
        'hero_stat_1_enabled' => true,
        'hero_stat_1_label' => 'Categories',
        'hero_stat_1_source' => 'categories',
        'hero_stat_1_custom_value' => '',
        'hero_stat_1_sort_order' => 1,
        'hero_stat_2_enabled' => true,
        'hero_stat_2_label' => 'Happy Clients',
        'hero_stat_2_source' => 'happy_clients',
        'hero_stat_2_custom_value' => '',
        'hero_stat_2_sort_order' => 2,
        'hero_stat_3_enabled' => true,
        'hero_stat_3_label' => 'Products Sold',
        'hero_stat_3_source' => 'products_sold',
        'hero_stat_3_custom_value' => '',
        'hero_stat_3_sort_order' => 3,
        'hero_stat_4_enabled' => true,
        'hero_stat_4_label' => 'Services',
        'hero_stat_4_source' => 'services',
        'hero_stat_4_custom_value' => '',
        'hero_stat_4_sort_order' => 4,
        'hero_stat_5_enabled' => true,
        'hero_stat_5_label' => 'Reviews',
        'hero_stat_5_source' => 'reviews',
        'hero_stat_5_custom_value' => '',
        'hero_stat_5_sort_order' => 5,
    ];

    public const STAT_SOURCES = [
        'categories' => 'Active Categories (DB)',
        'happy_clients' => 'Happy Clients / Customers (DB)',
        'products_sold' => 'Products Sold (DB)',
        'services' => 'Active Services (DB)',
        'products' => 'Active Products (DB)',
        'bookings' => 'Service Bookings (DB)',
        'events' => 'Event Requests (DB)',
        'reviews' => 'Approved Reviews (DB)',
        'custom' => 'Custom Value',
    ];

    public const TRANSITION_STYLES = [
        'focus_blur' => 'Focus & Defocus Blur',
        'fade_zoom' => 'Smooth Fade & Zoom',
        'slide_fade' => 'Soft Slide & Fade',
    ];

    public static function get(): array
    {
        if (! Schema::hasTable('settings')) {
            return self::DEFAULTS;
        }

        return Cache::remember(self::CACHE_KEY, 600, function () {
            $rows = Setting::query()->where('group', 'hero_media')->get()->keyBy('key');
            $resolved = self::DEFAULTS;
            foreach (self::DEFAULTS as $key => $default) {
                if (isset($rows[$key])) {
                    $resolved[$key] = $rows[$key]->casted_value ?? $default;
                }
            }
            $resolved['hero_gallery_max_active'] = max(1, min(12, (int) $resolved['hero_gallery_max_active']));
            $resolved['hero_gallery_interval_ms'] = max(2000, min(15000, (int) $resolved['hero_gallery_interval_ms']));
            $resolved['hero_gallery_transition_ms'] = max(300, min(2500, (int) $resolved['hero_gallery_transition_ms']));
            if (! array_key_exists((string) $resolved['hero_gallery_transition_style'], self::TRANSITION_STYLES)) {
                $resolved['hero_gallery_transition_style'] = 'focus_blur';
            }
            for ($i = 1; $i <= 5; $i++) {
                $srcKey = "hero_stat_{$i}_source";
                if (! array_key_exists((string) $resolved[$srcKey], self::STAT_SOURCES)) {
                    $resolved[$srcKey] = self::DEFAULTS[$srcKey];
                }
            }

            return $resolved;
        });
    }

    public static function resolvePromoImageUrl(?string $path = null): string
    {
        $clean = trim((string) ($path ?? (self::get()['hero_promo_image'] ?? '')));
        if ($clean !== '') {
            if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) {
                return $clean;
            }
            $rel = ltrim($clean, '/');
            if (str_starts_with($rel, 'assets/') && file_exists(public_path($rel))) {
                return asset($rel) . '?v=' . filemtime(public_path($rel));
            }
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($rel)) {
                $abs = \Illuminate\Support\Facades\Storage::disk('public')->path($rel);
                return asset('storage/' . $rel) . (file_exists($abs) ? '?v=' . filemtime($abs) : '');
            }
        }

        $fallback = 'assets/images/hero-services-tech.jpg';
        if (file_exists(public_path($fallback))) {
            return asset($fallback) . '?v=' . filemtime(public_path($fallback));
        }

        return asset('assets/images/hero-indian-home.jpg');
    }

    public static function update(array $values): void
    {
        $types = [
            'hero_video_enabled' => 'boolean',
            'hero_video_autoplay' => 'boolean',
            'hero_video_muted' => 'boolean',
            'hero_video_loop' => 'boolean',
            'hero_gallery_enabled' => 'boolean',
            'hero_gallery_max_active' => 'integer',
            'hero_gallery_interval_ms' => 'integer',
            'hero_gallery_transition_ms' => 'integer',
            'hero_gallery_transition_style' => 'string',
            'hero_promo_enabled' => 'boolean',
            'hero_promo_heading_primary' => 'string',
            'hero_promo_heading_secondary' => 'string',
            'hero_promo_subtitle' => 'string',
            'hero_promo_link_url' => 'string',
            'hero_promo_image' => 'string',
            'hero_stats_enabled' => 'boolean',
        ];
        for ($i = 1; $i <= 5; $i++) {
            $types["hero_stat_{$i}_enabled"] = 'boolean';
            $types["hero_stat_{$i}_label"] = 'string';
            $types["hero_stat_{$i}_source"] = 'string';
            $types["hero_stat_{$i}_custom_value"] = 'string';
            $types["hero_stat_{$i}_sort_order"] = 'integer';
        }

        foreach ($types as $key => $type) {
            if (! array_key_exists($key, $values)) {
                continue;
            }
            $storedValue = match ($type) {
                'boolean' => $values[$key] ? '1' : '0',
                'integer' => (string) (int) $values[$key],
                default => (string) $values[$key],
            };
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $storedValue, 'type' => $type, 'group' => 'hero_media']
            );
        }

        Cache::forget(self::CACHE_KEY);
    }
}
