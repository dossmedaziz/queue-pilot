<?php

namespace Dossmedaziz\QueuePilot\Tracking;

use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Aggregates per-minute throughput/runtime into queue_pilot_metrics.
 */
class MetricsRecorder
{
    public function __construct(
        protected Config $config,
        protected ConnectionResolverInterface $db,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->config->get('queue-pilot.metrics.enabled', true);
    }

    public function record(string $queue, string $jobClass, Carbon $at, int $runtimeMs, bool $failed): void
    {
        if (! $this->enabled()) {
            return;
        }

        $runtimeMs = max(0, $runtimeMs);
        $processed = $failed ? 0 : 1;
        $runtime = $failed ? 0 : $runtimeMs;

        $connection = $this->db->connection(QueuePilot::connection());
        $grammar = $connection->getQueryGrammar();

        // Qualify with the table name so the expressions refer to the existing
        // row (PostgreSQL would otherwise find them ambiguous).
        $col = fn (string $column): string => $grammar->wrap("queue_pilot_metrics.{$column}");

        $connection->table('queue_pilot_metrics')->upsert(
            [[
                'bucket_at' => $at->copy()->startOfMinute()->format('Y-m-d H:i:s'),
                'queue' => Str::limit($queue, 190, ''),
                'job_class' => Str::limit($jobClass, 250, ''),
                'processed_count' => $processed,
                'failed_count' => $failed ? 1 : 0,
                'total_runtime_ms' => $runtime,
                'avg_runtime_ms' => $runtime,
            ]],
            ['bucket_at', 'queue', 'job_class'],
            [
                // Must come first: MySQL evaluates ON DUPLICATE KEY UPDATE
                // assignments left to right using already-updated values, so the
                // average is computed while the counters still hold old values
                // (which is what PostgreSQL and SQLite always use).
                'avg_runtime_ms' => $connection->raw(
                    "CASE WHEN {$col('processed_count')} + {$processed} = 0 THEN 0 ".
                    "ELSE ({$col('total_runtime_ms')} + {$runtime}) / ({$col('processed_count')} + {$processed}) END"
                ),
                'processed_count' => $connection->raw("{$col('processed_count')} + {$processed}"),
                'failed_count' => $connection->raw("{$col('failed_count')} + ".($failed ? 1 : 0)),
                'total_runtime_ms' => $connection->raw("{$col('total_runtime_ms')} + {$runtime}"),
            ],
        );
    }
}
