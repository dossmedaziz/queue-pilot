<?php

namespace Dossmedaziz\QueuePilot\Console;

use Dossmedaziz\QueuePilot\Support\Assets;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'queue-pilot:publish')]
class PublishCommand extends Command
{
    protected $signature = 'queue-pilot:publish
        {--force : Republish even when the published assets are already up to date}';

    protected $description = 'Publish QueuePilot\'s frontend assets to public/vendor/queue-pilot';

    public function handle(Assets $assets, Filesystem $files): int
    {
        if (! $this->option('force') && $assets->isPublished() && $this->matchesPackage($assets)) {
            $this->components->info('QueuePilot\'s assets are already up to date.');

            return self::SUCCESS;
        }

        // Builds use hashed file names: clear out the previous build's files
        // instead of leaving them next to the new ones.
        $target = $assets->publishedPath();

        if (is_dir($target) && ! is_link($target)) {
            $files->deleteDirectory($target);
        }

        $this->call('vendor:publish', ['--tag' => 'queue-pilot-assets', '--force' => true]);

        if (! $assets->isPublished() || ! $this->matchesPackage($assets)) {
            $this->components->error("QueuePilot's assets could not be published to [{$target}].");

            return self::FAILURE;
        }

        $this->components->info('QueuePilot\'s assets were published.');

        return self::SUCCESS;
    }

    /**
     * Compare the published manifest with the package's own, ignoring a
     * running Vite dev server (which Assets::isCurrent() treats as current).
     */
    protected function matchesPackage(Assets $assets): bool
    {
        $package = $assets->packageManifestPath();
        $published = $assets->publishedManifestPath();

        return is_file($package) && is_file($published) && md5_file($package) === md5_file($published);
    }
}
