<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProjectProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_customer_cannot_access_project_progress_dashboard(): void
    {
        $this->get('/admin/project-progress')->assertRedirect(route('admin.login'));

        $customer = User::create([
            'name' => 'Customer User',
            'email' => 'cust@example.com',
            'phone' => '+919800001111',
            'password' => Hash::make('Password123'),
            'status' => 'active',
        ]);

        $this->actingAs($customer, 'web')
            ->get('/admin/project-progress')
            ->assertRedirect(route('admin.login'));
    }

    public function test_unauthorized_admin_gets_403_and_authorized_admin_can_view_and_filter(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'dashboard.view', 'guard_name' => 'admin']);
        $role = Role::firstOrCreate(['name' => 'Audit Viewer', 'guard_name' => 'admin']);
        $role->givePermissionTo($perm);

        $unauthorized = AdminUser::create([
            'name' => 'No Perm Admin',
            'email' => 'noperm@example.com',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);

        $this->actingAs($unauthorized, 'admin')
            ->get('/admin/project-progress')
            ->assertStatus(403);

        $authorized = AdminUser::create([
            'name' => 'Audit Admin',
            'email' => 'auditadmin@example.com',
            'password' => Hash::make('AdminPass123!'),
            'status' => 'active',
        ]);
        $authorized->assignRole($role);

        $res = $this->actingAs($authorized, 'admin')->get('/admin/project-progress');
        $res->assertStatus(200);
        $res->assertSee('Maarto Project Progress Audit');
        $res->assertSee('T001');
        $res->assertSee('T068');
        $res->assertSee('Referral Programme');

        $filtered = $this->actingAs($authorized, 'admin')
            ->get('/admin/project-progress?status=BLOCKED&search=T027');
        $filtered->assertStatus(200);
        $filtered->assertSee('T027');
        $filtered->assertDontSee('T001');
    }
}
