<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSystemModulesTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, SettingSeeder::class]);

        $this->superAdmin = AdminUser::create([
            'name' => 'Super Admin',
            'email' => 'super@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $this->superAdmin->assignRole('Super Admin');
    }

    public function test_dashboard_renders_with_statistics(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Total Administrators')
            ->assertSee('Total Roles')
            ->assertSee('Total Permissions');
    }

    public function test_admin_can_update_profile_and_password(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->put(route('admin.profile.update'), [
                'name' => 'Renamed Admin',
                'email' => 'super@example.com',
                'phone' => '+91 98765 00000',
            ])
            ->assertSessionHas('success');

        $this->assertSame('Renamed Admin', $this->superAdmin->fresh()->name);

        // Wrong current password rejected
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.profile.password'), [
                'current_password' => 'WrongPass123',
                'password' => 'NewStrongPass456',
                'password_confirmation' => 'NewStrongPass456',
            ])
            ->assertSessionHasErrors('current_password');

        // Correct current password accepted
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.profile.password'), [
                'current_password' => 'StrongPass123',
                'password' => 'NewStrongPass456',
                'password_confirmation' => 'NewStrongPass456',
            ])
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('NewStrongPass456', $this->superAdmin->fresh()->password));
    }

    public function test_admin_can_update_settings_and_export_activity_logs(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->put(route('admin.settings.update'), [
                'app_name' => 'Maarto Pro',
                'app_url' => 'http://abhi.vkrishna.in:8084',
                'support_email' => 'help@maarto.local',
                'support_phone' => '+91 12345 67890',
                'default_timezone' => 'Asia/Kolkata',
                'default_language' => 'en',
                'date_format' => 'd M Y',
                'time_format' => 'h:i A',
                'currency' => 'INR',
                'default_pagination' => 20,
                'file_upload_limit_mb' => 5,
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('settings', ['key' => 'app_name', 'value' => 'Maarto Pro']);

        // Activity logs view and CSV export
        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.activity-logs.index'))
            ->assertOk()
            ->assertSee('Updated application settings');

        $export = $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.activity-logs.export'));
        $export->assertOk();
        $export->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SettingSeeder::class);

        $this->assertDatabaseCount('roles', 7);
        $this->assertDatabaseCount('permissions', count(PermissionSeeder::PERMISSIONS));
    }
}
