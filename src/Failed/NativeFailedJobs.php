<?php

namespace Dossmedaziz\QueuePilot\Failed;

use Carbon\CarbonInterface;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\ExceptionParser;
use Dossmedaziz\QueuePilot\Support\Truncator;
use Dossmedaziz\QueuePilot\Tracking\JobPayload;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Queue\Failed\DatabaseFailedJobProvider;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Bridges Laravel's native failed-job store (the "queue.failer" binding).
 *
 * Failures recorded before QueuePilot was installed (or while tracking was
 * off) are imported into queue_pilot_jobs, so the failed-jobs page can use
 * a single table for filtering, sorting and pagination.
 */
class NativeFailedJobs
{
    public const SYNC_CACHE_KEY = 'queue-pilot:native-failed-sync';

    public function __construct(
        protected Container $app,
        protected LoggerInterface $logger,
    ) {}

    public function failer(): ?FailedJobProviderInterface
    {
        try {
            return $this->app->make('queue.failer');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Import native failures that are not tracked yet, at most once every
     * $throttleSeconds (dashboards poll frequently). Returns rows imported.
     */
    public function syncThrottled(int $throttleSeconds = 30, int $limit = 500): int
    {
        try {
            /** @var Cache $cache */
            $cache = $this->app->make('cache')->store();

            if (! $cache->add(self::SYNC_CACHE_KEY, true, $throttleSeconds)) {
                return 0;
            }
        } catch (Throwable) {
            // No usable cache: sync anyway.
        }

        return $this->sync($limit);
    }

    /**
     * Import up to $limit native failures that are not tracked yet.
     */
    public function sync(int $limit = 500): int
    {
        $failer = $this->failer();

        if ($failer === null) {
            return 0;
        }

        try {
            $imported = 0;

            foreach ($this->untrackedRecords($failer, $limit) as $record) {
                $imported += $this->import($record) ? 1 : 0;
            }

            return $imported;
        } catch (Throwable $e) {
            $this->logger->warning('[QueuePilot] Could not import native failed jobs: '.$e->getMessage(), ['exception' => $e]);

            return 0;
        }
    }

    /**
     * Find the native failed-job record for a tracked job, if it still exists.
     */
    public function find(string $uuid): ?object
    {
        $failer = $this->failer();

        if ($failer === null) {
            return null;
        }

        try {
            // The legacy "database" provider keys records by an auto-increment
            // id (looking a UUID up there is an error on PostgreSQL): scan it.
            if (! $failer instanceof DatabaseFailedJobProvider) {
                $record = $failer->find($uuid);

                if (is_object($record) && $this->uuidOf($record) === $uuid) {
                    return $record;
                }
            }

            foreach ($failer->all() as $candidate) {
                if ($this->uuidOf($candidate) === $uuid) {
                    return $candidate;
                }
            }
        } catch (Throwable) {
            // Treat an unreachable store as "not found".
        }

        return null;
    }

    /**
     * UUIDs of every job in the native store, or null when it can't be read.
     *
     * @return list<string>|null
     */
    public function uuids(): ?array
    {
        $failer = $this->failer();

        if ($failer === null) {
            return [];
        }

        try {
            $ids = array_map('strval', (array) $failer->ids());

            // The legacy "database" provider lists auto-increment ids.
            if ($ids === [] || Str::isUuid($ids[0])) {
                return $ids;
            }

            return array_values(array_filter(array_map(
                fn (object $record) => $this->uuidOf($record),
                (array) $failer->all(),
            )));
        } catch (Throwable $e) {
            $this->logger->warning('[QueuePilot] Could not list native failed jobs: '.$e->getMessage(), ['exception' => $e]);

            return null;
        }
    }

    /**
     * Delete the native failed-job records of the given job UUIDs.
     * Returns how many were deleted.
     *
     * @param  iterable<string>  $uuids
     */
    public function forget(iterable $uuids): int
    {
        $failer = $this->failer();
        $uuids = array_values(array_unique(array_map('strval', is_array($uuids) ? $uuids : iterator_to_array($uuids, false))));

        if ($failer === null || $uuids === []) {
            return 0;
        }

        $forgotten = 0;

        try {
            // The legacy "database" provider keys records by an integer id:
            // map UUIDs to ids with one scan. Every other provider uses UUIDs.
            if ($failer instanceof DatabaseFailedJobProvider) {
                $ids = [];

                foreach ($failer->all() as $record) {
                    if (($uuid = $this->uuidOf($record)) !== null) {
                        $ids[$uuid] = $record->id;
                    }
                }

                foreach ($uuids as $uuid) {
                    if (isset($ids[$uuid]) && $failer->forget($ids[$uuid])) {
                        $forgotten++;
                    }
                }

                return $forgotten;
            }

            foreach ($uuids as $uuid) {
                if ($failer->forget($uuid)) {
                    $forgotten++;
                }
            }
        } catch (Throwable $e) {
            $this->logger->warning('[QueuePilot] Could not delete native failed jobs: '.$e->getMessage(), ['exception' => $e]);
        }

        return $forgotten;
    }

    /**
     * Flush the native failed-job store (records older than $hours, or all).
     */
    public function flush(?int $hours = null): void
    {
        $this->failer()?->flush($hours);
    }

    /**
     * @return iterable<object>
     */
    protected function untrackedRecords(FailedJobProviderInterface $failer, int $limit): iterable
    {
        // Laravel 12+ (and the UUID providers on 11) can list ids cheaply.
        if (method_exists($failer, 'ids')) {
            $ids = array_map('strval', (array) $failer->ids());

            if ($ids !== [] && Str::isUuid($ids[0])) {
                $missing = [];

                foreach (array_chunk($ids, 500) as $chunk) {
                    $known = TrackedJob::query()->whereIn('uuid', $chunk)->pluck('uuid')->all();
                    $missing = array_merge($missing, array_values(array_diff($chunk, $known)));

                    if (count($missing) >= $limit) {
                        break;
                    }
                }

                foreach (array_slice($missing, 0, $limit) as $id) {
                    $record = $failer->find($id);

                    if (is_object($record)) {
                        yield $record;
                    }
                }

                return;
            }
        }

        $records = array_slice(array_values(array_filter((array) $failer->all(), 'is_object')), 0, $limit * 2);
        $uuids = array_filter(array_map(fn (object $r) => $this->uuidOf($r), $records));
        $known = array_flip(TrackedJob::query()->whereIn('uuid', $uuids)->pluck('uuid')->all());
        $yielded = 0;

        foreach ($records as $record) {
            $uuid = $this->uuidOf($record);

            if ($uuid !== null && ! isset($known[$uuid]) && $yielded++ < $limit) {
                yield $record;
            }
        }
    }

    protected function import(object $record): bool
    {
        $raw = (string) ($record->payload ?? '');
        $payload = JobPayload::fromJson($raw);
        $uuid = $this->uuidOf($record);

        if ($payload === null || $uuid === null) {
            return false;
        }

        $exception = isset($record->exception) ? (string) $record->exception : null;
        $parsed = ExceptionParser::parse($exception);
        $failedAt = $this->parseDate($record->failed_at ?? null) ?? now();
        $format = TrackedJob::DATE_FORMAT;

        try {
            TrackedJob::query()->insert([
                'uuid' => $uuid,
                'connection' => (string) ($record->connection ?? 'unknown'),
                'queue' => (string) ($record->queue ?? 'default'),
                'display_name' => Str::limit($payload->displayName(), 250, ''),
                'job_class' => Str::limit($payload->jobClass(), 250, ''),
                'status' => JobStatus::Failed->value,
                'attempts' => (int) ($payload->data['attempts'] ?? 0),
                'max_tries' => $payload->maxTries(),
                'payload' => config('queue-pilot.store_payload', true)
                    ? Truncator::bytes($raw, (int) config('queue-pilot.max_payload_size', 65536))
                    : null,
                'tags' => json_encode($payload->tags()),
                'exception_class' => $parsed['class'] !== null ? Str::limit($parsed['class'], 250, '') : null,
                'exception_message' => Truncator::bytes($parsed['message'], 10_000),
                'exception_trace' => Truncator::bytes($exception, (int) config('queue-pilot.max_trace_size', 65536)),
                'queued_at' => $payload->createdAt()?->format($format),
                'failed_at' => $failedAt->format($format),
                'finished_at' => $failedAt->format($format),
                'created_at' => now()->format($format),
                'updated_at' => now()->format($format),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function uuidOf(object $record): ?string
    {
        $uuid = $record->uuid ?? null;

        if (! is_string($uuid) || $uuid === '') {
            $uuid = JobPayload::fromJson((string) ($record->payload ?? ''))?->uuid();
        }

        return is_string($uuid) && $uuid !== '' ? $uuid : null;
    }

    protected function parseDate(mixed $value): ?CarbonInterface
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return is_numeric($value) ? Date::createFromTimestamp((int) $value, date_default_timezone_get()) : Date::parse((string) $value);
        } catch (Throwable) {
            return null;
        }
    }
}
