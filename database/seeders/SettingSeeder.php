<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\Admin\SettingsService;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // General
            ['key' => 'app_name', 'value' => 'Maarto', 'type' => 'string', 'group' => 'general'],
            ['key' => 'app_url', 'value' => 'http://abhi.vkrishna.in:8084', 'type' => 'string', 'group' => 'general'],
            ['key' => 'support_email', 'value' => 'support@maarto.local', 'type' => 'string', 'group' => 'general'],
            ['key' => 'support_phone', 'value' => '+91 00000 00000', 'type' => 'string', 'group' => 'general'],
            ['key' => 'default_timezone', 'value' => 'Asia/Kolkata', 'type' => 'string', 'group' => 'general'],

            // Localization
            ['key' => 'default_language', 'value' => 'en', 'type' => 'string', 'group' => 'localization'],
            ['key' => 'date_format', 'value' => 'd M Y', 'type' => 'string', 'group' => 'localization'],
            ['key' => 'time_format', 'value' => 'h:i A', 'type' => 'string', 'group' => 'localization'],
            ['key' => 'currency', 'value' => 'INR', 'type' => 'string', 'group' => 'localization'],

            // System
            ['key' => 'maintenance_mode', 'value' => '0', 'type' => 'boolean', 'group' => 'system'],
            ['key' => 'default_pagination', 'value' => '15', 'type' => 'integer', 'group' => 'system'],
            ['key' => 'file_upload_limit_mb', 'value' => '2', 'type' => 'integer', 'group' => 'system'],
        ];

        foreach ($settings as $setting) {
            Setting::firstOrCreate(
                ['key' => $setting['key']],
                [
                    'value' => $setting['value'],
                    'type' => $setting['type'],
                    'group' => $setting['group'],
                ]
            );
        }

        app(SettingsService::class)->clearCache();
    }
}
