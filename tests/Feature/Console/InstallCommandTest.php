<?php

use Dossmedaziz\QueuePilot\Support\Assets;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;

// These tests publish into Testbench's Laravel skeleton: remove what they add.
function removePublishedQueuePilotFiles(): void
{
    $files = new Filesystem;

    $files->delete(config_path('queue-pilot.php'));
    $files->delete($files->glob(database_path('migrations/*_create_queue_pilot_*_table.php')));
}

beforeEach(fn () => removePublishedQueuePilotFiles());

afterEach(function () {
    removePublishedQueuePilotFiles();

    // Leave the workbench with a complete, current copy of the assets.
    if (app(Assets::class)->status() !== 'current') {
        $this->artisan('queue-pilot:publish', ['--force' => true])->run();
    }
});

function publishedAssetsPath(string $file = ''): string
{
    return rtrim(app(Assets::class)->publishedPath().'/'.$file, '/');
}

describe('queue-pilot:publish', function () {
    it('publishes the assets when they are missing', function () {
        (new Filesystem)->deleteDirectory(publishedAssetsPath());

        $this->artisan('queue-pilot:publish')
            ->expectsOutputToContain('assets were published')
            ->assertSuccessful();

        expect(app(Assets::class)->status())->toBe('current')
            ->and(file_get_contents(publishedAssetsPath('manifest.json')))
            ->toBe(file_get_contents(app(Assets::class)->packageManifestPath()));
    });

    it('does nothing when the assets are up to date', function () {
        $this->artisan('queue-pilot:publish', ['--force' => true])->run();
        file_put_contents(publishedAssetsPath('marker.txt'), 'x');

        $this->artisan('queue-pilot:publish')
            ->expectsOutputToContain('already up to date')
            ->assertSuccessful();

        expect(publishedAssetsPath('marker.txt'))->toBeFile();
    });

    it('replaces outdated assets and removes files of the previous build', function (array $options) {
        $this->artisan('queue-pilot:publish', ['--force' => true])->run();
        file_put_contents(publishedAssetsPath('assets/app-OLDHASH.js'), '// old build');

        if ($options === []) {
            file_put_contents(publishedAssetsPath('manifest.json'), '{}');
            expect(app(Assets::class)->status())->toBe('outdated');
        }

        $this->artisan('queue-pilot:publish', $options)
            ->expectsOutputToContain('assets were published')
            ->assertSuccessful();

        expect(app(Assets::class)->status())->toBe('current')
            ->and(publishedAssetsPath('assets/app-OLDHASH.js'))->not->toBeFile();
    })->with([
        'outdated' => [[]],
        'forced' => [['--force' => true]],
    ]);
});

describe('queue-pilot:install', function () {
    it('publishes only the migrations that are missing, in order', function () {
        $this->artisan('queue-pilot:install')->run();
        (new Filesystem)->delete(glob(database_path('migrations/*_create_queue_pilot_metrics_table.php')));
        $this->travel(1)->hour();

        $this->artisan('queue-pilot:install')->assertSuccessful();

        $names = array_map('basename', glob(database_path('migrations/*_create_queue_pilot_*_table.php')));

        expect($names)->toHaveCount(2)
            ->and($names[0])->toEndWith('_create_queue_pilot_jobs_table.php')
            ->and($names[1])->toEndWith('_create_queue_pilot_metrics_table.php');
    });

    it('publishes the config, migrations and assets, then prints the next steps', function () {
        (new Filesystem)->deleteDirectory(publishedAssetsPath());

        // Laravel 11/12 match each expected string against a separate write,
        // and the next steps are written at once: check the whole output.
        expect(Artisan::call('queue-pilot:install'))->toBe(0)
            ->and(Artisan::output())->toContain(
                'php artisan migrate',
                url('queue-pilot'),
                'viewQueuePilot',
                "Schedule::command('queue-pilot:prune')",
            );

        expect(config_path('queue-pilot.php'))->toBeFile()
            ->and(glob(database_path('migrations/*_create_queue_pilot_jobs_table.php')))->toHaveCount(1)
            ->and(glob(database_path('migrations/*_create_queue_pilot_metrics_table.php')))->toHaveCount(1)
            ->and(app(Assets::class)->status())->toBe('current');
    });

    it('can run again without overwriting the config or duplicating migrations', function () {
        $this->artisan('queue-pilot:install')->assertSuccessful();
        file_put_contents(config_path('queue-pilot.php'), "<?php\n\nreturn ['path' => 'edited'];\n");

        // Migrations are published with the current time in their name.
        $this->travel(1)->hour();

        $this->artisan('queue-pilot:install')
            ->expectsOutputToContain('migrations are already published')
            ->assertSuccessful();

        expect(file_get_contents(config_path('queue-pilot.php')))->toContain("'edited'")
            ->and(glob(database_path('migrations/*_create_queue_pilot_*_table.php')))->toHaveCount(2);
    });
});

it('reports its state in `php artisan about`', function () {
    $this->artisan('about', ['--only' => 'queuepilot'])
        ->expectsOutputToContain('QueuePilot')
        ->expectsOutputToContain('/queue-pilot')
        ->assertSuccessful();
});
