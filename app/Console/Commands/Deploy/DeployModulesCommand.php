<?php

namespace App\Console\Commands\Deploy;

use Illuminate\Console\Command;

class DeployModulesCommand extends Command
{
    protected $signature = 'deploy:modules
        {action=list : Action to perform: list or validate}
        {module? : Module key when validating}
        {--json : Output machine-readable JSON}';

    protected $description = 'List or validate configured Maarto deployment modules and dependencies';

    public function handle(): int
    {
        $action = $this->argument('action');
        $modules = config('deployment-modules.modules', []);

        if ($action === 'list') {
            if ($this->option('json')) {
                $this->line(json_encode($modules, JSON_PRETTY_PRINT));

                return self::SUCCESS;
            }

            $rows = [];
            foreach ($modules as $key => $cfg) {
                $rows[] = [
                    $key,
                    $cfg['branch'] ?? '-',
                    implode(', ', $cfg['dependencies'] ?? []) ?: '-',
                    count($cfg['migrations'] ?? []),
                    $cfg['status'] ?? 'planned',
                    ($cfg['enabled'] ?? false) ? 'Yes' : 'No',
                ];
            }

            $this->table(
                ['Module', 'Feature Branch', 'Dependencies', 'Migrations', 'Status', 'Enabled'],
                $rows
            );

            return self::SUCCESS;
        }

        if ($action === 'validate') {
            $moduleKey = (string) $this->argument('module');

            if ($moduleKey === '' || ! array_key_exists($moduleKey, $modules)) {
                $this->error("Unknown deployment module: '{$moduleKey}'.");

                return self::FAILURE;
            }

            $module = $modules[$moduleKey];

            if (! ($module['enabled'] ?? false)) {
                $this->error("Module '{$moduleKey}' is currently disabled (status: " . ($module['status'] ?? 'planned') . ').');

                return self::FAILURE;
            }

            $visited = [];
            $stack = [];
            $orderedMigrations = [];

            $resolve = function (string $key) use (&$resolve, &$visited, &$stack, &$orderedMigrations, $modules): ?string {
                if (in_array($key, $stack, true)) {
                    return "Circular dependency detected involving '{$key}'.";
                }
                if (in_array($key, $visited, true)) {
                    return null;
                }
                if (! array_key_exists($key, $modules)) {
                    return "Missing dependency module '{$key}' in config/deployment-modules.php.";
                }
                if (! ($modules[$key]['enabled'] ?? false)) {
                    return "Required dependency '{$key}' is not enabled for deployment.";
                }

                $stack[] = $key;
                foreach ($modules[$key]['dependencies'] ?? [] as $dep) {
                    $err = $resolve($dep);
                    if ($err !== null) {
                        return $err;
                    }
                }
                array_pop($stack);

                $visited[] = $key;
                foreach ($modules[$key]['migrations'] ?? [] as $migrationPath) {
                    if (! in_array($migrationPath, $orderedMigrations, true)) {
                        $orderedMigrations[] = $migrationPath;
                    }
                }

                return null;
            };

            $error = $resolve($moduleKey);
            if ($error !== null) {
                $this->error($error);

                return self::FAILURE;
            }

            // Validate migration files exist on disk
            foreach ($orderedMigrations as $path) {
                if (! file_exists(base_path($path))) {
                    $this->error("Configured migration file does not exist: {$path}");

                    return self::FAILURE;
                }
            }

            $payload = [
                'module' => $moduleKey,
                'name' => $module['name'] ?? $moduleKey,
                'branch' => $module['branch'] ?? "feature/{$moduleKey}",
                'dependencies' => $module['dependencies'] ?? [],
                'dependency_chain' => $visited,
                'migrations' => $module['migrations'] ?? [],
                'all_migrations' => $orderedMigrations,
                'test_commands' => $module['test_commands'] ?? [],
                'required_services' => $module['required_services'] ?? [],
            ];

            if ($this->option('json')) {
                $this->line(json_encode($payload, JSON_PRETTY_PRINT));
            } else {
                $this->info("Module '{$moduleKey}' validated successfully.");
            }

            return self::SUCCESS;
        }

        $this->error("Unsupported action '{$action}'. Use 'list' or 'validate'.");

        return self::FAILURE;
    }
}
