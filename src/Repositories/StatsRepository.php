<?php

namespace Dossmedaziz\QueuePilot\Repositories;

use Carbon\CarbonInterface;
use Dossmedaziz\QueuePilot\Inspectors\InspectorManager;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\Sql;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Date;

/**
 * Aggregates for the dashboard, queue and failure views.
 */
class StatsRepository
{
    /**
     * Chart ranges: lookback, SQL truncation unit and bucket size (seconds).
     *
     * @var array<string, array{minutes: int, unit: string, step: int}>
     */
    public const RANGES = [
        '1h' => ['minutes' => 60, 'unit' => 'minute', 'step' => 60],
        '24h' => ['minutes' => 1440, 'unit' => 'minute', 'step' => 1800],
        '7d' => ['minutes' => 10080, 'unit' => 'hour', 'step' => 3600],
    ];

    public function __construct(
        protected JobRepository $jobs,
        protected InspectorManager $inspectors,
    ) {}

    /**
     * Headline numbers for the dashboard stat cards.
     *
     * @return array{queued: int, processing: int, completed: int, failed: int, throughput_per_minute: float, avg_runtime_ms: int|null, failure_rate: float|null}
     */
    public function overview(): array
    {
        $dayAgo = $this->date(now()->subDay());
        $hourAgo = $this->date(now()->subHour());

        $counts = TrackedJob::query()
            ->selectRaw('status, count(*) as aggregate')
            ->whereIn('status', [...array_map(fn (JobStatus $s) => $s->value, JobStatus::pending()), JobStatus::Processing->value])
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $completed = TrackedJob::query()->status(JobStatus::Completed)->where('finished_at', '>=', $dayAgo);
        $completedCount = (clone $completed)->count();
        $avgRuntime = (clone $completed)->avg('runtime_ms');

        $failedCount = TrackedJob::query()->status(JobStatus::Failed)->where('failed_at', '>=', $dayAgo)->count();

        $lastHour = TrackedJob::query()->status(JobStatus::Completed)->where('finished_at', '>=', $hourAgo)->count();

        $finished = $completedCount + $failedCount;

        return [
            'queued' => (int) ($counts[JobStatus::Queued->value] ?? 0)
                + (int) ($counts[JobStatus::Delayed->value] ?? 0)
                + (int) ($counts[JobStatus::Released->value] ?? 0),
            'processing' => (int) ($counts[JobStatus::Processing->value] ?? 0),
            'completed' => $completedCount,
            'failed' => $failedCount,
            'throughput_per_minute' => round($lastHour / 60, 2),
            'avg_runtime_ms' => $avgRuntime === null ? null : (int) round((float) $avgRuntime),
            'failure_rate' => $finished === 0 ? null : round($failedCount / $finished * 100, 2),
        ];
    }

    /**
     * Processed/failed counts over time, one point per bucket, oldest first.
     *
     * @return list<array{time: string, processed: int, failed: int}>
     */
    public function series(string $range): array
    {
        $config = self::RANGES[$range] ?? self::RANGES['1h'];
        $step = $config['step'];

        $now = now();
        $from = $now->copy()->subMinutes($config['minutes']);
        $from = $from->setTimestamp(intdiv($from->getTimestamp(), $step) * $step + $step);
        $buckets = [];

        for ($t = $from->getTimestamp(); $t <= $now->getTimestamp(); $t += $step) {
            $buckets[$t] = ['processed' => 0, 'failed' => 0];
        }

        foreach ($this->rawSeries($from, $config['unit']) as [$time, $processed, $failed]) {
            $ts = Date::parse($time)->getTimestamp();
            $bucket = $from->getTimestamp() + intdiv($ts - $from->getTimestamp(), $step) * $step;

            if (isset($buckets[$bucket])) {
                $buckets[$bucket]['processed'] += $processed;
                $buckets[$bucket]['failed'] += $failed;
            }
        }

        $series = [];

        foreach ($buckets as $timestamp => $counts) {
            $series[] = ['time' => Date::createFromTimestamp($timestamp, $now->getTimezone())->toIso8601String()] + $counts;
        }

        return $series;
    }

