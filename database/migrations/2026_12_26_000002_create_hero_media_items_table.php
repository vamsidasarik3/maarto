<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hero_media_items')) {
            Schema::create('hero_media_items', function (Blueprint $table) {
                $table->id();
                $table->enum('media_type', ['video', 'image'])->index();
                $table->string('title', 160);
                $table->string('subtitle', 260)->nullable();
                $table->string('tag', 40)->nullable();
                $table->string('tag_color', 16)->default('orange');
                $table->string('link_url', 320)->nullable();
                $table->string('file_path', 255);
                $table->string('poster_path', 255)->nullable();
                $table->string('mime_type', 80)->nullable();
                $table->unsignedBigInteger('file_size_bytes')->nullable();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();

                $table->index(['media_type', 'is_active', 'sort_order'], 'hero_media_lookup_idx');
            });
        }

        // Seed existing hero video + 4 gallery images so homepage is immediately DB-driven
        if (DB::table('hero_media_items')->count() === 0) {
            $now = now();
            $videoFile = public_path('assets/video/hero-showcase.mp4');
            DB::table('hero_media_items')->insert([
                [
                    'media_type' => 'video',
                    'title' => 'Maarto Appliance Care Showcase',
                    'subtitle' => 'Main homepage hero background video',
                    'tag' => null,
                    'tag_color' => 'orange',
                    'link_url' => null,
                    'file_path' => 'assets/video/hero-showcase.mp4',
                    'poster_path' => 'assets/video/hero-showcase-poster.jpg',
                    'mime_type' => 'video/mp4',
                    'file_size_bytes' => file_exists($videoFile) ? filesize($videoFile) : null,
                    'sort_order' => 0,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'media_type' => 'image',
                    'title' => 'Deep Home Cleaning',
                    'subtitle' => 'Verified professionals at your doorstep',
                    'tag' => 'Services',
                    'tag_color' => 'green',
                    'link_url' => '/browse?type=services&q=cleaning',
                    'file_path' => 'assets/images/services/home-cleaning.webp',
                    'poster_path' => null,
                    'mime_type' => 'image/webp',
                    'file_size_bytes' => file_exists(public_path('assets/images/services/home-cleaning.webp')) ? filesize(public_path('assets/images/services/home-cleaning.webp')) : null,
                    'sort_order' => 1,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'media_type' => 'image',
                    'title' => 'AC Repair & Servicing',
                    'subtitle' => 'Fast cooling checks & foam-jet clean',
                    'tag' => 'Care',
                    'tag_color' => 'orange',
                    'link_url' => '/browse?type=services&q=AC',
                    'file_path' => 'assets/images/services/ac-repair.webp',
                    'poster_path' => null,
                    'mime_type' => 'image/webp',
                    'file_size_bytes' => file_exists(public_path('assets/images/services/ac-repair.webp')) ? filesize(public_path('assets/images/services/ac-repair.webp')) : null,
                    'sort_order' => 2,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'media_type' => 'image',
                    'title' => 'Appliances & Water Care',
                    'subtitle' => 'Genuine spare parts & trusted experts',
                    'tag' => 'Solutions',
                    'tag_color' => 'green',
                    'link_url' => '/browse?type=products',
                    'file_path' => 'assets/images/services/ro-water-purifier-service.webp',
                    'poster_path' => null,
                    'mime_type' => 'image/webp',
                    'file_size_bytes' => file_exists(public_path('assets/images/services/ro-water-purifier-service.webp')) ? filesize(public_path('assets/images/services/ro-water-purifier-service.webp')) : null,
                    'sort_order' => 3,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'media_type' => 'image',
                    'title' => 'Celebrations & Live Acts',
                    'subtitle' => 'Birthdays, weddings & home events',
                    'tag' => 'Events',
                    'tag_color' => 'orange',
                    'link_url' => '/events',
                    'file_path' => 'assets/images/events/weddings.webp',
                    'poster_path' => null,
                    'mime_type' => 'image/webp',
                    'file_size_bytes' => file_exists(public_path('assets/images/events/weddings.webp')) ? filesize(public_path('assets/images/events/weddings.webp')) : null,
                    'sort_order' => 4,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        // Seed sensible default hero media settings (do not overwrite existing values)
        if (Schema::hasTable('settings')) {
            $defaults = [
                ['key' => 'hero_video_enabled', 'value' => '1', 'type' => 'boolean'],
                ['key' => 'hero_video_autoplay', 'value' => '1', 'type' => 'boolean'],
                ['key' => 'hero_video_muted', 'value' => '1', 'type' => 'boolean'],
                ['key' => 'hero_video_loop', 'value' => '1', 'type' => 'boolean'],
                ['key' => 'hero_gallery_enabled', 'value' => '1', 'type' => 'boolean'],
                ['key' => 'hero_gallery_max_active', 'value' => '4', 'type' => 'integer'],
                ['key' => 'hero_gallery_interval_ms', 'value' => '4600', 'type' => 'integer'],
                ['key' => 'hero_gallery_transition_ms', 'value' => '1050', 'type' => 'integer'],
                ['key' => 'hero_gallery_transition_style', 'value' => 'focus_blur', 'type' => 'string'],
            ];
            $now = now();
            foreach ($defaults as $row) {
                if (! DB::table('settings')->where('key', $row['key'])->exists()) {
                    DB::table('settings')->insert([
                        'key' => $row['key'],
                        'value' => $row['value'],
                        'type' => $row['type'],
                        'group' => 'hero_media',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hero_media_items');
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('group', 'hero_media')->delete();
        }
    }
};
