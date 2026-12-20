<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Dossmedaziz\QueuePilot\Support\AuditLog;
use Illuminate\Queue\QueueManager;

/**
 * Pause or resume processing of a queue (Laravel 12+: workers skip paused
 * queues until they are resumed).
 */
class PauseQueue
{
    public function __construct(
        protected QueueManager $queues,
        protected AuditLog $audit,
    ) {}

    public static function supported(): bool
    {
        return method_exists(QueueManager::class, 'pause');
    }

    public function isPaused(string $connection, string $queue): ?bool
    {
        if (! static::supported()) {
            return null;
        }

        try {
            return (bool) $this->queues->isPaused($connection, $queue);
        } catch (\Throwable) {
            return null;
        }
    }

    public function pause(string $connection, string $queue): void
    {
        $this->ensureSupported();
        $this->queues->pause($connection, $queue);
        $this->audit->record('queue.pause', ['connection' => $connection, 'queue' => $queue]);
    }

    public function resume(string $connection, string $queue): void
    {
        $this->ensureSupported();
        $this->queues->resume($connection, $queue);
        $this->audit->record('queue.resume', ['connection' => $connection, 'queue' => $queue]);
    }

    protected function ensureSupported(): void
    {
        if (! static::supported()) {
            throw ActionException::because('Pausing queues requires Laravel 12 or newer.');
        }
    }
}
