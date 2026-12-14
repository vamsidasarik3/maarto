<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeploymentModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_deploy_modules_list_and_validate_succeeds_for_enabled_module(): void
    {
        $this->artisan('deploy:modules list')
            ->assertSuccessful();

        $this->artisan('deploy:modules validate authentication --json')
            ->assertSuccessful();
    }

    public function test_deploy_modules_validate_fails_for_unknown_or_disabled_module(): void
    {
        $this->artisan('deploy:modules validate unknown_module')
            ->assertFailed();

        $this->artisan('deploy:modules validate payment')
            ->assertFailed();
    }

    public function test_deploy_modules_validate_fails_when_dependency_is_missing_or_disabled(): void
    {
        config()->set('deployment-modules.modules.orders.enabled', true);

        // 'orders' depends on 'payment' which is disabled
        $this->artisan('deploy:modules validate orders')
            ->assertFailed();
    }

    public function test_migrate_module_skips_already_executed_migrations(): void
    {
        $beforeCount = DB::table('migrations')->count();

        $this->artisan('deploy:migrate-module authentication')
            ->assertSuccessful()
            ->expectsOutputToContain('Already executed');

        $this->assertSame($beforeCount, DB::table('migrations')->count());
    }

    public function test_health_check_command_passes(): void
    {
        $this->artisan('deploy:health-check')
            ->assertSuccessful()
            ->expectsOutputToContain('Health check passed.');
    }
}
