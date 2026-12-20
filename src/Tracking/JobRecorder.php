<?php

namespace Dossmedaziz\QueuePilot\Tracking;

use Carbon\CarbonInterface;
use Closure;
use DateInterval;
use DateTimeInterface;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\Savepoint;
use Dossmedaziz\QueuePilot\Support\Truncator;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Persists the lifecycle of queued jobs into queue_pilot_jobs.
 *
 * Every public method is fail-safe: tracking errors are logged and swallowed
 * so they can never break (or retry) the job being tracked.
 */
class JobRecorder
{
    /**
     * High-resolution start times of jobs running in this process, by UUID.
     *
     * @var array<string, int|float>
     */
    protected array $startedAt = [];

    protected ?string $hostname = null;

    public function __construct(
        protected Config $config,
        protected LoggerInterface $logger,
        protected MetricsRecorder $metrics,
    ) {}

    public function queued(JobQueued $event): void
    {
        $this->safely(function () use ($event) {
            $payload = JobPayload::fromJson($this->rawPayloadOf($event));
            $queue = $this->queueName($event->connectionName, $event->queue);

            if ($payload === null || $payload->uuid() === null || $this->ignored($payload, $queue)) {
                return;
            }

            $now = now();
            $availableAt = $this->availableAt($event, $now);
            $isDelayed = $availableAt->greaterThan($now);

            $queuedFacts = [
                'connection' => (string) $event->connectionName,
                'queue' => $queue,
                'display_name' => Str::limit($payload->displayName(), 250, ''),
                'job_class' => Str::limit($payload->jobClass(), 250, ''),
                'max_tries' => $payload->maxTries(),
                'payload' => $this->storablePayload($payload->raw),
                'tags' => $this->encodeTags($this->tagsFor($event->job, $payload)),
                'queued_at' => $this->date($now),
                'available_at' => $this->date($availableAt),
            ];

            try {
                $this->attempt(fn () => TrackedJob::query()->insert($this->withTimestamps($queuedFacts + [
                    'uuid' => $payload->uuid(),
                    'status' => ($isDelayed ? JobStatus::Delayed : JobStatus::Queued)->value,
                    'attempts' => 0,
                ])));
            } catch (UniqueConstraintViolationException) {
                // A worker picked the job up before this listener ran: keep the
                // status it recorded and only fill in the "queued" facts.
                TrackedJob::query()->where('uuid', $payload->uuid())->update($queuedFacts);
            }
        });
    }

    public function processing(JobProcessing $event): void
    {
        $this->safely(function () use ($event) {
            $uuid = $this->uuidOf($event->job);

            if ($uuid === null) {
                return;
            }

            $this->startedAt[$uuid] = hrtime(true);

            if (function_exists('memory_reset_peak_usage')) {
                memory_reset_peak_usage();
            }

            $this->write($event->connectionName, $event->job, [
                'status' => JobStatus::Processing->value,
                'attempts' => $event->job->attempts(),
                'started_at' => $this->date(now()),
                'finished_at' => null,
                'failed_at' => null,
                'runtime_ms' => null,
                'memory_peak' => null,
                'worker_host' => $this->hostname(),
                'worker_pid' => getmypid() ?: null,
            ]);
        });
    }

    public function processed(JobProcessed $event): void
    {
        $this->safely(function () use ($event) {
            $job = $event->job;
            $uuid = $this->uuidOf($job);

            if ($uuid === null) {
                return;
            }

            // The job called $this->fail(): JobFailed already recorded it.
            if ($job->hasFailed()) {
                $this->forgetStart($uuid);

                return;
            }

            $now = now();
            $runtime = $this->runtimeFor($uuid, $now);

            if ($job->isReleased()) {
                // The job released itself back onto the queue ($this->release()).
                $this->write($event->connectionName, $job, [
                    'status' => JobStatus::Released->value,
                    'attempts' => $job->attempts(),
                    'runtime_ms' => $runtime,
                    'available_at' => null,
                ]);

                return;
            }

            $this->write($event->connectionName, $job, [
                'status' => JobStatus::Completed->value,
                'attempts' => $job->attempts(),
                'finished_at' => $this->date($now),
                'runtime_ms' => $runtime,
                'memory_peak' => memory_get_peak_usage(true),
            ]);

            // A metrics failure must not undo the job's own row.
            $this->safely(fn () => $this->metrics->record($this->queueName($event->connectionName, $job->getQueue()), $this->jobClassOf($job), $now, $runtime ?? 0, failed: false));
        });
    }

