<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminRbacTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        $this->superAdmin = AdminUser::create([
            'name' => 'Super Admin',
            'email' => 'super@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $this->superAdmin->assignRole('Super Admin');
    }

    public function test_support_staff_cannot_access_unauthorized_admin_routes(): void
    {
        $support = AdminUser::create([
            'name' => 'Support User',
            'email' => 'support@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $support->assignRole('Support Staff');

        $this->actingAs($support, 'admin')->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($support, 'admin')->get(route('admin.profile.edit'))->assertOk();

        // Forbidden routes
        $this->actingAs($support, 'admin')->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($support, 'admin')->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($support, 'admin')->get(route('admin.permissions.index'))->assertForbidden();
        $this->actingAs($support, 'admin')->get(route('admin.settings.index'))->assertForbidden();
        $this->actingAs($support, 'admin')->get(route('admin.activity-logs.index'))->assertForbidden();
    }

    public function test_protected_system_roles_cannot_be_deleted(): void
    {
        $managerRole = Role::where('name', 'Manager')->where('guard_name', 'admin')->firstOrFail();

        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.roles.destroy', $managerRole))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('roles', ['id' => $managerRole->id]);
    }

    public function test_super_admin_can_create_and_delete_custom_role(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.roles.store'), [
                'name' => 'Auditor',
                'permissions' => ['dashboard.view', 'activity_logs.view'],
            ])
            ->assertRedirect(route('admin.roles.index'));

        $role = Role::where('name', 'Auditor')->where('guard_name', 'admin')->firstOrFail();
        $this->assertTrue($role->hasPermissionTo('activity_logs.view', 'admin'));

        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.roles.destroy', $role))
            ->assertRedirect(route('admin.roles.index'));

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_direct_permission_does_not_remove_role_permissions(): void
    {
        $manager = AdminUser::create([
            'name' => 'Manager User',
            'email' => 'mgr@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $manager->assignRole('Manager');

        $this->actingAs($this->superAdmin, 'admin')
            ->put(route('admin.users.direct-permissions', $manager), [
                'permissions' => ['admin_users.create', 'activity_logs.export'],
            ])
            ->assertRedirect();

        $manager->refresh();
        // Direct permissions added
        $this->assertTrue($manager->can('admin_users.create'));
        $this->assertTrue($manager->can('activity_logs.export'));
        // Role-derived permissions preserved
        $this->assertTrue($manager->can('dashboard.view'));
        $this->assertTrue($manager->can('admin_users.view'));
    }

    public function test_super_admin_can_create_custom_permission(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.permissions.store'), ['name' => 'reports.custom_export'])
            ->assertRedirect(route('admin.permissions.index'));

        $this->assertDatabaseHas('permissions', [
            'name' => 'reports.custom_export',
            'guard_name' => 'admin',
        ]);
    }
}
