<?php

use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\FlakyJob;
use Dossmedaziz\QueuePilot\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

/**
 * Process the next job(s) on the "database" queue connection.
 */
function runWorker(int $times = 1, string $queues = 'default,high'): void
{
    for ($i = 0; $i < $times; $i++) {
        Artisan::call('queue:work', [
            'connection' => 'database',
            '--once' => true,
            '--queue' => $queues,
            '--sleep' => 0,
            '--tries' => 0,
        ]);
    }
}

/**
 * Run a job on the "database" connection until it fails; returns its tracked row.
 */
function failedJob(object $job, string $queue = 'default'): TrackedJob
{
    FlakyJob::$failuresLeft = max(1, FlakyJob::$failuresLeft);

    dispatch($job->onConnection('database')->onQueue($queue));
    runWorker(1, $queue);

    return TrackedJob::query()->latest('id')->firstOrFail();
}

/**
 * Raw payloads currently waiting on the database queue.
 *
 * @return list<array<string, mixed>>
 */
function queuedPayloads(string $queue = 'default'): array
{
    return DB::table('jobs')->where('queue', $queue)->orderBy('id')->pluck('payload')
        ->map(fn (string $payload) => json_decode($payload, true))->all();
}

/**
 * A raw queue payload, as a native failed_jobs record holds it.
 */
function nativePayload(string $uuid, string $class = 'App\Jobs\SendWelcomeEmail'): string
{
    return (string) json_encode([
        'uuid' => $uuid,
        'displayName' => $class,
        'job' => 'Illuminate\Queue\CallQueuedHandler@call',
        'maxTries' => null,
        'attempts' => 1,
        'data' => ['commandName' => $class, 'command' => 'O:8:"stdClass":0:{}'],
    ]);
}
