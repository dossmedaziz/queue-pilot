<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Reads the Redis structures used by the redis queue driver:
 * a list "queues:{name}" plus the ":delayed" and ":reserved" sorted sets.
 */
class RedisInspector implements QueueInspector
{
    public function __construct(protected RedisQueue $queue) {}

    public function capabilities(): array
    {
        return ['size' => true, 'delayed' => true, 'reserved' => true, 'pending_jobs' => true, 'queues' => false];
    }

    public function size(string $queue): QueueSize
    {
        try {
            $redis = $this->queue->getConnection();
            $key = $this->queue->getQueue($queue);

            return new QueueSize(
                pending: (int) $redis->llen($key),
                delayed: (int) $redis->zcard($key.':delayed'),
                reserved: (int) $redis->zcard($key.':reserved'),
            );
        } catch (Throwable $e) {
            return QueueSize::unavailable($e->getMessage());
        }
    }

    public function pendingJobs(string $queue, int $limit = 25): array
    {
        try {
            $redis = $this->queue->getConnection();
            $key = $this->queue->getQueue($queue);

            $jobs = [];

            foreach ((array) $redis->lrange($key, 0, max(0, $limit - 1)) as $raw) {
                $jobs[] = PendingJob::fromPayload((string) $raw);
            }

            $remaining = $limit - count($jobs);

            if ($remaining > 0) {
                // zrangebyscore options are normalised by Laravel for phpredis and predis.
                $delayed = (array) $redis->zrangebyscore($key.':delayed', '-inf', '+inf', [
                    'withscores' => true,
                    'limit' => ['offset' => 0, 'count' => $remaining],
                ]);

                foreach ($delayed as $raw => $score) {
                    $jobs[] = PendingJob::fromPayload(
                        (string) $raw,
                        availableAt: Date::createFromTimestamp((int) $score, date_default_timezone_get()),
                    );
                }
            }

            return array_values(array_filter($jobs));
        } catch (Throwable) {
            return [];
        }
    }

    public function queues(): array
    {
        // Enumerating keys would require SCAN over the whole keyspace.
        return [];
    }
}