    public function failed(JobFailed $event): void
    {
        $this->safely(function () use ($event) {
            $uuid = $this->uuidOf($event->job);

            if ($uuid === null) {
                return;
            }

            $now = now();

            $this->write($event->connectionName, $event->job, $this->failureAttributes($event->job, $event->exception, $uuid, $now));

            $this->forgetStart($uuid);

            $this->safely(fn () => $this->metrics->record($this->queueName($event->connectionName, $event->job->getQueue()), $this->jobClassOf($event->job), $now, 0, failed: true));
        });
    }

    public function exceptionOccurred(JobExceptionOccurred $event): void
    {
        $this->safely(function () use ($event) {
            $uuid = $this->uuidOf($event->job);

            if ($uuid === null) {
                return;
            }

            // Marked as failed for now; if the worker releases the job for
            // another attempt, JobReleasedAfterException flips it to "released".
            $this->write($event->connectionName, $event->job, $this->failureAttributes($event->job, $event->exception, $uuid, now()));
        });
    }

    public function released(JobReleasedAfterException $event): void
    {
        $this->safely(function () use ($event) {
            $uuid = $this->uuidOf($event->job);

            if ($uuid === null) {
                return;
            }

            $now = now();
            $backoff = $this->backoffFor($event);

            $this->write($event->connectionName, $event->job, [
                'status' => JobStatus::Released->value,
                'attempts' => $event->job->attempts(),
                'runtime_ms' => $this->runtimeFor($uuid, $now),
                'failed_at' => null,
                'available_at' => $this->date($now->copy()->addSeconds($backoff)),
            ]);

            $this->forgetStart($uuid);
        });
    }

    /**
     * Seconds until a released job becomes available again.
     *
     * Laravel 12+ puts it on the event; on 11 we mirror Worker::calculateBackoff()
     * using the job's own backoff from the payload.
     */
    protected function backoffFor(JobReleasedAfterException $event): int
    {
        if (property_exists($event, 'backoff') && is_numeric($event->backoff)) {
            return (int) $event->backoff;
        }

        $configured = $event->job->payload()['backoff'] ?? null;

        if ($configured === null || $configured === '') {
            return 0;
        }

        $steps = explode(',', (string) $configured);
        $step = $steps[$event->job->attempts() - 1] ?? end($steps);

        return max(0, (int) $step);
    }

    /**
     * @return array<string, mixed>
     */
    protected function failureAttributes(Job $job, Throwable $exception, string $uuid, CarbonInterface $now): array
    {
        return [
            'status' => JobStatus::Failed->value,
            'attempts' => $job->attempts(),
            'finished_at' => $this->date($now),
            'failed_at' => $this->date($now),
            'runtime_ms' => $this->runtimeFor($uuid, $now, forget: false),
            'memory_peak' => memory_get_peak_usage(true),
            'exception_class' => Str::limit(get_class($exception), 250, ''),
            'exception_message' => Truncator::bytes($exception->getMessage(), 10_000),
            'exception_trace' => Truncator::bytes((string) $exception, (int) $this->config->get('queue-pilot.max_trace_size', 65536)),
        ];
    }

    /**
     * Update the tracked row for a job, creating it when the job was queued
     * before tracking started (or on a driver that never fires JobQueued).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function write(string $connection, Job $job, array $attributes): void
    {
        $payload = JobPayload::fromJson($job->getRawBody());
        $uuid = $payload?->uuid();
        $queue = $this->queueName($connection, $job->getQueue());

        if ($payload === null || $uuid === null || $this->ignored($payload, $queue)) {
            return;
        }

        $updated = TrackedJob::query()->where('uuid', $uuid)->update($attributes);

        if ($updated > 0) {
            return;
        }

        try {
            $this->attempt(fn () => TrackedJob::query()->insert($this->withTimestamps($attributes + [
                'uuid' => $uuid,
                'connection' => $connection,
                'queue' => $queue,
                'display_name' => Str::limit($payload->displayName(), 250, ''),
                'job_class' => Str::limit($payload->jobClass(), 250, ''),
                'max_tries' => $payload->maxTries(),
                'payload' => $this->storablePayload($payload->raw),
                'tags' => $this->encodeTags($payload->tags()),
                'queued_at' => $this->date($payload->createdAt()),
            ])));
        } catch (UniqueConstraintViolationException) {
            // Inserted concurrently (or the UPDATE matched but changed nothing).
            TrackedJob::query()->where('uuid', $uuid)->update($attributes);
        }
    }

    /**
     * @param  Closure(): mixed  $callback
     */
    protected function safely(Closure $callback): void
    {
        if (! $this->config->get('queue-pilot.enabled', true)) {
            return;
        }

        try {
            $this->attempt($callback);
        } catch (Throwable $e) {
            try {
                $this->logger->error('[QueuePilot] Failed to record job event: '.$e->getMessage(), [
                    'exception' => $e,
                ]);
            } catch (Throwable) {
                // Never let logging failures bubble up into the worker.
            }
        }
    }

