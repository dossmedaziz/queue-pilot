<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

/**
 * Fallback for drivers with nothing to inspect (sync, null, unknown drivers).
 */
class NullInspector implements QueueInspector
{
    public function capabilities(): array
    {
        return ['size' => false, 'delayed' => false, 'reserved' => false, 'pending_jobs' => false, 'queues' => false];
    }

    public function size(string $queue): QueueSize
    {
        return new QueueSize;
    }

    public function pendingJobs(string $queue, int $limit = 25): array
    {
        return [];
    }

    public function queues(): array
    {
        return [];
    }
}
