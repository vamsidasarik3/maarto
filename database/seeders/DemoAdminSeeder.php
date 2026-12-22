<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class DemoAdminSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::firstOrCreate(
            ['name' => 'Super Admin', 'guard_name' => 'admin']
        );

        // Dedicated Demo Super Admin (never touches existing production/local admin accounts)
        $demoAdmin = AdminUser::withTrashed()->updateOrCreate(
            ['email' => 'demo.admin@maarto.in'],
            [
                'name' => 'Maarto Demo Super Admin',
                'phone' => '+919876500001',
                'password' => Hash::make('DemoAdmin@12345'),
                'status' => 'active',
                'email_verified_at' => now(),
                'deleted_at' => null,
            ]
        );

        $demoAdmin->syncRoles([$role->name]);
    }
}
