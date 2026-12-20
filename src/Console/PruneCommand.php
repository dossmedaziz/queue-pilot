<?php

namespace Dossmedaziz\QueuePilot\Console;

use Dossmedaziz\QueuePilot\Actions\PruneJobs;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'queue-pilot:prune')]
class PruneCommand extends Command
{
    protected $signature = 'queue-pilot:prune
        {--hours= : Delete jobs older than this many hours, whatever their status (default: the retention config)}';

    protected $description = 'Delete tracked jobs and metrics past their retention period';

    public function handle(PruneJobs $prune): int
    {
        $hours = $this->option('hours');
        $hours = is_int($hours) ? (string) $hours : $hours;

        if ($hours !== null && (! is_string($hours) || ! ctype_digit($hours))) {
            $this->components->error('The --hours option must be a whole number of hours (0 or more).');

            return self::INVALID;
        }

        $result = $prune->handle($hours === null ? null : (int) $hours);

        foreach ($result->jobs as $status => $count) {
            if ($count > 0) {
                $this->components->twoColumnDetail("Pruned {$status} jobs", number_format($count));
            }
        }

        foreach ($result->skipped as $status) {
            $this->components->warn("Skipped {$status} jobs: Laravel's failed-job store could not be read.");
        }

        $this->components->info(sprintf(
            'Pruned %s %s and %s metric %s.',
            number_format($result->totalJobs()),
            $result->totalJobs() === 1 ? 'tracked job' : 'tracked jobs',
            number_format($result->metrics),
            $result->metrics === 1 ? 'bucket' : 'buckets',
        ));

        return self::SUCCESS;
    }
}
