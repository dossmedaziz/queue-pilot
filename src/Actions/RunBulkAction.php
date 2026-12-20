<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Dossmedaziz\QueuePilot\Jobs\ProcessBulkAction;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\AuditLog;
use Dossmedaziz\QueuePilot\Support\Savepoint;
use Illuminate\Contracts\Bus\Dispatcher as BusDispatcher;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Retry or delete many jobs. Up to queue-pilot.bulk.batch_threshold jobs
 * are handled during the request; more are split into chunks of
 * queue-pilot.bulk.chunk_size and processed by a queued Bus::batch.
 */
class RunBulkAction
{
    public function __construct(
        protected RetryJob $retry,
        protected DeleteJob $delete,
        protected AuditLog $audit,
        protected LoggerInterface $logger,
    ) {}

    /**
     * @param  iterable<string>  $uuids  Candidate UUIDs (already narrowed to the
     *                                   action's statuses where possible).
     * @param  array<string, mixed>  $context  Extra audit context (e.g. filters).
     */
    public function handle(BulkAction $action, iterable $uuids, array $context = []): BulkOutcome
    {
        // Anything that is not a UUID cannot match a job (and PostgreSQL's
        // uuid column would reject it).
        $uuids = array_values(array_unique(array_filter(
            is_array($uuids) ? $uuids : iterator_to_array($uuids, false),
            fn (string $uuid) => Str::isUuid($uuid),
        )));
        $threshold = max(1, (int) config('queue-pilot.bulk.batch_threshold', 100));

        if (count($uuids) > $threshold) {
            $outcome = $this->queue($action, $uuids);
        } else {
            [$processed, $skipped] = $this->process($action, $uuids);
            $outcome = new BulkOutcome($action, count($uuids), $processed, $skipped);
        }

        $this->audit->record("bulk.{$action->value}", $context + [
            'selected' => $outcome->selected,
            'processed' => $outcome->queued ? null : $outcome->processed,
            'skipped' => $outcome->queued ? null : $outcome->skipped,
            'batch_id' => $outcome->batchId,
            'queued' => $outcome->queued,
        ]);

        return $outcome;
    }

    /**
     * Apply the action to one chunk of UUIDs now. Returns [processed, skipped].
     *
     * @param  list<string>  $uuids
     * @return array{int, int}
     */
    public function process(BulkAction $action, array $uuids): array
    {
        if ($action === BulkAction::Delete) {
            $deleted = $this->delete->deleteMany($uuids);

            return [$deleted, count($uuids) - $deleted];
        }

        $processed = 0;

        foreach (TrackedJob::query()->whereIn('uuid', $uuids)->get() as $job) {
            try {
                $this->retry->handle($job, audit: false);
                $processed++;
            } catch (ActionException) {
                // Not retryable (already retried, no payload...): counted as skipped.
            } catch (Throwable $e) {
                $this->logger->warning("[QueuePilot] Bulk retry of job {$job->uuid} failed: {$e->getMessage()}", ['exception' => $e]);
            }
        }

        return [$processed, count($uuids) - $processed];
    }

    /**
     * @param  list<string>  $uuids
     */
    protected function queue(BulkAction $action, array $uuids): BulkOutcome
    {
        $chunkSize = max(1, (int) config('queue-pilot.bulk.chunk_size', 100));
        $connection = config('queue-pilot.bulk.connection');
        $queue = config('queue-pilot.bulk.queue');

        $jobs = array_map(
            fn (array $chunk) => new ProcessBulkAction($action, $chunk),
            array_chunk($uuids, $chunkSize),
        );

        try {
            $pending = Bus::batch($jobs)
                ->name('QueuePilot: '.$action->value.' '.number_format(count($uuids)).' jobs')
                ->allowFailures()
                ->when(is_string($connection) && $connection !== '', fn ($pending) => $pending->onConnection($connection))
                ->when(is_string($queue) && $queue !== '', fn ($pending) => $pending->onQueue($queue));

            // If job_batches is missing, don't abort a transaction the caller has open.
            $batch = Savepoint::run(DB::connection(config('queue.batching.database')), fn () => $pending->dispatch());

            return new BulkOutcome($action, count($uuids), batchId: $batch->id, queued: true);
        } catch (Throwable $e) {
            // No job_batches table (or no batch repository): queue the chunks on their own.
            $this->logger->info('[QueuePilot] Could not create a job batch, dispatching bulk chunks individually: '.$e->getMessage());

            foreach ($jobs as $job) {
                if (is_string($connection) && $connection !== '') {
                    $job->onConnection($connection);
                }

                if (is_string($queue) && $queue !== '') {
                    $job->onQueue($queue);
                }

                app(BusDispatcher::class)->dispatch($job);
            }

            return new BulkOutcome($action, count($uuids), queued: true);
        }
    }
}
