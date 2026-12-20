<?php

namespace Dossmedaziz\QueuePilot\Http\Resources;

use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * A tracked job in list views. Mirrors the `Job` TypeScript type.
 *
 * @mixin TrackedJob
 */
class JobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TrackedJob $job */
        $job = $this->resource;

        return [
            'uuid' => $job->uuid,
            'display_name' => $job->display_name,
            'job_class' => $job->job_class,
            'short_name' => class_basename($job->display_name),
            'connection' => $job->connection,
            'queue' => $job->queue,
            'status' => $job->status->value,
            'attempts' => $job->attempts,
            'max_tries' => $job->max_tries,
            'tags' => array_values($job->tags ?? []),
            'exception_class' => $job->exception_class,
            'exception_message' => $job->exception_message !== null ? Str::limit($job->exception_message, 300) : null,
            'queued_at' => $job->queued_at?->toIso8601ZuluString('millisecond'),
            'available_at' => $job->available_at?->toIso8601ZuluString('millisecond'),
            'started_at' => $job->started_at?->toIso8601ZuluString('millisecond'),
            'finished_at' => $job->finished_at?->toIso8601ZuluString('millisecond'),
            'failed_at' => $job->failed_at?->toIso8601ZuluString('millisecond'),
            'runtime_ms' => $job->runtime_ms,
            'wait_ms' => $job->wait_ms,
            'worker_host' => $job->worker_host,
            'retried_from_uuid' => $job->retried_from_uuid,
            // Whether a newer copy of this job exists (list queries load it).
            'retried' => array_key_exists('retried', $job->getAttributes())
                ? (bool) $job->getAttribute('retried')
                : $job->retries()->exists(),
        ];
    }
}
