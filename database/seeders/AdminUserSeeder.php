<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $name = env('ADMIN_SEED_NAME', 'Super Administrator');
        $email = env('ADMIN_SEED_EMAIL');
        $password = env('ADMIN_SEED_PASSWORD');

        if (empty($email) || empty($password)) {
            $this->command?->warn(
                'Skipping Super Admin seed: set ADMIN_SEED_EMAIL and ADMIN_SEED_PASSWORD in your .env file.'
            );

            if (app()->runningInConsole() && ! app()->environment('testing')) {
                return;
            }

            throw new RuntimeException('ADMIN_SEED_EMAIL and ADMIN_SEED_PASSWORD must be configured.');
        }

        $admin = AdminUser::withTrashed()->firstOrNew(['email' => strtolower(trim($email))]);

        if (! $admin->exists) {
            $admin->name = $name;
            $admin->password = Hash::make($password);
            $admin->status = 'active';
            $admin->email_verified_at = now();
            $admin->save();
        } elseif ($admin->trashed()) {
            $admin->restore();
            $admin->status = 'active';
            $admin->save();
        }

        if (! $admin->hasRole('Super Admin', 'admin')) {
            $admin->assignRole('Super Admin');
        }
    }
}
