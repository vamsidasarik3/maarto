<?php

namespace App\Console\Commands\Deploy;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

class HealthCheckCommand extends Command
{
    protected $signature = 'deploy:health-check
        {--require-route=* : Named routes that must exist (defaults to home, login, admin.login)}';

    protected $description = 'Verify Maarto application boot, database connectivity, writable directories, and routes';

    public function handle(): int
    {
        $failures = [];

        // 1. Database connectivity
        try {
            DB::connection()->getPdo();
            DB::select('SELECT 1');
            $this->line('[OK] Database connection verified.');
        } catch (Throwable $e) {
            $failures[] = 'Database connection failed: ' . $e->getMessage();
        }

        // 2. Writable directories
        $writablePaths = [
            storage_path(),
            storage_path('framework'),
            storage_path('logs'),
            base_path('bootstrap/cache'),
        ];

        foreach ($writablePaths as $path) {
            if (! is_dir($path) || ! is_writable($path)) {
                $failures[] = "Directory is not writable: {$path}";
            }
        }
        if (empty($failures)) {
            $this->line('[OK] Storage and cache directories are writable.');
        }

        // 3. Required routes
        $requiredRoutes = $this->option('require-route');
        if (empty($requiredRoutes)) {
            $requiredRoutes = ['home', 'login', 'admin.login'];
        }

        foreach ($requiredRoutes as $routeName) {
            if (! Route::has($routeName)) {
                $failures[] = "Required named route missing: {$routeName}";
            }
        }
        $this->line('[OK] Required routes checked (' . implode(', ', $requiredRoutes) . ').');

        // 4. App key check
        if (empty(config('app.key'))) {
            $failures[] = 'APP_KEY is not configured.';
        } else {
            $this->line('[OK] Application key is present.');
        }

        if (! empty($failures)) {
            foreach ($failures as $failure) {
                $this->error("[FAIL] {$failure}");
            }

            return self::FAILURE;
        }

        $this->info('Health check passed.');

        return self::SUCCESS;
    }
}
