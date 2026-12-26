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

            return $resolved;
        });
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
        ];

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
