<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Carbon\CarbonInterface;
use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Database\DatabaseManager;

/**
 * Delete tracked jobs past their retention (queue-pilot.retention, per
 * status) and metric buckets past queue-pilot.metrics.retention.
 *
 * Failed jobs that are still in Laravel's failed_jobs store are kept: the
 * dashboard would import them again. `queue:prune-failed` prunes those.
 */
class PruneJobs
{
    public function __construct(
        protected NativeFailedJobs $native,
        protected DatabaseManager $db,
    ) {}

    /**
     * Retention in hours per status (null = keep forever).
     *
     * @return array<string, int|null>
     */
    public function retention(?int $hours = null): array
    {
        $config = (array) config('queue-pilot.retention', []);
        $hoursFor = function (string $status) use ($config, $hours): ?int {
            if ($hours !== null) {
                return $hours;
            }

            $value = array_key_exists($status, $config) ? $config[$status] : ($config['default'] ?? null);

            return is_numeric($value) && $value >= 0 ? (int) $value : null;
        };

        $retention = [];

        foreach (JobStatus::cases() as $status) {
            $retention[$status->value] = $hoursFor($status->value);
        }

        return $retention;
    }

    /**
     * @param  int|null  $hours  Age applied to every status instead of the config.
     */
    public function handle(?int $hours = null, int $chunkSize = 1000): PruneResult
    {
        $result = new PruneResult;

        foreach ($this->retention($hours) as $status => $keepHours) {
            if ($keepHours === null) {
                continue;
            }

            $keep = [];

            if ($status === JobStatus::Failed->value) {
                $native = $this->native->uuids();

                if ($native === null) {
                    $result->skipped[] = $status;

                    continue;
                }

                $keep = array_flip($native);
            }

            $result->jobs[$status] = $this->pruneStatus($status, now()->subHours($keepHours), $keep, max(1, $chunkSize));
        }

        $metricsHours = config('queue-pilot.metrics.retention', 24 * 7);

        if (is_numeric($metricsHours) && $metricsHours >= 0) {
            $result->metrics = $this->pruneMetrics(now()->subHours((int) $metricsHours), max(1, $chunkSize));
        }

        return $result;
    }

    /**
     * Delete jobs that finished (or, unfinished, were recorded) before the
     * cutoff, in chunks so no single statement locks the table for long.
     *
     * @param  array<string, int>  $keep  UUIDs (as keys) never to delete.
     */
    protected function pruneStatus(string $status, CarbonInterface $cutoff, array $keep, int $chunkSize): int
    {
        $before = $cutoff->format(TrackedJob::DATE_FORMAT);
        $deleted = 0;
        $lastId = 0;

        do {
            $rows = TrackedJob::query()
                ->select(['id', 'uuid'])
                ->where('status', $status)
                ->where('id', '>', $lastId)
                ->where(fn ($query) => $query
                    ->where('finished_at', '<', $before)
                    ->orWhere(fn ($query) => $query->whereNull('finished_at')->where('created_at', '<', $before)))
                ->orderBy('id')
                ->limit($chunkSize)
                ->get();

            if ($rows->isEmpty()) {
                break;
            }

            $lastId = (int) $rows->last()->id;
            $ids = $rows->reject(fn (TrackedJob $job) => isset($keep[$job->uuid]))->pluck('id')->all();

            if ($ids !== []) {
                $deleted += TrackedJob::query()->whereKey($ids)->delete();
            }
        } while ($rows->count() === $chunkSize);

        return $deleted;
    }

    protected function pruneMetrics(CarbonInterface $cutoff, int $chunkSize): int
    {
        $table = fn () => $this->db->connection(QueuePilot::connection())->table('queue_pilot_metrics');
        $before = $cutoff->format('Y-m-d H:i:s');
        $deleted = 0;

        do {
            $ids = $table()->where('bucket_at', '<', $before)->orderBy('id')->limit($chunkSize)->pluck('id')->all();

            if ($ids !== []) {
                $deleted += $table()->whereIn('id', $ids)->delete();
            }
        } while (count($ids) === $chunkSize);

        return $deleted;
    }
}
