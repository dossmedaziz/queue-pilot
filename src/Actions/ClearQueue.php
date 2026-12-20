<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\AuditLog;
use Illuminate\Contracts\Queue\ClearableQueue;
use Illuminate\Queue\QueueManager;

/**
 * Delete every job waiting on a queue, like `php artisan queue:clear`,
 * and drop the tracked records of the jobs that were waiting.
 */
class ClearQueue
{
    public function __construct(
        protected QueueManager $queues,
        protected AuditLog $audit,
    ) {}

    public function supports(string $connection): bool
    {
        try {
            return $this->queues->connection($connection) instanceof ClearableQueue;
        } catch (\Throwable) {
            return false;
        }
    }

    public function handle(string $connection, string $queue): int
    {
        if (! $this->supports($connection)) {
            throw ActionException::because("The [{$connection}] connection's driver cannot be cleared.");
        }

        /** @var ClearableQueue $instance */
        $instance = $this->queues->connection($connection);
        $cleared = (int) $instance->clear($queue);

        TrackedJob::query()
            ->where('connection', $connection)
            ->where('queue', $queue)
            ->whereIn('status', array_map(fn (JobStatus $status) => $status->value, JobStatus::pending()))
            ->delete();

        $this->audit->record('queue.clear', ['connection' => $connection, 'queue' => $queue, 'cleared' => $cleared]);

        return $cleared;
    }
}
