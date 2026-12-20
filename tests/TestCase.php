<?php

namespace Dossmedaziz\QueuePilot\Tests;

use Carbon\CarbonImmutable;
use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\QueuePilotServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;
    use WithWorkbench;

    protected function setUp(): void
    {
        parent::setUp();

        QueuePilot::flushState();

        // Many apps (including Laravel's starter kits) call
        // Date::use(CarbonImmutable::class); QUEUE_PILOT_IMMUTABLE_DATES=1
        // runs the whole suite that way.
        if (env('QUEUE_PILOT_IMMUTABLE_DATES')) {
            Date::use(CarbonImmutable::class);
        }
    }

    protected function tearDown(): void
    {
        Date::useDefault();

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [
            InertiaServiceProvider::class,
            QueuePilotServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        // SQLite in memory by default; CI also runs the suite on MySQL,
        // MariaDB and PostgreSQL (DB_CONNECTION + Testbench's DB_* settings).
        $connection = (string) env('DB_CONNECTION', 'testing');

        $app['config']->set('database.default', $connection);
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('queue.failed.database', $connection);
        $app['config']->set('queue.failed.driver', 'database-uuids');

        // assertInertia()->component() also checks the React page file exists
        // (inertia-laravel 3 reads inertia.pages.*, 2.x inertia.testing.page_*).
        $pages = [dirname(__DIR__).'/resources/js/Pages'];

        $app['config']->set('inertia.testing.ensure_pages_exist', true);
        $app['config']->set('inertia.pages.paths', $pages);
        $app['config']->set('inertia.pages.extensions', ['tsx']);
        $app['config']->set('inertia.testing.page_paths', $pages);
        $app['config']->set('inertia.testing.page_extensions', ['tsx']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadLaravelMigrations();
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
