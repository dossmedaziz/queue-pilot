<?php

namespace Dossmedaziz\QueuePilot\Http\Resources;

use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Support\PayloadPresenter;
use Illuminate\Http\Request;

/**
 * A tracked job on the detail page. Mirrors the `JobDetail` TypeScript type.
 */
class JobDetailResource extends JobResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TrackedJob $job */
        $job = $this->resource;

        return array_merge(parent::toArray($request), [
            'exception_message' => $job->exception_message,
            'exception_trace' => $job->exception_trace,
            'memory_peak' => $job->memory_peak,
            'worker_pid' => $job->worker_pid,
            'created_at' => $job->created_at?->toIso8601ZuluString('millisecond'),
            'updated_at' => $job->updated_at?->toIso8601ZuluString('millisecond'),
            'payload' => app(PayloadPresenter::class)->present($job),
        ]);
    }
}
