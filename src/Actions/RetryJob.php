<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\AuditLog;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\JobRetryRequested;

/**
 * Push a failed job back onto its queue, like `php artisan queue:retry`.
 *
 * The retry is tracked as a new job (a new UUID, linked through
 * retried_from_uuid) so the original failure stays visible in its history.
 * The native failed_jobs record, if any, is removed, as queue:retry does.
 */
class RetryJob
{
    public function __construct(
        protected Requeuer $requeuer,
        protected NativeFailedJobs $native,
        protected Dispatcher $events,
        protected AuditLog $audit,
    ) {}

    /**
     * Why the job cannot be retried, or null when it can.
     */
    public function refusal(TrackedJob $job, bool $hasNativeRecord): ?string
    {
        return match (true) {
            $job->status !== JobStatus::Failed => 'Only failed jobs can be retried.',
            $job->retries()->exists() => 'This job has already been retried. Retry its latest copy instead.',
            ! $hasNativeRecord && ! $job->hasStoredPayload() => 'There is no payload to retry this job with: it is no longer in failed_jobs and its stored payload is missing or truncated.',
            default => null,
        };
    }

    public function handle(TrackedJob $job, ?string $queue = null, bool $audit = true): TrackedJob
    {
        $record = $job->status === JobStatus::Failed ? $this->native->find($job->uuid) : null;

        if (($reason = $this->refusal($job, $record !== null)) !== null) {
            throw ActionException::because($reason);
        }

        $payload = $record !== null ? (string) $record->payload : (string) $job->payload;
        $connection = $record !== null ? (string) ($record->connection ?? $job->connection) : $job->connection;
        $targetQueue = $queue ?? $job->queue;

        if ($record !== null) {
            $this->events->dispatch(new JobRetryRequested($record));
        }

        $retry = $this->requeuer->push($job, $payload, $connection, $targetQueue, keepUuid: $this->requeuer->isBatched($payload));

        if ($record !== null) {
            $this->native->forget([$job->uuid]);
        }

        if ($audit) {
            $this->audit->record('job.retry', [
                'uuid' => $job->uuid,
                'retry_uuid' => $retry->uuid,
                'job_class' => $job->job_class,
                'connection' => $connection,
                'queue' => $targetQueue,
            ]);
        }

        return $retry;
    }
}
