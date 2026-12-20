<?php

use Carbon\CarbonImmutable;
use Dossmedaziz\QueuePilot\Actions\PruneJobs;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\Tests\Fixtures\FailingJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\SuccessfulJob;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

// Laravel's starter kits call Date::use(CarbonImmutable::class), so now() and
// model dates are CarbonImmutable there. The whole suite can also run this way
// with QUEUE_PILOT_IMMUTABLE_DATES=1; these tests keep the main paths covered
// on every run.
beforeEach(function () {
    Date::use(CarbonImmutable::class);
    QueuePilot::auth(fn () => true);
    config()->set('queue.default', 'database');
});

it('tracks the job lifecycle', function () {
    SuccessfulJob::dispatch();
    SuccessfulJob::dispatch()->delay(now()->addMinutes(5));
    FailingJob::dispatch();
    runWorker(2);

    $completed = TrackedJob::query()->where('status', JobStatus::Completed)->sole();

    expect(now())->toBeInstanceOf(CarbonImmutable::class)
        ->and(TrackedJob::count())->toBe(3)
        ->and($completed->finished_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($completed->runtime_ms)->toBeGreaterThanOrEqual(0)
        ->and(TrackedJob::query()->where('status', JobStatus::Delayed)->count())->toBe(1)
        ->and(TrackedJob::query()->whereIn('status', [JobStatus::Released, JobStatus::Failed])->count())->toBe(1)
        ->and(DB::table('queue_pilot_metrics')->count())->toBeGreaterThan(0);
});

it('renders every page', function () {
    $job = TrackedJob::factory()->failed()->create();
    TrackedJob::factory()->completed(200)->create();

    foreach (['', '/jobs', '/jobs?from=2026-01-01&to=2026-12-31', '/failed', '/queues', "/jobs/{$job->uuid}"] as $path) {
        $this->get('/queue-pilot'.$path)->assertOk();
    }
});

it('prunes old jobs', function () {
    TrackedJob::factory()->completed()->create(['finished_at' => now()->subDays(30)]);
    TrackedJob::factory()->completed()->create(['finished_at' => now()]);

    expect(app(PruneJobs::class)->handle()->totalJobs())->toBe(1)
        ->and(TrackedJob::count())->toBe(1);
});
