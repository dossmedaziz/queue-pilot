<?php

namespace Dossmedaziz\QueuePilot\Console;

use Dossmedaziz\QueuePilot\Actions\ActionException;
use Dossmedaziz\QueuePilot\Actions\RetryJob;
use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Repositories\JobRepository;
use Dossmedaziz\QueuePilot\Support\AuditLog;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand(name: 'queue-pilot:retry')]
class RetryCommand extends Command
{
    protected $signature = 'queue-pilot:retry
        {uuid* : The UUID of a failed job (several are allowed), or "all"}
        {--queue= : Push the jobs onto this queue instead of their original one}';

    protected $description = 'Retry failed jobs, like the dashboard\'s Retry button';

    public function handle(JobRepository $jobs, RetryJob $retry, NativeFailedJobs $native, AuditLog $audit): int
    {
        $queue = $this->option('queue');

        if ($queue !== null && (! is_string($queue) || trim($queue) === '')) {
            $this->components->error('The --queue option needs a queue name.');

            return self::INVALID;
        }

        // Failures recorded before QueuePilot was installed live only in failed_jobs.
        $this->importNativeFailures($native);

        /** @var list<string> $uuids */
        $uuids = array_values(array_unique((array) $this->argument('uuid')));

        return in_array('all', $uuids, true)
            ? $this->retryAll($retry, $audit, $queue)
            : $this->retryEach($jobs, $retry, $uuids, $queue);
    }

    /**
     * @param  list<string>  $uuids
     */
    protected function retryEach(JobRepository $jobs, RetryJob $retry, array $uuids, ?string $queue): int
    {
        $failed = false;

        foreach ($uuids as $uuid) {
            $job = $jobs->find($uuid);

            if ($job === null) {
                $this->components->error("No job [{$uuid}] was found.");
                $failed = true;

                continue;
            }

            try {
                $copy = $retry->handle($job, $queue);
            } catch (ActionException $e) {
                $this->components->error("Job [{$uuid}] was not retried: {$e->getMessage()}");
                $failed = true;

                continue;
            }

            $this->components->info($copy->uuid === $job->uuid
                ? "Pushed job [{$uuid}] back onto the [{$copy->queue}] queue."
                : "Pushed job [{$uuid}] back onto the [{$copy->queue}] queue as [{$copy->uuid}].");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    protected function retryAll(RetryJob $retry, AuditLog $audit, ?string $queue): int
    {
        // Failed jobs that were already retried have a newer copy to retry instead.
        $query = TrackedJob::query()->status(JobStatus::Failed)->whereDoesntHave('retries');
        $total = $query->count();

        if ($total === 0) {
            $this->components->info('There are no failed jobs to retry.');

            return self::SUCCESS;
        }

        $retried = 0;
        $skipped = [];

        $this->withProgressBar($query->lazyById(200), function (TrackedJob $job) use ($retry, $queue, &$retried, &$skipped) {
            try {
                $retry->handle($job, $queue, audit: false);
                $retried++;
            } catch (ActionException $e) {
                $skipped[$job->uuid] = $e->getMessage();
            } catch (Throwable $e) {
                report($e);
                $skipped[$job->uuid] = $e->getMessage();
            }
        });

        $this->newLine(2);

        $audit->record('bulk.retry', array_filter([
            'all_matching' => true,
            'queue' => $queue,
            'selected' => $total,
            'processed' => $retried,
            'skipped' => count($skipped),
        ], fn ($value) => $value !== null));

        $this->components->info('Retried '.number_format($retried).' '.($retried === 1 ? 'job' : 'jobs').'.');

        if ($skipped !== []) {
            $this->components->warn('Skipped '.number_format(count($skipped)).' that could not be retried'.($this->output->isVerbose() ? ':' : ' (use -v to list them).'));

            if ($this->output->isVerbose()) {
                foreach ($skipped as $uuid => $reason) {
                    $this->components->twoColumnDetail($uuid, $reason);
                }
            }
        }

        return self::SUCCESS;
    }

    protected function importNativeFailures(NativeFailedJobs $native): void
    {
        // sync() imports at most $limit records per call: repeat until done.
        for ($i = 0; $i < 1000 && $native->sync(500) === 500; $i++);
    }
}
