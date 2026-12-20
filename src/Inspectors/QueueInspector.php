<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

/**
 * Reads live state straight from a queue backend.
 *
 * Implementations must never throw: report problems through
 * QueueSize::unavailable() / empty results instead.
 */
interface QueueInspector
{
    /**
     * What this inspector can report, e.g. ['size' => true, 'delayed' => false, ...].
     *
     * @return array{size: bool, delayed: bool, reserved: bool, pending_jobs: bool, queues: bool}
     */
    public function capabilities(): array;

    public function size(string $queue): QueueSize;

    /**
     * The next jobs waiting in the queue, oldest first.
     *
     * @return list<PendingJob>
     */
    public function pendingJobs(string $queue, int $limit = 25): array;

    /**
     * Queue names the backend currently holds jobs for.
     *
     * @return list<string>
     */
    public function queues(): array;
}
