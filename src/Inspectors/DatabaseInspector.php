<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Reads the `jobs` table of the database queue driver.
 */
class DatabaseInspector implements QueueInspector
{
    public function __construct(
        protected ConnectionInterface $db,
        protected string $table = 'jobs',
    ) {}

    public function capabilities(): array
    {
        return ['size' => true, 'delayed' => true, 'reserved' => true, 'pending_jobs' => true, 'queues' => true];
    }

    public function size(string $queue): QueueSize
    {
        try {
            $now = Carbon::now()->getTimestamp();

            $row = $this->table()
                ->where('queue', $queue)
                ->selectRaw(
                    'sum(case when reserved_at is null and available_at <= ? then 1 else 0 end) as pending, '.
                    'sum(case when reserved_at is null and available_at > ? then 1 else 0 end) as delayed, '.
                    'sum(case when reserved_at is not null then 1 else 0 end) as reserved',
                    [$now, $now],
                )
                ->first();

            return new QueueSize(
                pending: (int) ($row->pending ?? 0),
                delayed: (int) ($row->delayed ?? 0),
                reserved: (int) ($row->reserved ?? 0),
            );
        } catch (Throwable $e) {
            return QueueSize::unavailable($e->getMessage());
        }
    }

    public function pendingJobs(string $queue, int $limit = 25): array
    {
        try {
            return $this->table()
                ->where('queue', $queue)
                ->orderBy('available_at')
                ->orderBy('id')
                ->limit($limit)
                ->get(['payload', 'attempts', 'reserved_at', 'available_at', 'created_at'])
                ->map(fn ($row) => PendingJob::fromPayload(
                    (string) $row->payload,
                    availableAt: Carbon::createFromTimestamp((int) $row->available_at, date_default_timezone_get()),
                    queuedAt: Carbon::createFromTimestamp((int) $row->created_at, date_default_timezone_get()),
                    attempts: (int) $row->attempts,
                    reserved: $row->reserved_at !== null,
                ))
                ->filter()
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function queues(): array
    {
        try {
            return array_values($this->table()->distinct()->orderBy('queue')->pluck('queue')->map(fn ($q) => (string) $q)->all());
        } catch (Throwable) {
            return [];
        }
    }

    protected function table(): Builder
    {
        return $this->db->table($this->table);
    }
}
