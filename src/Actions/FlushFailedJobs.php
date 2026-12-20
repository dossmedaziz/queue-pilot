<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\AuditLog;

/**
 * Delete every failed job (or those that failed more than $hours ago), from
 * QueuePilot and from Laravel's failed_jobs, like `php artisan queue:flush`.
 */
class FlushFailedJobs
{
    public function __construct(
        protected NativeFailedJobs $native,
        protected AuditLog $audit,
    ) {}

    public function handle(?int $hours = null): int
    {
        $this->native->flush($hours);

        $failed = TrackedJob::query()
            ->where('status', JobStatus::Failed->value)
            ->when($hours !== null, fn ($query) => $query->where('failed_at', '<', now()->subHours((int) $hours)));

        // In chunks, by id: MySQL can't update a table with a subquery on
        // that same table, and one huge DELETE would lock it for long.
        $deleted = 0;

        $failed->select(['id', 'uuid'])->chunkById(1000, function ($jobs) use (&$deleted) {
            TrackedJob::query()
                ->whereIn('retried_from_uuid', $jobs->pluck('uuid')->all())
                ->update(['retried_from_uuid' => null]);

            $deleted += TrackedJob::query()->whereKey($jobs->pluck('id')->all())->delete();
        });

        $this->audit->record('failed.flush', ['hours' => $hours, 'deleted' => $deleted]);

        return $deleted;
    }
}