    /**
     * Run statements that may fail without aborting a transaction the job
     * (or the code dispatching it) has open; see Savepoint.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    protected function attempt(Closure $callback): mixed
    {
        return Savepoint::run((new TrackedJob)->getConnection(), $callback);
    }

    protected function ignored(JobPayload $payload, string $queue): bool
    {
        // QueuePilot's own background work (bulk actions) is not tracked.
        if (str_starts_with($payload->jobClass(), 'Dossmedaziz\\QueuePilot\\Jobs\\')) {
            return true;
        }

        /** @var list<string> $jobs */
        $jobs = (array) $this->config->get('queue-pilot.ignore.jobs', []);
        /** @var list<string> $queues */
        $queues = (array) $this->config->get('queue-pilot.ignore.queues', []);

        if ($queues !== [] && Str::is($queues, $queue)) {
            return true;
        }

        return $jobs !== [] && (Str::is($jobs, $payload->jobClass()) || Str::is($jobs, $payload->displayName()));
    }

    protected function rawPayloadOf(JobQueued $event): ?string
    {
        $payload = property_exists($event, 'payload') ? $event->payload : null;

        return is_string($payload) ? $payload : null;
    }

    protected function availableAt(JobQueued $event, CarbonInterface $now): CarbonInterface
    {
        $delay = property_exists($event, 'delay') ? $event->delay : null;

        if ($delay === null && is_object($event->job) && property_exists($event->job, 'delay')) {
            $delay = $event->job->delay;
        }

        return match (true) {
            $delay instanceof DateTimeInterface => Date::instance($delay),
            $delay instanceof DateInterval => $now->copy()->add($delay),
            is_numeric($delay) && $delay > 0 => $now->copy()->addSeconds((int) $delay),
            default => $now->copy(),
        };
    }

    /**
     * @return list<string>
     */
    protected function tagsFor(mixed $job, JobPayload $payload): array
    {
        $tags = $payload->tags();

        if (is_object($job) && method_exists($job, 'tags')) {
            try {
                $tags = array_merge($tags, array_map('strval', (array) $job->tags()));
            } catch (Throwable) {
                // A broken tags() method must not stop the job from being tracked.
            }
        }

        return array_values(array_unique(array_filter($tags, fn ($tag) => $tag !== '')));
    }

    /**
     * @param  array<array-key, string>  $tags
     */
    protected function encodeTags(array $tags): string
    {
        return (string) json_encode(array_values($tags), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected function storablePayload(string $raw): ?string
    {
        if (! $this->config->get('queue-pilot.store_payload', true)) {
            return null;
        }

        return Truncator::bytes($raw, (int) $this->config->get('queue-pilot.max_payload_size', 65536));
    }

    protected function queueName(?string $connection, ?string $queue): string
    {
        if ($queue !== null && $queue !== '') {
            // Redis/SQS report fully-qualified names ("queues:default", queue URLs).
            return Str::afterLast(Str::after($queue, 'queues:'), '/');
        }

        return (string) $this->config->get("queue.connections.{$connection}.queue", 'default');
    }

    protected function uuidOf(Job $job): ?string
    {
        $uuid = $job->uuid();

        return is_string($uuid) && $uuid !== '' ? $uuid : null;
    }

    protected function jobClassOf(Job $job): string
    {
        return JobPayload::fromJson($job->getRawBody())?->jobClass() ?? $job->resolveName();
    }

    protected function runtimeFor(string $uuid, CarbonInterface $now, bool $forget = true): ?int
    {
        if (isset($this->startedAt[$uuid])) {
            $runtime = (int) round((hrtime(true) - $this->startedAt[$uuid]) / 1e6);

            if ($forget) {
                $this->forgetStart($uuid);
            }

            return $runtime;
        }

        $startedAt = TrackedJob::query()->where('uuid', $uuid)->value('started_at');

        if ($startedAt === null) {
            return null;
        }

        return max(0, (int) round(Date::parse($startedAt)->diffInMilliseconds($now)));
    }

    protected function forgetStart(string $uuid): void
    {
        unset($this->startedAt[$uuid]);

        // Guard against leaks in long-lived workers if an end event is missed.
        if (count($this->startedAt) > 1000) {
            $this->startedAt = array_slice($this->startedAt, -100, null, true);
        }
    }

    protected function hostname(): ?string
    {
        return $this->hostname ??= (gethostname() ?: null);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function withTimestamps(array $attributes): array
    {
        $now = $this->date(now());

        return $attributes + ['created_at' => $now, 'updated_at' => $now];
    }

    protected function date(?CarbonInterface $date): ?string
    {
        return $date?->format(TrackedJob::DATE_FORMAT);
    }
}
