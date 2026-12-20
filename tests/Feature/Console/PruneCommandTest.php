<?php

use Dossmedaziz\QueuePilot\Actions\PruneJobs;
use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Illuminate\Support\Facades\DB;

function finishedHoursAgo(string $state, int $hours): TrackedJob
{
    return TrackedJob::factory()->{$state}()->create([
        'created_at' => now()->subHours($hours + 1),
        'finished_at' => now()->subHours($hours),
    ]);
}

function metricBucket(int $hoursAgo): void
{
    DB::table('queue_pilot_metrics')->insert([
        'bucket_at' => now()->subHours($hoursAgo)->startOfMinute()->format('Y-m-d H:i:s'),
        'queue' => 'default',
        'job_class' => 'App\Jobs\Example',
        'processed_count' => 1,
    ]);
}

it('applies the retention configured for each status', function () {
    config()->set('queue-pilot.retention', ['completed' => 24, 'failed' => 168, 'default' => 72]);

    $oldCompleted = finishedHoursAgo('completed', 25);
    $newCompleted = finishedHoursAgo('completed', 23);
    $oldFailed = finishedHoursAgo('failed', 169);
    $newFailed = finishedHoursAgo('failed', 100);

    $this->artisan('queue-pilot:prune')
        ->expectsOutputToContain('Pruned 2 tracked jobs')
        ->assertSuccessful();

    expect(TrackedJob::pluck('uuid')->all())->toEqualCanonicalizing([$newCompleted->uuid, $newFailed->uuid])
        ->and($oldCompleted->fresh())->toBeNull()
        ->and($oldFailed->fresh())->toBeNull();
});

it('uses the default retention for unlisted statuses, counted from when the job was recorded', function () {
    config()->set('queue-pilot.retention', ['default' => 48]);

    $stale = TrackedJob::factory()->processing()->create(['created_at' => now()->subHours(49)]);
    $recent = TrackedJob::factory()->queued()->create(['created_at' => now()->subHours(47)]);

    $this->artisan('queue-pilot:prune')->assertSuccessful();

    expect($stale->fresh())->toBeNull()
        ->and($recent->fresh())->not->toBeNull();
});

it('keeps statuses whose retention is null forever', function () {
    config()->set('queue-pilot.retention', ['completed' => null, 'default' => 1]);

    $completed = finishedHoursAgo('completed', 10_000);
    $failed = finishedHoursAgo('failed', 2);

    $this->artisan('queue-pilot:prune')->assertSuccessful();

    expect($completed->fresh())->not->toBeNull()
        ->and($failed->fresh())->toBeNull();
});

it('applies --hours to every status', function () {
    config()->set('queue-pilot.retention', ['completed' => null, 'failed' => null, 'default' => null]);

    finishedHoursAgo('completed', 13);
    finishedHoursAgo('failed', 13);
    $kept = finishedHoursAgo('completed', 11);

    $this->artisan('queue-pilot:prune', ['--hours' => 12])
        ->expectsOutputToContain('Pruned completed jobs')
        ->expectsOutputToContain('Pruned failed jobs')
        ->assertSuccessful();

    expect(TrackedJob::pluck('uuid')->all())->toBe([$kept->uuid]);
});

it('rejects an --hours value that is not a whole number', function (string $hours) {
    $this->artisan('queue-pilot:prune', ['--hours' => $hours])
        ->expectsOutputToContain('whole number of hours')
        ->assertExitCode(2);
})->with(['-1', 'abc', '1.5', '']);

it('keeps failed jobs that are still in the native failed_jobs store', function () {
    config()->set('queue-pilot.retention.failed', 24);

    $native = finishedHoursAgo('failed', 48);
    app('queue.failer')->log('database', 'default', nativePayload($native->uuid), new RuntimeException('still failed'));
    $gone = finishedHoursAgo('failed', 48);

    $this->artisan('queue-pilot:prune')->assertSuccessful();

    expect($native->fresh())->not->toBeNull()
        ->and($gone->fresh())->toBeNull();
});

it('leaves failed jobs alone when the native store cannot be read', function () {
    config()->set('queue-pilot.retention', ['default' => 1]);
    $this->mock(NativeFailedJobs::class)->shouldReceive('uuids')->andReturn(null);

    $failed = finishedHoursAgo('failed', 48);
    $completed = finishedHoursAgo('completed', 48);

    $this->artisan('queue-pilot:prune')
        ->expectsOutputToContain('Skipped failed jobs')
        ->assertSuccessful();

    expect($failed->fresh())->not->toBeNull()
        ->and($completed->fresh())->toBeNull();
});

it('works through large tables in chunks, past the rows it keeps', function () {
    config()->set('queue-pilot.retention', ['default' => 1]);

    $uuids = collect(range(1, 7))->map(fn () => finishedHoursAgo('failed', 5)->uuid);

    // Every other row is still in failed_jobs, so whole chunks may be kept.
    foreach ($uuids->filter(fn ($uuid, $i) => $i % 2 === 0) as $uuid) {
        app('queue.failer')->log('database', 'default', nativePayload($uuid), new RuntimeException('x'));
    }

    $result = app(PruneJobs::class)->handle(chunkSize: 2);

    expect($result->jobs[JobStatus::Failed->value])->toBe(3)
        ->and(TrackedJob::count())->toBe(4);
});

it('prunes metric buckets past the metrics retention', function () {
    config()->set('queue-pilot.metrics.retention', 24);

    metricBucket(25);
    metricBucket(23);

    $this->artisan('queue-pilot:prune')
        ->expectsOutputToContain('and 1 metric bucket')
        ->assertSuccessful();

    expect(DB::table('queue_pilot_metrics')->count())->toBe(1);
});

it('prunes on the configured database connection', function () {
    config()->set('database.connections.queue_pilot', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    config()->set('queue-pilot.database.connection', 'queue_pilot');

    $this->artisan('migrate', [
        '--database' => 'queue_pilot',
        '--path' => realpath(__DIR__.'/../../../database/migrations'),
        '--realpath' => true,
    ])->assertSuccessful();

    finishedHoursAgo('completed', 48);
    expect(DB::connection('queue_pilot')->table('queue_pilot_jobs')->count())->toBe(1);

    $this->artisan('queue-pilot:prune')->assertSuccessful();

    expect(DB::connection('queue_pilot')->table('queue_pilot_jobs')->count())->toBe(0);
});
