<?php

namespace Dossmedaziz\QueuePilot\Actions;

/**
 * What queue-pilot:prune deleted.
 */
final class PruneResult
{
    /**
     * Tracked jobs deleted, per status that has a retention.
     *
     * @var array<string, int>
     */
    public array $jobs = [];

    /**
     * Statuses left alone because the native failed-job store was unreadable.
     *
     * @var list<string>
     */
    public array $skipped = [];

    public int $metrics = 0;

    public function totalJobs(): int
    {
        return array_sum($this->jobs);
    }
}
