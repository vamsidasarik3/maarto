<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\HeroMediaItem;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HeroMediaManagementTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->superAdmin = AdminUser::create([
            'name' => 'Hero Admin',
            'email' => 'hero-admin@maarto.local',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);
        $this->superAdmin->assignRole('Super Admin');
    }

    public function test_admin_can_update_hero_settings_promo_banner_and_stats_without_type_error(): void
    {
        Storage::fake('public');

        $this->actingAs($this->superAdmin, 'admin')
            ->put(route('admin.hero-media.settings.update'), [
                'hero_video_enabled' => '1',
                'hero_video_autoplay' => '0',
                'hero_video_muted' => '1',
                'hero_video_loop' => '1',
                'hero_gallery_enabled' => '1',
                'hero_gallery_max_active' => 4,
                'hero_gallery_interval_ms' => 4500,
                'hero_gallery_transition_ms' => 900,
                'hero_gallery_transition_style' => 'focus_blur',
                'hero_promo_enabled' => '1',
                'hero_promo_heading_primary' => 'Maarto',
                'hero_promo_heading_secondary' => 'Care',
                'hero_promo_link_url' => 'javascript:alert(1)',
                'hero_promo_image' => UploadedFile::fake()->image('promo.jpg', 400, 500),
                'hero_stats_present' => '1',
                'hero_stats_enabled' => '1',
                'hero_stat_1_enabled' => '1',
                'hero_stat_1_sort_order' => 2,
                'hero_stat_1_label' => 'Verified Cats',
                'hero_stat_1_source' => 'categories',
                'hero_stat_2_enabled' => '1',
                'hero_stat_2_sort_order' => 1,
                'hero_stat_2_label' => 'Trusted Clients',
                'hero_stat_2_source' => 'custom',
                'hero_stat_2_custom_value' => '500+',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Maarto')
            ->assertSee('Care')
            ->assertSee('Trusted Clients')
            ->assertSee('500+')
            ->assertDontSee('javascript:alert(1)');
    }

    public function test_admin_can_upload_toggle_and_delete_hero_image_without_type_error(): void
    {
        Storage::fake('public');

        \App\Services\HeroMediaSettings::update(['hero_gallery_max_active' => 6]);

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.hero-media.images.store'), [
                'images' => [UploadedFile::fake()->image('slide1.jpg', 600, 600)],
                'title' => 'AC Care Slide',
                'link_url' => '/browse?type=services',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.hero-media.index'))
            ->assertSessionHas('success');

        $item = HeroMediaItem::images()->where('title', 'AC Care Slide')->firstOrFail();
        $this->assertTrue($item->is_active);
        Storage::disk('public')->assertExists($item->file_path);

        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.hero-media.toggle', $item))
            ->assertRedirect();
        $this->assertFalse($item->fresh()->is_active);

        $path = $item->file_path;
        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.hero-media.destroy', $item))
            ->assertRedirect();
        $this->assertDatabaseMissing('hero_media_items', ['id' => $item->id]);
        Storage::disk('public')->assertMissing($path);
    }
}
