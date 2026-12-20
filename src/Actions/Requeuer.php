<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\RetryPayload;
use Dossmedaziz\QueuePilot\Support\Savepoint;
use Dossmedaziz\QueuePilot\Support\SerializedParser;
use Dossmedaziz\QueuePilot\Support\Truncator;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pushes a stored job payload back onto a queue and tracks the new copy.
 *
 * pushRaw() fires no JobQueued event, so the tracked row is written here,
 * before the push, so a fast worker can never race ahead of it.
 *
 * @internal Shared by RetryJob and RerunJob.
 */
class Requeuer
{
    /** Drivers that cannot hold a job for later. */
    public const UNSUPPORTED_DRIVERS = ['sync', 'null', 'deferred', 'background'];

    public function __construct(
        protected Application $app,
        protected QueueManager $queue,
    ) {}

    /**
     * @param  bool  $keepUuid  Requeue under the same UUID (updating the
     *                          tracked row) instead of creating a new copy.
     */
    public function push(TrackedJob $original, string $payload, string $connection, string $queue, bool $keepUuid = false): TrackedJob
    {
        $driver = config("queue.connections.{$connection}.driver");

        if (! is_string($driver)) {
            throw ActionException::because("The queue connection [{$connection}] is not configured.");
        }

        if (in_array($driver, self::UNSUPPORTED_DRIVERS, true)) {
            throw ActionException::because("Jobs cannot be pushed back onto the [{$connection}] connection: the {$driver} driver does not queue jobs.");
        }

        $retry = RetryPayload::using($this->app);

        try {
            $decoded = json_decode($retry->prepare($payload), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw ActionException::because('The job payload could not be prepared for retrying: '.$e->getMessage());
        }

        if (! is_array($decoded)) {
            throw ActionException::because('The job payload is not valid JSON.');
        }

        $uuid = $keepUuid ? $original->uuid : (string) Str::uuid();
        $decoded['uuid'] = $uuid;
        $json = (string) json_encode($decoded);
        $now = now();

        $copy = $keepUuid ? $original : $original->replicate([
            'retried_from_uuid', 'exception_class', 'exception_message', 'exception_trace',
            'started_at', 'finished_at', 'failed_at', 'runtime_ms', 'memory_peak', 'worker_host', 'worker_pid',
        ]);

        $copy->forceFill([
            'uuid' => $uuid,
            'connection' => $connection,
            'queue' => $queue,
            'status' => JobStatus::Queued,
            'attempts' => 0,
            'payload' => $this->storablePayload($json),
            'queued_at' => $now,
            'available_at' => $now,
            'retried_from_uuid' => $keepUuid ? $original->retried_from_uuid : $original->uuid,
        ]);

        if ($keepUuid) {
            $copy->forceFill([
                'started_at' => null, 'finished_at' => null, 'failed_at' => null, 'runtime_ms' => null,
                'memory_peak' => null, 'worker_host' => null, 'worker_pid' => null,
                'exception_class' => null, 'exception_message' => null, 'exception_trace' => null,
            ]);
        }

        $previous = $keepUuid ? $original->getOriginal() : null;
        $copy->save();

        try {
            $connectionInstance = $this->queue->connection($connection);
            $push = fn () => $connectionInstance->pushRaw($json, $queue, $retry->optionsFor($connectionInstance, $queue, $json));

            // A failed insert into a database queue must not abort an open transaction.
            $connectionInstance instanceof DatabaseQueue
                ? Savepoint::run($connectionInstance->getDatabase(), $push)
                : $push();
        } catch (Throwable $e) {
            // Undo the tracking change: nothing was queued.
            if ($previous !== null) {
                $copy->forceFill($previous)->save();
            } else {
                $copy->delete();
            }

            throw ActionException::because("The job could not be pushed onto [{$connection}/{$queue}]: ".$e->getMessage());
        }

        return $copy;
    }

    /**
     * Does the payload belong to a job batch? Batched jobs are retried under
     * their own UUID, as `queue:retry` does, so the batch's bookkeeping
     * (failed job ids) stays correct.
     */
    public function isBatched(string $payload): bool
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            return false;
        }

        if (array_key_exists('batchId', $decoded['data'] ?? [])) {
            return ! empty($decoded['data']['batchId']);
        }

        // Older payloads only carry it inside the serialized command.
        $command = $decoded['data']['command'] ?? null;

        if (! is_string($command) || ! str_starts_with($command, 'O:')) {
            return false;
        }

        $parsed = SerializedParser::parse($command);

        return is_array($parsed) && ! empty($parsed['batchId']);
    }

    protected function storablePayload(string $json): ?string
    {
        if (! config('queue-pilot.store_payload', true)) {
            return null;
        }

        return Truncator::bytes($json, (int) config('queue-pilot.max_payload_size', 65536));
    }
}
