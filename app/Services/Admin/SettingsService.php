<?php

namespace App\Services\Admin;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SettingsService
{
    public const CACHE_KEY = 'maarto.settings.all';

    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            return Setting::query()
                ->orderBy('group')
                ->orderBy('key')
                ->get()
                ->mapWithKeys(fn (Setting $setting) => [$setting->key => $setting->casted_value])
                ->all();
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $settings = $this->all();

        return array_key_exists($key, $settings) ? $settings[$key] : $default;
    }

    public function grouped(): array
    {
        return Setting::query()
            ->orderBy('group')
            ->orderBy('id')
            ->get()
            ->groupBy('group')
            ->all();
    }

    public function updateMany(array $values): array
    {
        $changes = [];

        DB::transaction(function () use ($values, &$changes) {
            $existing = Setting::query()->whereIn('key', array_keys($values))->get()->keyBy('key');

            foreach ($values as $key => $value) {
                if (! $existing->has($key)) {
                    continue;
                }

                $setting = $existing->get($key);
                $normalized = match ($setting->type) {
                    'boolean', 'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                    'integer', 'int' => (string) (int) $value,
                    default => is_null($value) ? '' : (string) $value,
                };

                if ((string) $setting->value !== $normalized) {
                    $changes[$key] = [
                        'old' => $setting->value,
                        'new' => $normalized,
                    ];
                    $setting->update(['value' => $normalized]);
                }
            }
        });

        $this->clearCache();

        return $changes;
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
