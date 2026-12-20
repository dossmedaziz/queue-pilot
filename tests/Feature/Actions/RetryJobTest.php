<?php

use Dossmedaziz\QueuePilot\Actions\ActionException;
use Dossmedaziz\QueuePilot\Actions\RetryJob;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\FlakyJob;
use Illuminate\Queue\Events\JobRetryRequested;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    FlakyJob::$failuresLeft = 1;
    FlakyJob::$handled = 0;
});

it('pushes a failed job back as a new tracked copy and forgets the native record', function () {
    $failed = failedJob(new FlakyJob('A-1'));

    expect($failed->status)->toBe(JobStatus::Failed)
        ->and(app('queue.failer')->find($failed->uuid))->not->toBeNull();

    $retry = app(RetryJob::class)->handle($failed);

    expect($retry->uuid)->not->toBe($failed->uuid)
        ->and($retry->retried_from_uuid)->toBe($failed->uuid)
        ->and($retry->status)->toBe(JobStatus::Queued)
        ->and($retry->attempts)->toBe(0)
        ->and($retry->queue)->toBe('default')
        ->and($retry->job_class)->toBe(FlakyJob::class)
        ->and(app('queue.failer')->find($failed->uuid))->toBeNull()
        ->and($failed->fresh()->status)->toBe(JobStatus::Failed);

    $payloads = queuedPayloads();
    expect($payloads)->toHaveCount(1)
        ->and($payloads[0]['uuid'])->toBe($retry->uuid)
        ->and($payloads[0]['attempts'] ?? 0)->toBe(0);

    runWorker();

    expect(FlakyJob::$handled)->toBe(1)
        ->and($retry->fresh()->status)->toBe(JobStatus::Completed)
        ->and(TrackedJob::count())->toBe(2);
});

it('retries from the stored payload when the native record is gone', function () {
    $failed = failedJob(new FlakyJob('A-2'));
    app('queue.failer')->forget($failed->uuid);

    $retry = app(RetryJob::class)->handle($failed);

    expect(queuedPayloads()[0]['uuid'])->toBe($retry->uuid);
});

it('can retry onto another queue', function () {
    $failed = failedJob(new FlakyJob('A-3'));

    $retry = app(RetryJob::class)->handle($failed, 'high');

    expect($retry->queue)->toBe('high')
        ->and(queuedPayloads('high'))->toHaveCount(1)
        ->and(queuedPayloads('default'))->toBeEmpty();
});

it('fires JobRetryRequested like queue:retry', function () {
    $failed = failedJob(new FlakyJob('A-4'));
    Event::fake([JobRetryRequested::class]);

    app(RetryJob::class)->handle($failed);

    Event::assertDispatched(JobRetryRequested::class, fn ($event) => $event->job->id === $failed->uuid);
});

it('refreshes retryUntil so the retry is not expired on arrival', function () {
    // With a deadline the first failure only releases the job; once the
    // deadline passes the worker fails it without running it.
    $released = failedJob(new FlakyJob('A-5', withDeadline: true));
    expect($released->status)->toBe(JobStatus::Released);

    $this->travel(2)->hours();
    runWorker();
    $failed = $released->fresh();
    expect($failed->status)->toBe(JobStatus::Failed);

    app(RetryJob::class)->handle($failed);

    expect(queuedPayloads()[0]['retryUntil'])->toBeGreaterThan(now()->getTimestamp());
});

it('keeps the uuid of jobs that belong to a batch', function () {
    $failed = failedJob(new FlakyJob('A-6'));
    $payload = json_decode((string) app('queue.failer')->find($failed->uuid)->payload, true);
    $payload['data']['batchId'] = 'batch-123';
    app('queue.failer')->forget($failed->uuid);
    $failed->forceFill(['payload' => json_encode($payload)])->save();

    $retry = app(RetryJob::class)->handle($failed);

    expect($retry->uuid)->toBe($failed->uuid)
        ->and(TrackedJob::count())->toBe(1)
        ->and($retry->fresh()->status)->toBe(JobStatus::Queued)
        ->and($retry->fresh()->exception_message)->toBeNull()
        ->and(queuedPayloads()[0]['uuid'])->toBe($failed->uuid);
});

it('refuses jobs that cannot be retried', function (Closure $setup, string $message) {
    $job = $setup();

    expect(fn () => app(RetryJob::class)->handle($job))->toThrow(ActionException::class, $message);
})->with([
    'not failed' => [fn () => TrackedJob::factory()->completed()->create(), 'Only failed jobs'],
    'already retried' => [function () {
        $failed = failedJob(new FlakyJob('A-7'));
        app(RetryJob::class)->handle($failed);

        return $failed->fresh();
    }, 'already been retried'],
    'no payload' => [fn () => TrackedJob::factory()->failed()->create(['payload' => null]), 'no payload'],
    'sync connection' => [function () {
        $failed = failedJob(new FlakyJob('A-8'));
        app('queue.failer')->forget($failed->uuid);
        $failed->forceFill(['connection' => 'sync'])->save();

        return $failed;
    }, 'sync driver does not queue'],
    'unknown connection' => [function () {
        $failed = failedJob(new FlakyJob('A-9'));
        app('queue.failer')->forget($failed->uuid);
        $failed->forceFill(['connection' => 'gone'])->save();

        return $failed;
    }, 'not configured'],
]);

it('leaves nothing behind when the push fails', function () {
    $failed = failedJob(new FlakyJob('A-10'));
    config()->set('queue.connections.database.table', 'missing_jobs_table');
    app()->forgetInstance('queue');

    expect(fn () => app(RetryJob::class)->handle($failed))->toThrow(ActionException::class, 'could not be pushed')
        ->and(TrackedJob::count())->toBe(1)
        ->and(app('queue.failer')->find($failed->uuid))->not->toBeNull();
});
