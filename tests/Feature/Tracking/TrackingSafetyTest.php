<?php

use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\FailingJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\SuccessfulJob;
use Dossmedaziz\QueuePilot\Tracking\MetricsRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config()->set('queue.default', 'database');
    SuccessfulJob::$handled = 0;
});

it('never breaks the job when tracking fails', function () {
    Log::spy();
    Schema::drop('queue_pilot_jobs');

    SuccessfulJob::dispatch()->onConnection('sync');

    expect(SuccessfulJob::$handled)->toBe(1);
    Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains($message, '[QueuePilot]'));
});

it('does not track anything when disabled', function () {
    config()->set('queue-pilot.enabled', false);

    SuccessfulJob::dispatch();
    runWorker();

    expect(TrackedJob::count())->toBe(0)
        ->and(SuccessfulJob::$handled)->toBe(1);
});

it('ignores configured job classes, with wildcards', function () {
    config()->set('queue-pilot.ignore.jobs', ['Dossmedaziz\QueuePilot\Tests\Fixtures\Succ*']);

    SuccessfulJob::dispatch();
    FailingJob::dispatch();
    runWorker(2);

    expect(TrackedJob::pluck('job_class')->all())->toBe([FailingJob::class]);
});

it('ignores configured queues', function () {
    config()->set('queue-pilot.ignore.queues', ['telemetry']);

    SuccessfulJob::dispatch()->onQueue('telemetry');
    SuccessfulJob::dispatch()->onQueue('default');
    runWorker(2, 'telemetry,default');

    expect(TrackedJob::pluck('queue')->all())->toBe(['default'])
        ->and(SuccessfulJob::$handled)->toBe(2);
});

it('does not store payloads when disabled', function () {
    config()->set('queue-pilot.store_payload', false);

    SuccessfulJob::dispatch();
    runWorker();

    $job = TrackedJob::sole();

    expect($job->payload)->toBeNull()
        ->and($job->hasStoredPayload())->toBeFalse();
});

it('truncates payloads over the configured size', function () {
    config()->set('queue-pilot.max_payload_size', 200);

    SuccessfulJob::dispatch(str_repeat('a', 5000));

    $job = TrackedJob::sole();

    expect(strlen($job->payload))->toBeLessThan(250)
        ->and($job->payload)->toContain('[truncated ')
        ->and($job->hasStoredPayload())->toBeFalse();
});

it('truncates exception traces over the configured size', function () {
    config()->set('queue-pilot.max_trace_size', 300);

    FailingJob::dispatch();
    runWorker();

    $job = TrackedJob::sole();

    expect(strlen($job->exception_trace))->toBeLessThan(350)
        ->and($job->exception_trace)->toContain('[truncated ');
});

it('writes to a separate database connection when configured', function () {
    config()->set('database.connections.queue_pilot', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);
    config()->set('queue-pilot.database.connection', 'queue_pilot');

    $this->artisan('migrate', [
        '--database' => 'queue_pilot',
        '--path' => realpath(__DIR__.'/../../../database/migrations'),
        '--realpath' => true,
    ])->assertSuccessful();

    SuccessfulJob::dispatch();
    runWorker();

    expect(DB::connection('queue_pilot')->table('queue_pilot_jobs')->value('status'))->toBe('completed')
        ->and(DB::connection('queue_pilot')->table('queue_pilot_metrics')->count())->toBe(1)
        ->and(DB::table('queue_pilot_jobs')->count())->toBe(0);
});

it('keeps a correct running average in metrics', function () {
    $metrics = app(MetricsRecorder::class);
    $at = now();

    $metrics->record('default', 'App\Jobs\A', $at, 100, failed: false);
    $metrics->record('default', 'App\Jobs\A', $at, 300, failed: false);
    $metrics->record('default', 'App\Jobs\A', $at, 0, failed: true);
    $metrics->record('default', 'App\Jobs\B', $at, 50, failed: false);

    $a = DB::table('queue_pilot_metrics')->where('job_class', 'App\Jobs\A')->sole();

    expect((int) $a->processed_count)->toBe(2)
        ->and((int) $a->failed_count)->toBe(1)
        ->and((int) $a->total_runtime_ms)->toBe(400)
        ->and((int) $a->avg_runtime_ms)->toBe(200)
        ->and(DB::table('queue_pilot_metrics')->count())->toBe(2);
});

it('skips metrics when disabled', function () {
    config()->set('queue-pilot.metrics.enabled', false);

    SuccessfulJob::dispatch();
    runWorker();

    expect(DB::table('queue_pilot_metrics')->count())->toBe(0)
        ->and(TrackedJob::count())->toBe(1);
});
