<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

use Dossmedaziz\QueuePilot\Support\Savepoint;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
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
            $now = Date::now()->getTimestamp();

            $row = Savepoint::run($this->db, fn () => $this->table()
                ->where('queue', $queue)
                ->selectRaw(
                    // "delayed" is a reserved word in MySQL: suffix the aliases.
                    'sum(case when reserved_at is null and available_at <= ? then 1 else 0 end) as pending_count, '.
                    'sum(case when reserved_at is null and available_at > ? then 1 else 0 end) as delayed_count, '.
                    'sum(case when reserved_at is not null then 1 else 0 end) as reserved_count',
                    [$now, $now],
                )
                ->first());

            return new QueueSize(
                pending: (int) ($row->pending_count ?? 0),
                delayed: (int) ($row->delayed_count ?? 0),
                reserved: (int) ($row->reserved_count ?? 0),
            );
        } catch (Throwable $e) {
            return QueueSize::unavailable($e->getMessage());
        }
    }

    public function pendingJobs(string $queue, int $limit = 25): array
    {
        try {
            return Savepoint::run($this->db, fn () => $this->table()
                ->where('queue', $queue)
                ->orderBy('available_at')
                ->orderBy('id')
                ->limit($limit)
                ->get(['payload', 'attempts', 'reserved_at', 'available_at', 'created_at']))
                ->map(fn ($row) => PendingJob::fromPayload(
                    (string) $row->payload,
                    availableAt: Date::createFromTimestamp((int) $row->available_at, date_default_timezone_get()),
                    queuedAt: Date::createFromTimestamp((int) $row->created_at, date_default_timezone_get()),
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
            $queues = Savepoint::run($this->db, fn () => $this->table()->distinct()->orderBy('queue')->pluck('queue'));

            return array_values($queues->map(fn ($q) => (string) $q)->all());
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * A query on the jobs table. Errors are reported, not thrown, so each
     * public method runs its query in a savepoint: see Savepoint.
     */
    protected function table(): Builder
    {
        return $this->db->table($this->table);
    }
}
