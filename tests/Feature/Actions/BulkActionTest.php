<?php

use Dossmedaziz\QueuePilot\Actions\BulkAction;
use Dossmedaziz\QueuePilot\Actions\RunBulkAction;
use Dossmedaziz\QueuePilot\Jobs\ProcessBulkAction;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\FlakyJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    FlakyJob::$failuresLeft = 0;
});

/**
 * @return list<TrackedJob>
 */
function failedJobs(int $count): array
{
    $jobs = [];

    for ($i = 0; $i < $count; $i++) {
        FlakyJob::$failuresLeft = 1;
        $jobs[] = failedJob(new FlakyJob("bulk-{$i}"));
    }

    return $jobs;
}

it('retries small selections immediately and skips what it cannot retry', function () {
    $failed = failedJobs(3);
    $completed = TrackedJob::factory()->completed()->create();

    $outcome = app(RunBulkAction::class)->handle(BulkAction::Retry, [...array_map(fn ($job) => $job->uuid, $failed), $completed->uuid]);

    expect($outcome->queued)->toBeFalse()
        ->and($outcome->processed)->toBe(3)
        ->and($outcome->skipped)->toBe(1)
        ->and($outcome->message())->toBe('Retried 3 jobs. Skipped 1 job that could not be retried.')
        ->and(queuedPayloads())->toHaveCount(3)
        ->and(TrackedJob::query()->whereNotNull('retried_from_uuid')->count())->toBe(3);
});

it('deletes only finished jobs', function () {
    $done = TrackedJob::factory()->completed()->count(2)->create();
    $waiting = TrackedJob::factory()->queued()->create();

    $outcome = app(RunBulkAction::class)->handle(BulkAction::Delete, [...$done->pluck('uuid'), $waiting->uuid]);

    expect($outcome->processed)->toBe(2)
        ->and($outcome->skipped)->toBe(1)
        ->and(TrackedJob::sole()->uuid)->toBe($waiting->uuid);
});

it('queues large selections as a Bus batch in chunks', function () {
    config()->set('queue-pilot.bulk.batch_threshold', 2);
    config()->set('queue-pilot.bulk.chunk_size', 2);
    config()->set('queue-pilot.bulk.connection', 'database');
    config()->set('queue-pilot.bulk.queue', 'maintenance');

    $failed = failedJobs(5);
    $outcome = app(RunBulkAction::class)->handle(BulkAction::Retry, array_map(fn ($job) => $job->uuid, $failed));

    expect($outcome->queued)->toBeTrue()
        ->and($outcome->selected)->toBe(5)
        ->and($outcome->batchId)->not->toBeNull()
        ->and($outcome->message())->toBe('Retrying 5 jobs in the background.')
        ->and(DB::table('job_batches')->value('total_jobs'))->toBe(3)
        ->and(queuedPayloads('maintenance'))->toHaveCount(3);

    // QueuePilot's own chunk jobs are not tracked.
    expect(TrackedJob::query()->where('job_class', ProcessBulkAction::class)->exists())->toBeFalse();

    runWorker(3, 'maintenance');

    expect(queuedPayloads('default'))->toHaveCount(5)
        ->and(DB::table('job_batches')->value('pending_jobs'))->toBe(0);
});

it('falls back to plain queued chunks without a job_batches table', function () {
    config()->set('queue-pilot.bulk.batch_threshold', 1);
    config()->set('queue-pilot.bulk.connection', 'database');
    Schema::drop('job_batches');

    $done = TrackedJob::factory()->completed()->count(3)->create();
    $outcome = app(RunBulkAction::class)->handle(BulkAction::Delete, $done->pluck('uuid'));

    expect($outcome->queued)->toBeTrue()
        ->and($outcome->batchId)->toBeNull();

    runWorker(1);
    expect(TrackedJob::count())->toBe(0);
});

it('reports when nothing was selected', function () {
    expect(app(RunBulkAction::class)->handle(BulkAction::Retry, [])->message())->toBe('No jobs to retry.');
});
