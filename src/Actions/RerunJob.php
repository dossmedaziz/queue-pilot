<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\AuditLog;

/**
 * Dispatch a completed job again from its stored payload, as a new
 * tracked copy linked to the original.
 */
class RerunJob
{
    public function __construct(
        protected Requeuer $requeuer,
        protected AuditLog $audit,
    ) {}

    public function refusal(TrackedJob $job): ?string
    {
        return match (true) {
            $job->status !== JobStatus::Completed => 'Only completed jobs can be re-run. Failed jobs can be retried.',
            ! config('queue-pilot.store_payload', true) && $job->payload === null => 'Payload storage is disabled (queue-pilot.store_payload), so this job cannot be re-run.',
            ! $job->hasStoredPayload() => 'The stored payload is missing or was truncated, so this job cannot be re-run.',
            $this->requeuer->isBatched((string) $job->payload) => 'Jobs that belong to a batch cannot be re-run: their batch has already finished.',
            default => null,
        };
    }

    public function handle(TrackedJob $job, ?string $queue = null): TrackedJob
    {
        if (($reason = $this->refusal($job)) !== null) {
            throw ActionException::because($reason);
        }

        $targetQueue = $queue ?? $job->queue;
        $copy = $this->requeuer->push($job, (string) $job->payload, $job->connection, $targetQueue);

        $this->audit->record('job.rerun', [
            'uuid' => $job->uuid,
            'rerun_uuid' => $copy->uuid,
            'job_class' => $job->job_class,
            'connection' => $job->connection,
            'queue' => $targetQueue,
        ]);

        return $copy;
    }
}
