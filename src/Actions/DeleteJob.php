<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\AuditLog;

/**
 * Remove finished jobs from QueuePilot, and failed ones from Laravel's
 * failed_jobs too ("forget"). Jobs still waiting or running are refused:
 * deleting their record would not take them off the queue.
 */
class DeleteJob
{
    public function __construct(
        protected NativeFailedJobs $native,
        protected AuditLog $audit,
    ) {}

    public function refusal(TrackedJob $job): ?string
    {
        return $job->status->isFinal()
            ? null
            : 'Only completed or failed jobs can be deleted. This job is still '.strtolower($job->status->label()).'.';
    }

    public function handle(TrackedJob $job): void
    {
        if (($reason = $this->refusal($job)) !== null) {
            throw ActionException::because($reason);
        }

        $this->deleteMany([$job->uuid]);

        $this->audit->record('job.delete', [
            'uuid' => $job->uuid,
            'job_class' => $job->job_class,
            'status' => $job->status->value,
        ]);
    }

    /**
     * Delete the finished jobs among the given UUIDs; returns how many.
     *
     * @param  list<string>  $uuids
     */
    public function deleteMany(array $uuids): int
    {
        $finished = TrackedJob::query()
            ->whereIn('uuid', $uuids)
            ->whereIn('status', [JobStatus::Completed->value, JobStatus::Failed->value])
            ->get(['uuid', 'status']);

        if ($finished->isEmpty()) {
            return 0;
        }

        $failed = $finished->where('status', JobStatus::Failed)->pluck('uuid')->all();

        if ($failed !== []) {
            $this->native->forget($failed);
        }

        $deleted = $finished->pluck('uuid')->all();

        // Copies of a deleted job lose their link to it.
        TrackedJob::query()->whereIn('retried_from_uuid', $deleted)->update(['retried_from_uuid' => null]);

        return TrackedJob::query()->whereIn('uuid', $deleted)->delete();
    }
}