    /**
     * Per-queue numbers for the dashboard and the queues page. Pending counts
     * come from the queue backend when it can be inspected, otherwise from
     * tracking data.
     *
     * @return list<array{connection: string, queue: string, driver: string|null, pending: int|null, delayed: int|null, reserved: int|null, live: bool, processing: int, failed: int, avg_wait_ms: int|null, avg_runtime_ms: int|null, error: string|null}>
     */
    public function queues(): array
    {
        $db = $this->connection();
        $dayAgo = $this->date(now()->subDay());
        $pending = array_map(fn (JobStatus $s) => $s->value, JobStatus::pending());

        $waitMs = Sql::diffMs(
            $db,
            'coalesce('.Sql::column($db, 'available_at').', '.Sql::column($db, 'queued_at').')',
            Sql::column($db, 'started_at'),
        )->getValue($db->getQueryGrammar());

        $rows = TrackedJob::query()
            ->select(['connection', 'queue'])
            ->selectRaw('sum(case when status in (?, ?, ?) then 1 else 0 end) as tracked_pending', $pending)
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as processing', [JobStatus::Processing->value])
            ->selectRaw('sum(case when status = ? and failed_at >= ? then 1 else 0 end) as failed', [JobStatus::Failed->value, $dayAgo])
            ->selectRaw("avg(case when started_at >= ? then {$waitMs} end) as avg_wait_ms", [$dayAgo])
            ->selectRaw('avg(case when status = ? and finished_at >= ? then runtime_ms end) as avg_runtime_ms', [JobStatus::Completed->value, $dayAgo])
            ->groupBy('connection', 'queue')
            ->get()
            ->keyBy(fn ($row) => $row->connection.'|'.$row->queue);

        $queues = [];

        foreach ($this->knownQueues($rows->keys()->all()) as [$connection, $queue]) {
            $row = $rows->get($connection.'|'.$queue);
            $inspector = $this->inspectors->for($connection);
            $live = $inspector->capabilities()['size'];
            $size = $live ? $inspector->size($queue) : null;

            $queues[] = [
                'connection' => $connection,
                'queue' => $queue,
                'driver' => $this->inspectors->driver($connection),
                'pending' => $live ? $size->pending : (int) ($row->tracked_pending ?? 0),
                'delayed' => $size?->delayed,
                'reserved' => $size?->reserved,
                'live' => $live && $size->error === null,
                'processing' => (int) ($row->processing ?? 0),
                'failed' => (int) ($row->failed ?? 0),
                'avg_wait_ms' => isset($row->avg_wait_ms) ? max(0, (int) round((float) $row->avg_wait_ms)) : null,
                'avg_runtime_ms' => isset($row->avg_runtime_ms) ? (int) round((float) $row->avg_runtime_ms) : null,
                'error' => $size?->error,
            ];
        }

        return $queues;
    }

    /**
     * Failed jobs grouped by exception, most frequent first.
     *
     * @return list<array{exception_class: string|null, exception_message: string|null, count: int, last_failed_at: string|null}>
     */
    public function failureGroups(JobFilters $filters, int $limit = 10): array
    {
        return $this->jobs->query($filters->with(['statuses' => [JobStatus::Failed->value]]))
            ->select(['exception_class', 'exception_message'])
            ->selectRaw('count(*) as aggregate, max(failed_at) as last_failed_at')
            ->groupBy('exception_class', 'exception_message')
            ->orderByDesc('aggregate')
            ->limit($limit)
            ->toBase()
            ->get()
            ->map(fn ($row) => [
                'exception_class' => $row->exception_class,
                'exception_message' => $row->exception_message,
                'count' => (int) $row->aggregate,
                'last_failed_at' => $row->last_failed_at ? Date::parse($row->last_failed_at)->toIso8601String() : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Every (connection, queue) pair worth showing: tracked ones, each
     * connection's default queue, and queues found in inspectable backends.
     *
     * @param  list<string>  $tracked  "connection|queue" keys
     * @return list<array{0: string, 1: string}>
     */
    public function knownQueues(array $tracked = []): array
    {
        $pairs = array_fill_keys($tracked, true);
        $default = (string) config('queue.default');

        foreach ((array) config('queue.connections', []) as $connection => $config) {
            if (! is_array($config) || in_array($config['driver'] ?? null, ['sync', 'null', 'deferred', 'background', 'failover'], true)) {
                continue;
            }

            $inspector = $this->inspectors->for((string) $connection);

            if ($inspector->capabilities()['queues']) {
                foreach ($inspector->queues() as $queue) {
                    $pairs[$connection.'|'.$queue] = true;
                }
            }

            if ($connection === $default && isset($config['queue']) && is_string($config['queue'])) {
                $pairs[$connection.'|'.$config['queue']] = true;
            }
        }

        $result = array_map(fn (string $key) => explode('|', $key, 2), array_keys($pairs));

        usort($result, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return $result;
    }

    /**
     * @return iterable<array{0: string, 1: int, 2: int}>
     */
    protected function rawSeries(CarbonInterface $from, string $unit): iterable
    {
        $db = $this->connection();

        if (config('queue-pilot.metrics.enabled', true)) {
            $rows = $db->table('queue_pilot_metrics')
                ->where('bucket_at', '>=', $from->format('Y-m-d H:i:s'))
                ->selectRaw('bucket_at, sum(processed_count) as processed, sum(failed_count) as failed')
                ->groupBy('bucket_at')
                ->get();
        } else {
            $bucket = Sql::truncate($db, 'finished_at', $unit)->getValue($db->getQueryGrammar());

            $rows = TrackedJob::query()
                ->whereIn('status', [JobStatus::Completed->value, JobStatus::Failed->value])
                ->where('finished_at', '>=', $this->date($from))
                ->selectRaw("{$bucket} as bucket_at")
                ->selectRaw('sum(case when status = ? then 1 else 0 end) as processed', [JobStatus::Completed->value])
                ->selectRaw('sum(case when status = ? then 1 else 0 end) as failed', [JobStatus::Failed->value])
                ->groupByRaw($bucket)
                ->toBase()
                ->get();
        }

        foreach ($rows as $row) {
            yield [(string) $row->bucket_at, (int) $row->processed, (int) $row->failed];
        }
    }

    protected function connection(): Connection
    {
        /** @var Connection */
        return TrackedJob::query()->getConnection();
    }

    protected function date(CarbonInterface $date): string
    {
        return $date->format(TrackedJob::DATE_FORMAT);
    }
}
