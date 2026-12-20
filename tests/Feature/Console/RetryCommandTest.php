<?php

use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\FlakyJob;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

beforeEach(function () {
    FlakyJob::$failuresLeft = 1;
    FlakyJob::$handled = 0;
});

/**
 * Capture audit log entries; call the returned closure to read them.
 *
 * @return Closure(): list<MessageLogged>
 */
function captureAuditLog(): Closure
{
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event;
    });
    config()->set('queue-pilot.audit.channel', 'null');

    return function () use (&$logged): array {
        return $logged;
    };
}

it('retries a failed job by uuid', function () {
    $failed = failedJob(new FlakyJob('C-1'));

    $this->artisan('queue-pilot:retry', ['uuid' => [$failed->uuid]])
        ->expectsOutputToContain("Pushed job [{$failed->uuid}] back onto the [default] queue as [")
        ->assertSuccessful();

    $copy = TrackedJob::query()->where('retried_from_uuid', $failed->uuid)->sole();

    expect($copy->status)->toBe(JobStatus::Queued)
        ->and(queuedPayloads()[0]['uuid'])->toBe($copy->uuid)
        ->and(app('queue.failer')->find($failed->uuid))->toBeNull();
});

it('retries several jobs onto another queue', function () {
    $first = failedJob(new FlakyJob('C-2'));
    FlakyJob::$failuresLeft = 1;
    $second = failedJob(new FlakyJob('C-3'));

    $this->artisan('queue-pilot:retry', ['uuid' => [$first->uuid, $second->uuid], '--queue' => 'high'])
        ->expectsOutputToContain('back onto the [high] queue')
        ->assertSuccessful();

    expect(queuedPayloads('high'))->toHaveCount(2)
        ->and(queuedPayloads())->toBeEmpty();
});

it('fails for unknown jobs and for jobs that cannot be retried', function () {
    $completed = TrackedJob::factory()->completed()->create();
    $missing = (string) Str::uuid();

    $this->artisan('queue-pilot:retry', ['uuid' => [$missing, $completed->uuid]])
        ->expectsOutputToContain("No job [{$missing}] was found.")
        ->expectsOutputToContain('Only failed jobs can be retried.')
        ->assertFailed();
});

it('rejects an empty --queue', function () {
    $this->artisan('queue-pilot:retry', ['uuid' => ['all'], '--queue' => ' '])
        ->expectsOutputToContain('needs a queue name')
        ->assertExitCode(2);
});

it('retries every failed job that has not been retried yet with "all"', function () {
    $first = failedJob(new FlakyJob('C-4'));
    FlakyJob::$failuresLeft = 1;
    $second = failedJob(new FlakyJob('C-5'));
    $this->artisan('queue-pilot:retry', ['uuid' => [$second->uuid]])->run();
    TrackedJob::factory()->completed()->create();

    $logged = captureAuditLog();

    $this->artisan('queue-pilot:retry', ['uuid' => ['all']])
        ->expectsOutputToContain('Retried 1 job.')
        ->assertSuccessful();

    expect(TrackedJob::query()->where('retried_from_uuid', $first->uuid)->count())->toBe(1)
        ->and(TrackedJob::query()->where('retried_from_uuid', $second->uuid)->count())->toBe(1);

    $entry = collect($logged())->firstWhere('message', '[QueuePilot] bulk.retry');

    expect($entry->context)->toMatchArray(['all_matching' => true, 'selected' => 1, 'processed' => 1, 'skipped' => 0])
        ->and($entry->context['actor'])->toBe(['type' => 'console']);
});

it('reports the jobs "all" had to skip', function () {
    // No native record and no stored payload: nothing to retry with.
    TrackedJob::factory()->failed()->create(['payload' => null]);
    $failed = failedJob(new FlakyJob('C-6'));

    $this->artisan('queue-pilot:retry', ['uuid' => ['all'], '-v' => true])
        ->expectsOutputToContain('Retried 1 job.')
        ->expectsOutputToContain('Skipped 1 that could not be retried:')
        ->expectsOutputToContain('There is no payload to retry this job with')
        ->assertSuccessful();

    expect(TrackedJob::query()->where('retried_from_uuid', $failed->uuid)->exists())->toBeTrue();
});

it('says so when there is nothing to retry', function () {
    $this->artisan('queue-pilot:retry', ['uuid' => ['all']])
        ->expectsOutputToContain('There are no failed jobs to retry.')
        ->assertSuccessful();
});

it('retries failures recorded before QueuePilot was installed', function () {
    $uuid = (string) Str::uuid();
    app('queue.failer')->log('database', 'default', nativePayload($uuid), new RuntimeException('legacy'));

    expect(TrackedJob::count())->toBe(0);

    $this->artisan('queue-pilot:retry', ['uuid' => [$uuid]])->assertSuccessful();

    expect(TrackedJob::query()->where('retried_from_uuid', $uuid)->exists())->toBeTrue()
        ->and(app('queue.failer')->find($uuid))->toBeNull();
});

it('writes one audit entry per job when retrying by uuid', function () {
    $failed = failedJob(new FlakyJob('C-7'));
    $logged = captureAuditLog();

    $this->artisan('queue-pilot:retry', ['uuid' => [$failed->uuid]])->assertSuccessful();

    $entry = collect($logged())->firstWhere('message', '[QueuePilot] job.retry');

    expect($entry->context)->toMatchArray(['uuid' => $failed->uuid, 'queue' => 'default'])
        ->and($entry->context['actor'])->toBe(['type' => 'console']);
});
