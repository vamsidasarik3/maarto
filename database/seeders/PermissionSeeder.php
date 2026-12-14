<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public const PERMISSIONS = [
        // Dashboard
        'dashboard.view',

        // Administrator Management
        'admin_users.view',
        'admin_users.create',
        'admin_users.edit',
        'admin_users.delete',
        'admin_users.update_status',
        'admin_users.reset_password',

        // Customer Management (users table)
        'customers.view',
        'customers.create',
        'customers.edit',
        'customers.delete',
        'customers.update_status',
        'customers.reset_password',

        // Roles
        'roles.view',
        'roles.create',
        'roles.edit',
        'roles.delete',
        'roles.assign',

        // Permissions
        'permissions.view',
        'permissions.create',
        'permissions.edit',
        'permissions.delete',

        // Activity Logs
        'activity_logs.view',
        'activity_logs.export',

        // Settings
        'settings.view',
        'settings.edit',

        // Profile
        'profile.view',
        'profile.edit',
    ];

    public const PROTECTED_ROLES = [
        'Super Admin',
        'Administrator',
        'Manager',
        'Support Staff',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'admin',
            ]);
        }

        // Super Admin: all admin permissions
        $superAdmin = Role::firstOrCreate([
            'name' => 'Super Admin',
            'guard_name' => 'admin',
        ]);
        $superAdmin->syncPermissions(
            Permission::query()->where('guard_name', 'admin')->pluck('name')->all()
        );

        // Administrator: full operational access except permission CRUD
        $administrator = Role::firstOrCreate([
            'name' => 'Administrator',
            'guard_name' => 'admin',
        ]);
        $administrator->syncPermissions([
            'dashboard.view',
            'admin_users.view',
            'admin_users.create',
            'admin_users.edit',
            'admin_users.update_status',
            'admin_users.reset_password',
            'roles.view',
            'roles.assign',
            'permissions.view',
            'activity_logs.view',
            'activity_logs.export',
            'settings.view',
            'settings.edit',
            'profile.view',
            'profile.edit',
        ]);

        // Manager: view dashboard, view admins, view roles, view activity logs, manage own profile
        $manager = Role::firstOrCreate([
            'name' => 'Manager',
            'guard_name' => 'admin',
        ]);
        $manager->syncPermissions([
            'dashboard.view',
            'admin_users.view',
            'roles.view',
            'activity_logs.view',
            'profile.view',
            'profile.edit',
        ]);

        // Support Staff: dashboard view and own profile
        $support = Role::firstOrCreate([
            'name' => 'Support Staff',
            'guard_name' => 'admin',
        ]);
        $support->syncPermissions([
            'dashboard.view',
            'profile.view',
            'profile.edit',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
