<?php

use Dossmedaziz\QueuePilot\Actions\ActionException;
use Dossmedaziz\QueuePilot\Actions\ClearQueue;
use Dossmedaziz\QueuePilot\Actions\DeleteJob;
use Dossmedaziz\QueuePilot\Actions\FlushFailedJobs;
use Dossmedaziz\QueuePilot\Actions\PauseQueue;
use Dossmedaziz\QueuePilot\Actions\RerunJob;
use Dossmedaziz\QueuePilot\Actions\RetryJob;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\FlakyJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\SuccessfulJob;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    FlakyJob::$failuresLeft = 1;
    FlakyJob::$handled = 0;
});

describe('RerunJob', function () {
    it('dispatches a completed job again as a new copy', function () {
        dispatch((new SuccessfulJob)->onConnection('database'));
        runWorker();
        $completed = TrackedJob::sole();
        expect($completed->status)->toBe(JobStatus::Completed);

        $copy = app(RerunJob::class)->handle($completed);

        expect($copy->uuid)->not->toBe($completed->uuid)
            ->and($copy->retried_from_uuid)->toBe($completed->uuid)
            ->and(queuedPayloads()[0]['uuid'])->toBe($copy->uuid);

        runWorker();
        expect($copy->fresh()->status)->toBe(JobStatus::Completed);
    });

    it('refuses jobs it cannot re-run', function (Closure $setup, string $message) {
        expect(fn () => app(RerunJob::class)->handle($setup()))->toThrow(ActionException::class, $message);
    })->with([
        'failed' => [fn () => TrackedJob::factory()->failed()->create(), 'Only completed jobs'],
        'no payload' => [fn () => TrackedJob::factory()->completed()->create(['payload' => null]), 'missing or was truncated'],
        'truncated' => [fn () => TrackedJob::factory()->completed()->create(['payload' => '{"uuid":"x"…[truncated 10 bytes]']), 'missing or was truncated'],
        'batched' => [fn () => TrackedJob::factory()->completed()->create(['payload' => json_encode(['uuid' => 'x', 'data' => ['batchId' => 'b1', 'command' => 'O:8:"stdClass":0:{}']])]), 'batch'],
    ]);
});

describe('DeleteJob', function () {
    it('deletes a failed job everywhere and unlinks its copies', function () {
        $failed = failedJob(new FlakyJob('D-1'));
        $retry = app(RetryJob::class)->handle($failed);

        // A second failure gives the retry its own native record too.
        FlakyJob::$failuresLeft = 1;
        runWorker();
        expect($retry->fresh()->status)->toBe(JobStatus::Failed);

        app(DeleteJob::class)->handle($failed->fresh());

        expect(TrackedJob::query()->whereKey($failed->id)->exists())->toBeFalse()
            ->and($retry->fresh()->retried_from_uuid)->toBeNull()
            ->and(app('queue.failer')->find($retry->uuid))->not->toBeNull();

        app(DeleteJob::class)->handle($retry->fresh());

        expect(TrackedJob::count())->toBe(0)
            ->and(app('queue.failer')->find($retry->uuid))->toBeNull();
    });

    it('deletes completed jobs', function () {
        $job = TrackedJob::factory()->completed()->create();

        app(DeleteJob::class)->handle($job);

        expect(TrackedJob::count())->toBe(0);
    });

    it('refuses jobs that are still pending or running', function (string $state) {
        $job = TrackedJob::factory()->{$state}()->create();

        expect(fn () => app(DeleteJob::class)->handle($job))->toThrow(ActionException::class, 'still '.$state);
    })->with(['queued', 'delayed', 'processing', 'released']);
});

describe('FlushFailedJobs', function () {
    it('deletes every failed job and flushes failed_jobs', function () {
        failedJob(new FlakyJob('F-1'));
        FlakyJob::$failuresLeft = 1;
        failedJob(new FlakyJob('F-2'));
        TrackedJob::factory()->completed()->create();

        expect(app(FlushFailedJobs::class)->handle())->toBe(2)
            ->and(TrackedJob::count())->toBe(1)
            ->and(app('queue.failer')->all())->toBeEmpty();
    });

    it('only flushes failures older than the given hours', function () {
        $old = TrackedJob::factory()->failed()->create(['failed_at' => now()->subHours(5)]);
        $recent = TrackedJob::factory()->failed()->create(['failed_at' => now()->subHour()]);
        $child = TrackedJob::factory()->queued()->create(['retried_from_uuid' => $old->uuid]);

        expect(app(FlushFailedJobs::class)->handle(hours: 3))->toBe(1)
            ->and(TrackedJob::query()->pluck('uuid')->sort()->values()->all())->toBe(collect([$recent->uuid, $child->uuid])->sort()->values()->all())
            ->and($child->fresh()->retried_from_uuid)->toBeNull();
    });
});

describe('ClearQueue', function () {
    it('deletes the waiting jobs and their tracked rows', function () {
        dispatch((new SuccessfulJob)->onConnection('database'));
        dispatch((new SuccessfulJob)->onConnection('database'));
        dispatch((new SuccessfulJob)->onConnection('database')->onQueue('high'));
        $done = TrackedJob::factory()->completed()->create(['connection' => 'database', 'queue' => 'default']);

        expect(app(ClearQueue::class)->handle('database', 'default'))->toBe(2)
            ->and(DB::table('jobs')->count())->toBe(1)
            ->and(TrackedJob::query()->pluck('id')->all())->toContain($done->id)
            ->and(TrackedJob::query()->where('queue', 'high')->count())->toBe(1)
            ->and(TrackedJob::count())->toBe(2);
    });

    it('refuses drivers that cannot be cleared', function () {
        expect(app(ClearQueue::class)->supports('sync'))->toBeFalse()
            ->and(fn () => app(ClearQueue::class)->handle('sync', 'default'))->toThrow(ActionException::class, 'cannot be cleared');
    });
});

describe('PauseQueue', function () {
    it('pauses and resumes a queue', function () {
        $queues = app(PauseQueue::class);
        $queues->pause('database', 'default');

        expect($queues->isPaused('database', 'default'))->toBeTrue()
            ->and($queues->isPaused('database', 'high'))->toBeFalse();

        $queues->resume('database', 'default');
        expect($queues->isPaused('database', 'default'))->toBeFalse();
    })->skip(! PauseQueue::supported(), 'Queue pausing needs Laravel 12+');

    it('explains that pausing needs Laravel 12', function () {
        expect(app(PauseQueue::class)->isPaused('database', 'default'))->toBeNull()
            ->and(fn () => app(PauseQueue::class)->pause('database', 'default'))->toThrow(ActionException::class, 'Laravel 12');
    })->skip(PauseQueue::supported(), 'Only on Laravel 11');
});
