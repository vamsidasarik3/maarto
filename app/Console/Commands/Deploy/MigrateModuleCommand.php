<?php

namespace App\Console\Commands\Deploy;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class MigrateModuleCommand extends Command
{
    protected $signature = 'deploy:migrate-module
        {module : Module key from config/deployment-modules.php}
        {--with-dependencies : Also run pending migrations for enabled module dependencies}
        {--dry-run : Preview pending and already-executed migrations without running them}';

    protected $description = 'Execute only approved database migrations for a specific deployment module';

    public function handle(): int
    {
        $moduleKey = (string) $this->argument('module');
        $modules = config('deployment-modules.modules', []);

        if (! array_key_exists($moduleKey, $modules)) {
            $this->error("Unknown module '{$moduleKey}'.");

            return self::FAILURE;
        }

        $module = $modules[$moduleKey];
        if (! ($module['enabled'] ?? false)) {
            $this->error("Module '{$moduleKey}' is disabled for deployment.");

            return self::FAILURE;
        }

        $targetPaths = [];
        if ($this->option('with-dependencies')) {
            $visited = [];
            $collect = function (string $key) use (&$collect, &$visited, &$targetPaths, $modules): void {
                if (in_array($key, $visited, true) || ! isset($modules[$key])) {
                    return;
                }
                $visited[] = $key;
                foreach ($modules[$key]['dependencies'] ?? [] as $dep) {
                    $collect($dep);
                }
                foreach ($modules[$key]['migrations'] ?? [] as $path) {
                    if (! in_array($path, $targetPaths, true)) {
                        $targetPaths[] = $path;
                    }
                }
            };
            $collect($moduleKey);
        } else {
            $targetPaths = $module['migrations'] ?? [];
        }

        if (empty($targetPaths)) {
            $this->info("No migrations configured for module '{$moduleKey}'.");

            return self::SUCCESS;
        }

        $migrator = app('migrator');
        $ranMigrations = Schema::hasTable(config('database.migrations.table', 'migrations'))
            ? $migrator->getRepository()->getRan()
            : [];

        $executed = [];
        $skipped = [];

        foreach ($targetPaths as $relativePath) {
            $fullPath = base_path($relativePath);
            if (! file_exists($fullPath)) {
                $this->error("Migration file not found: {$relativePath}");

                return self::FAILURE;
            }

            $migrationName = pathinfo($relativePath, PATHINFO_FILENAME);

            if (in_array($migrationName, $ranMigrations, true)) {
                $skipped[] = $migrationName;
                $this->line("[SKIP] Already executed: {$migrationName}");
                continue;
            }

            if ($this->option('dry-run')) {
                $this->info("[DRY-RUN] Pending migration: {$relativePath}");
                continue;
            }

            $this->info("[MIGRATE] Running {$relativePath}...");
            $exitCode = Artisan::call('migrate', [
                '--path' => $relativePath,
                '--force' => true,
            ]);

            $output = trim(Artisan::output());
            if ($output !== '') {
                $this->line($output);
            }

            if ($exitCode !== 0) {
                Log::error('Module migration failed', [
                    'module' => $moduleKey,
                    'migration' => $relativePath,
                ]);
                $this->error("Migration failed: {$relativePath}");

                return self::FAILURE;
            }

            $executed[] = $migrationName;
            Log::info('Module migration executed', [
                'module' => $moduleKey,
                'migration' => $relativePath,
            ]);
        }

        $this->info(sprintf(
            'Module migration complete for %s: %d executed, %d skipped.',
            $moduleKey,
            count($executed),
            count($skipped)
        ));

        return self::SUCCESS;
    }
}
