<?php

namespace Dossmedaziz\QueuePilot\Console;

use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'queue-pilot:install')]
class InstallCommand extends Command
{
    protected $signature = 'queue-pilot:install';

    protected $description = 'Install QueuePilot: publish its config, migrations and frontend assets';

    public function handle(Filesystem $files): int
    {
        $this->components->info('Installing QueuePilot.');

        // Files that were already published (an edited config, the migrations
        // of an earlier install) are left alone.
        $this->call('vendor:publish', ['--tag' => 'queue-pilot-config']);
        $this->publishMigrations($files);

        if ($this->call('queue-pilot:publish') !== self::SUCCESS) {
            return self::FAILURE;
        }

        $this->components->info('QueuePilot is installed. Next steps:');

        $this->components->bulletList([
            'Create the tables: <comment>php artisan migrate</comment>',
            'Open the dashboard: <comment>'.$this->dashboardUrl().'</comment>',
            'Outside the local environment, allow access with the <comment>viewQueuePilot</comment> gate or <comment>QueuePilot::auth()</comment>',
            'Schedule pruning in routes/console.php: <comment>Schedule::command(\'queue-pilot:prune\')->hourly();</comment>',
            'After upgrading the package, run <comment>php artisan queue-pilot:publish</comment> (Laravel\'s default composer.json does it for you through the laravel-assets tag)',
        ]);

        return self::SUCCESS;
    }

    /**
     * Publish the package migrations the app does not have yet. Unlike
     * vendor:publish, this never adds a second copy (with a new timestamp)
     * of a migration that was published by an earlier install.
     */
    protected function publishMigrations(Filesystem $files): void
    {
        $source = dirname(__DIR__, 2).'/database/migrations';
        $target = $this->laravel->databasePath('migrations');
        $published = [];
        $now = now();

        foreach ($files->glob($source.'/*.php') as $migration) {
            $name = (string) preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($migration));

            if ($files->glob($target.'/*_'.$name) !== []) {
                continue;
            }

            $files->ensureDirectoryExists($target);
            // One second apart, so they keep their order.
            $files->copy($migration, $to = $target.'/'.$now->copy()->addSeconds(count($published))->format('Y_m_d_His').'_'.$name);
            $published[] = $to;
        }

        if ($published === []) {
            $this->components->info('QueuePilot\'s migrations are already published.');

            return;
        }

        $this->components->info('Published QueuePilot\'s migrations.');

        foreach ($published as $path) {
            $this->components->twoColumnDetail(str_replace($this->laravel->basePath().'/', '', $path), '<fg=green;options=bold>DONE</>');
        }
    }

    protected function dashboardUrl(): string
    {
        $name = QueuePilot::ROUTE_PREFIX.'dashboard';

        return Route::has($name) ? route($name) : url((string) config('queue-pilot.path', 'queue-pilot'));
    }
}
