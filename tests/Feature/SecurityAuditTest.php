<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, SettingSeeder::class]);

        $this->superAdmin = AdminUser::create([
            'name' => 'Audit Super Admin',
            'email' => 'audit-super@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $this->superAdmin->assignRole('Super Admin');
    }

    public function test_empty_login_fields_fail_validation(): void
    {
        $this->post(route('admin.login.submit'), ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email', 'password']);
    }

    public function test_admin_create_validates_duplicate_invalid_email_weak_password_and_bad_file(): void
    {
        // Duplicate email, weak password, invalid file type (php script)
        $badFile = UploadedFile::fake()->create('shell.php', 10, 'application/x-php');

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.users.store'), [
                'name' => '',
                'email' => 'audit-super@example.com',
                'password' => 'weak',
                'password_confirmation' => 'mismatch',
                'status' => 'invalid_status',
                'profile_image' => $badFile,
            ])
            ->assertSessionHasErrors(['name', 'email', 'password', 'status', 'profile_image']);
    }

    public function test_duplicate_role_creation_is_rejected(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.roles.store'), ['name' => 'Manager'])
            ->assertSessionHasErrors('name');
    }

    public function test_manager_cannot_promote_self_to_super_admin_or_edit_direct_permissions(): void
    {
        $manager = AdminUser::create([
            'name' => 'Manager Self',
            'email' => 'manager-self@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $manager->assignRole('Manager');

        $this->actingAs($manager, 'admin')
            ->put(route('admin.users.update', $manager), [
                'name' => 'Manager Self',
                'email' => 'manager-self@example.com',
                'status' => 'active',
                'roles' => ['Super Admin'],
            ])
            ->assertForbidden();

        $this->actingAs($manager, 'admin')
            ->put(route('admin.users.direct-permissions', $manager), [
                'permissions' => ['permissions.delete'],
            ])
            ->assertForbidden();

        $this->assertFalse($manager->fresh()->hasRole('Super Admin', 'admin'));
    }

    public function test_non_super_admin_with_roles_create_cannot_assign_unheld_permissions(): void
    {
        $delegatedRole = Role::create(['name' => 'DelegatedRoleManager', 'guard_name' => 'admin']);
        $delegatedRole->syncPermissions(['dashboard.view', 'roles.view', 'roles.create']);

        $admin = AdminUser::create([
            'name' => 'Delegated Admin',
            'email' => 'delegated@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $admin->assignRole($delegatedRole);

        // Attempt to create a role with permissions.delete (which caller does NOT hold)
        $this->actingAs($admin, 'admin')
            ->post(route('admin.roles.store'), [
                'name' => 'EscalatedRole',
                'permissions' => ['permissions.delete'],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('roles', ['name' => 'EscalatedRole']);
    }

    public function test_non_super_admin_cannot_assign_role_with_permissions_they_lack(): void
    {
        $delegatedRole = Role::create(['name' => 'LimitedAssigner', 'guard_name' => 'admin']);
        $delegatedRole->syncPermissions(['dashboard.view', 'admin_users.view', 'admin_users.create', 'roles.assign']);

        $assigner = AdminUser::create([
            'name' => 'Limited Assigner',
            'email' => 'assigner@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $assigner->assignRole($delegatedRole);

        // Administrator role holds settings.edit, which LimitedAssigner does NOT hold
        $this->actingAs($assigner, 'admin')
            ->post(route('admin.users.store'), [
                'name' => 'Sneaky User',
                'email' => 'sneaky@example.com',
                'password' => 'StrongPass123',
                'password_confirmation' => 'StrongPass123',
                'status' => 'active',
                'roles' => ['Administrator'],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('admin_users', ['email' => 'sneaky@example.com']);
    }

    public function test_permission_revocation_takes_effect_immediately(): void
    {
        $customRole = Role::create(['name' => 'TempRole', 'guard_name' => 'admin']);
        $customRole->syncPermissions(['dashboard.view', 'settings.view']);

        $user = AdminUser::create([
            'name' => 'Temp Admin',
            'email' => 'temp@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $user->assignRole($customRole);

        $this->actingAs($user, 'admin')->get(route('admin.settings.index'))->assertOk();

        // Super Admin revokes settings.view
        $this->actingAs($this->superAdmin, 'admin')
            ->put(route('admin.roles.update', $customRole), [
                'name' => 'TempRole',
                'permissions' => ['dashboard.view'],
            ])
            ->assertRedirect();

        $this->actingAs($user->fresh(), 'admin')->get(route('admin.settings.index'))->assertForbidden();
    }

    public function test_xss_in_admin_name_is_escaped_and_sql_injection_in_search_is_safe(): void
    {
        $xssPayload = '<script>alert("xss")</script>';

        AdminUser::create([
            'name' => $xssPayload,
            'email' => 'xss@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.users.index'));
        $response->assertOk();
        $response->assertDontSee($xssPayload, false);
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);

        // SQL injection attempt on search
        $sqli = "' OR 1=1 --";
        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.users.index', ['search' => $sqli]))
            ->assertOk()
            ->assertDontSee('xss@example.com');
    }

    public function test_unauthorized_settings_update_is_rejected(): void
    {
        $manager = AdminUser::create([
            'name' => 'Mgr Settings',
            'email' => 'mgr-settings@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $manager->assignRole('Manager');

        $this->actingAs($manager, 'admin')
            ->put(route('admin.settings.update'), [
                'app_name' => 'Hacked Name',
                'app_url' => 'http://evil.example',
                'support_email' => 'evil@example.com',
                'default_timezone' => 'Asia/Kolkata',
                'default_language' => 'en',
                'date_format' => 'd M Y',
                'time_format' => 'h:i A',
                'currency' => 'INR',
                'default_pagination' => 15,
                'file_upload_limit_mb' => 2,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('settings', ['key' => 'app_name', 'value' => 'Maarto']);
    }

    public function test_activity_logs_record_events_and_never_store_secrets(): void
    {
        // Login
        $this->post(route('admin.login.submit'), [
            'email' => 'audit-super@example.com',
            'password' => 'StrongPass123',
        ]);

        // Create admin
        $this->post(route('admin.users.store'), [
            'name' => 'Logged Admin',
            'email' => 'logged@example.com',
            'password' => 'SecretAuditPass99',
            'password_confirmation' => 'SecretAuditPass99',
            'status' => 'active',
            'roles' => ['Support Staff'],
        ]);

        // Logout
        $this->post(route('admin.logout'));

        $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'event' => 'login']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'admin_users', 'event' => 'created']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'event' => 'logout']);

        $allProps = Activity::pluck('properties')->map(fn ($p) => json_encode($p))->implode(' ');
        $this->assertStringNotContainsString('SecretAuditPass99', $allProps);
        $this->assertStringNotContainsString('StrongPass123', $allProps);
        $this->assertStringNotContainsString('$2y$', $allProps);
    }

    public function test_customer_cannot_mutate_admin_endpoints_via_post_put_patch_delete(): void
    {
        $customer = User::create([
            'name' => 'Customer Guard Test',
            'email' => 'cust-guard@example.com',
            'password' => Hash::make('CustPass123'),
            'status' => 'active',
        ]);

        $this->actingAs($customer, 'web')
            ->post(route('admin.users.store'), ['name' => 'Bad'])
            ->assertRedirect(route('admin.login'));

        $this->actingAs($customer, 'web')
            ->delete(route('admin.users.destroy', $this->superAdmin))
            ->assertRedirect(route('admin.login'));

        $this->actingAs($customer, 'web')
            ->put(route('admin.settings.update'), ['app_name' => 'Bad'])
            ->assertRedirect(route('admin.login'));
    }

    public function test_dashboard_stats_match_actual_database_counts(): void
    {
        User::create([
            'name' => 'Customer One',
            'email' => 'cust1@example.com',
            'password' => Hash::make('CustPass123'),
            'status' => 'active',
        ]);

        $expectedAdmins = AdminUser::count();
        $expectedRoles = Role::where('guard_name', 'admin')->count();
        $expectedCustomers = User::count();

        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', function (array $stats) use ($expectedAdmins, $expectedRoles, $expectedCustomers) {
                return $stats['total_admins'] === $expectedAdmins
                    && $stats['total_roles'] === $expectedRoles
                    && $stats['total_customers'] === $expectedCustomers;
            });
    }
}
