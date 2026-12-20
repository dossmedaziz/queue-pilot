<?php

use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Illuminate\Queue\Failed\DatabaseFailedJobProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

function nativePayload(string $uuid, string $class = 'App\Jobs\SendWelcomeEmail'): string
{
    return json_encode([
        'uuid' => $uuid,
        'displayName' => $class,
        'job' => 'Illuminate\Queue\CallQueuedHandler@call',
        'maxTries' => null,
        'attempts' => 1,
        'data' => ['commandName' => $class, 'command' => 'O:8:"stdClass":0:{}'],
    ]);
}

it('imports untracked native failures once', function () {
    $uuid = (string) Str::uuid();
    app('queue.failer')->log('redis', 'emails', nativePayload($uuid), new RuntimeException('SMTP down'));

    $native = app(NativeFailedJobs::class);

    expect($native->sync())->toBe(1)
        ->and($native->sync())->toBe(0);

    $job = TrackedJob::sole();

    expect($job->uuid)->toBe($uuid)
        ->and($job->status)->toBe(JobStatus::Failed)
        ->and($job->connection)->toBe('redis')
        ->and($job->queue)->toBe('emails')
        ->and($job->job_class)->toBe('App\Jobs\SendWelcomeEmail')
        ->and($job->exception_class)->toBe(RuntimeException::class)
        ->and($job->exception_message)->toBe('SMTP down')
        ->and($job->failed_at)->not->toBeNull();
});

it('skips failures that are already tracked', function () {
    $tracked = TrackedJob::factory()->failed()->create();
    app('queue.failer')->log('database', 'default', nativePayload($tracked->uuid), new RuntimeException('x'));

    expect(app(NativeFailedJobs::class)->sync())->toBe(0)
        ->and(TrackedJob::count())->toBe(1);
});

it('throttles syncing', function () {
    app('queue.failer')->log('database', 'default', nativePayload((string) Str::uuid()), new RuntimeException('a'));

    $native = app(NativeFailedJobs::class);
    expect($native->syncThrottled())->toBe(1);

    app('queue.failer')->log('database', 'default', nativePayload((string) Str::uuid()), new RuntimeException('b'));
    expect($native->syncThrottled())->toBe(0);

    $this->travel(31)->seconds();
    expect($native->syncThrottled())->toBe(1);
});

it('works with the legacy auto-increment failer', function () {
    Schema::create('legacy_failed_jobs', function ($table) {
        $table->id();
        $table->text('connection');
        $table->text('queue');
        $table->longText('payload');
        $table->longText('exception');
        $table->timestamp('failed_at')->useCurrent();
    });

    app()->instance('queue.failer', new DatabaseFailedJobProvider(app('db'), 'testing', 'legacy_failed_jobs'));

    $uuid = (string) Str::uuid();
    app('queue.failer')->log('database', 'default', nativePayload($uuid), new LogicException('legacy'));

    $native = app(NativeFailedJobs::class);

    expect($native->sync())->toBe(1)
        ->and(TrackedJob::sole()->uuid)->toBe($uuid)
        ->and($native->find($uuid)?->exception)->toContain('legacy')
        ->and($native->find('missing'))->toBeNull();
});

it('finds the native record of a tracked job', function () {
    $uuid = (string) Str::uuid();
    app('queue.failer')->log('database', 'default', nativePayload($uuid), new RuntimeException('x'));

    // The UUID provider exposes the uuid as the record id.
    expect(app(NativeFailedJobs::class)->find($uuid)?->id)->toBe($uuid)
        ->and(app(NativeFailedJobs::class)->find((string) Str::uuid()))->toBeNull();
});

it('does nothing without a failer', function () {
    app()->instance('queue.failer', null);

    expect(app(NativeFailedJobs::class)->sync())->toBe(0)
        ->and(app(NativeFailedJobs::class)->find('x'))->toBeNull();
});
