<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        $this->superAdmin = AdminUser::create([
            'name' => 'Root Super Admin',
            'email' => 'super@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $this->superAdmin->assignRole('Super Admin');
    }

    public function test_super_admin_can_create_edit_toggle_status_and_delete_admin(): void
    {
        // Create
        $response = $this->actingAs($this->superAdmin, 'admin')->post(route('admin.users.store'), [
            'name' => 'New Manager',
            'email' => 'manager@example.com',
            'phone' => '+91 99999 88888',
            'password' => 'ManagerPass123',
            'password_confirmation' => 'ManagerPass123',
            'status' => 'active',
            'roles' => ['Manager'],
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $manager = AdminUser::where('email', 'manager@example.com')->firstOrFail();
        $this->assertTrue($manager->hasRole('Manager', 'admin'));

        // Edit
        $this->actingAs($this->superAdmin, 'admin')->put(route('admin.users.update', $manager), [
            'name' => 'Updated Manager',
            'email' => 'manager@example.com',
            'phone' => '+91 99999 77777',
            'status' => 'active',
            'roles' => ['Manager'],
        ])->assertRedirect(route('admin.users.index'));

        $this->assertSame('Updated Manager', $manager->fresh()->name);

        // Status toggle
        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.users.status', $manager), ['status' => 'inactive'])
            ->assertRedirect();
        $this->assertSame('inactive', $manager->fresh()->status);

        // Soft delete
        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.users.destroy', $manager))
            ->assertRedirect(route('admin.users.index'));
        $this->assertSoftDeleted('admin_users', ['id' => $manager->id]);
    }

    public function test_admin_cannot_delete_or_deactivate_self(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.users.status', $this->superAdmin), ['status' => 'inactive'])
            ->assertSessionHas('error');

        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.users.destroy', $this->superAdmin))
            ->assertSessionHas('error');

        $this->assertSame('active', $this->superAdmin->fresh()->status);
        $this->assertNotSoftDeleted('admin_users', ['id' => $this->superAdmin->id]);
    }

    public function test_non_super_admin_cannot_modify_super_admin_or_escalate_role(): void
    {
        $normalAdmin = AdminUser::create([
            'name' => 'Regular Admin',
            'email' => 'regular@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $normalAdmin->assignRole('Administrator');

        // Cannot edit Super Admin
        $this->actingAs($normalAdmin, 'admin')
            ->get(route('admin.users.edit', $this->superAdmin))
            ->assertForbidden();

        // Cannot create a Super Admin
        $this->actingAs($normalAdmin, 'admin')
            ->post(route('admin.users.store'), [
                'name' => 'Escalated',
                'email' => 'escalated@example.com',
                'password' => 'StrongPass123',
                'password_confirmation' => 'StrongPass123',
                'status' => 'active',
                'roles' => ['Super Admin'],
            ])->assertForbidden();
    }

    public function test_admin_listing_supports_search_and_status_filter(): void
    {
        AdminUser::create([
            'name' => 'Alice Support',
            'email' => 'alice@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'inactive',
        ]);

        AdminUser::create([
            'name' => 'Bob Active',
            'email' => 'bob@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);

        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.users.index', ['search' => 'Alice', 'status' => 'inactive']))
            ->assertOk()
            ->assertSee('Alice Support')
            ->assertDontSee('Bob Active');
    }
}
