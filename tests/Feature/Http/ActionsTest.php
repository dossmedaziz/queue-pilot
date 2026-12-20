<?php

use Dossmedaziz\QueuePilot\Actions\PauseQueue;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\Tests\Fixtures\FlakyJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\SuccessfulJob;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    QueuePilot::auth(fn () => true);
    FlakyJob::$failuresLeft = 1;
});

function flashed(): ?array
{
    return session(QueuePilot::FLASH_KEY);
}

describe('authorization', function () {
    it('forbids every action to users who may only view', function (string $method, string $route, array $params) {
        QueuePilot::authManage(fn () => false);
        $job = TrackedJob::factory()->failed()->create();
        $params = array_map(fn ($value) => $value === ':uuid' ? $job->uuid : $value, $params);

        $this->{$method}(route("queue-pilot.{$route}", $params), ['action' => 'delete', 'uuids' => [$job->uuid], 'connection' => 'database', 'queue' => 'default'])
            ->assertForbidden();

        expect(TrackedJob::count())->toBe(1);
    })->with([
        'retry' => ['post', 'jobs.retry', ['uuid' => ':uuid']],
        'rerun' => ['post', 'jobs.rerun', ['uuid' => ':uuid']],
        'delete' => ['delete', 'jobs.destroy', ['uuid' => ':uuid']],
        'bulk' => ['post', 'jobs.bulk', []],
        'flush' => ['delete', 'failed.flush', []],
        'pause' => ['post', 'queues.pause', []],
        'resume' => ['post', 'queues.resume', []],
        'clear' => ['post', 'queues.clear', []],
    ]);

    it('forbids actions to users who cannot view the dashboard', function () {
        QueuePilot::auth(fn () => false);

        $this->delete(route('queue-pilot.failed.flush'))->assertForbidden();
    });

    it('uses the manageQueuePilot gate when the app defines one', function () {
        Gate::define('manageQueuePilot', fn ($user = null) => false);

        $this->delete(route('queue-pilot.failed.flush'))->assertForbidden();
    });

    it('hides actions from view-only users on the job page', function () {
        QueuePilot::authManage(fn () => false);
        $job = failedJob(new FlakyJob('H-1'));

        $this->get(route('queue-pilot.jobs.show', $job->uuid))
            ->assertInertia(fn ($page) => $page
                ->where('actions.retry', false)
                ->where('actions.retry_disabled_reason', null)
                ->where('actions.delete', false)
                ->where('queuePilot.canManage', false));
    });
});

describe('single job actions', function () {
    it('retries a job and opens the new copy', function () {
        $job = failedJob(new FlakyJob('R-1'));

        $response = $this->post(route('queue-pilot.jobs.retry', $job->uuid));

        $copy = TrackedJob::query()->where('retried_from_uuid', $job->uuid)->sole();
        $response->assertRedirect(route('queue-pilot.jobs.show', $copy->uuid));
        expect(flashed())->toBe(['type' => 'success', 'message' => 'The job was pushed back onto the queue as a new copy.']);
    });

    it('retries onto another queue', function () {
        $job = failedJob(new FlakyJob('R-2'));

        $this->post(route('queue-pilot.jobs.retry', $job->uuid), ['queue' => 'high'])->assertRedirect();

        expect(TrackedJob::query()->where('retried_from_uuid', $job->uuid)->value('queue'))->toBe('high');
    });

    it('explains a refusal with an error flash', function () {
        $job = TrackedJob::factory()->completed()->create();

        $this->from(route('queue-pilot.jobs.show', $job->uuid))
            ->post(route('queue-pilot.jobs.retry', $job->uuid))
            ->assertRedirect(route('queue-pilot.jobs.show', $job->uuid));

        expect(flashed())->toBe(['type' => 'error', 'message' => 'Only failed jobs can be retried.']);
    });

    it('returns 404 for unknown jobs', function () {
        $this->post(route('queue-pilot.jobs.retry', 'does-not-exist'))->assertNotFound();
    });

    it('re-runs a completed job', function () {
        dispatch((new SuccessfulJob)->onConnection('database'));
        runWorker();
        $job = TrackedJob::sole();

        $this->post(route('queue-pilot.jobs.rerun', $job->uuid))->assertRedirect();

        expect(TrackedJob::query()->where('retried_from_uuid', $job->uuid)->exists())->toBeTrue();
    });

    it('deletes a job and returns to its list', function () {
        $failed = TrackedJob::factory()->failed()->create();
        $completed = TrackedJob::factory()->completed()->create();

        $this->delete(route('queue-pilot.jobs.destroy', $failed->uuid))->assertRedirect(route('queue-pilot.failed.index'));
        $this->delete(route('queue-pilot.jobs.destroy', $completed->uuid))->assertRedirect(route('queue-pilot.jobs.index'));

        expect(TrackedJob::count())->toBe(0)
            ->and(flashed()['message'])->toBe('The job was deleted.');
    });
});

describe('bulk actions', function () {
    it('applies an action to the selected jobs', function () {
        $jobs = TrackedJob::factory()->completed()->count(3)->create();

        $this->from(route('queue-pilot.jobs.index'))
            ->post(route('queue-pilot.jobs.bulk'), ['action' => 'delete', 'uuids' => $jobs->take(2)->pluck('uuid')->all()])
            ->assertRedirect(route('queue-pilot.jobs.index'));

        expect(TrackedJob::count())->toBe(1)
            ->and(flashed())->toBe(['type' => 'success', 'message' => 'Deleted 2 jobs.']);
    });

    it('applies an action to every job matching the filters', function () {
        TrackedJob::factory()->failed()->onQueue('high')->count(2)->create();
        TrackedJob::factory()->failed()->onQueue('default')->create();
        TrackedJob::factory()->completed()->onQueue('high')->create();

        $this->post(route('queue-pilot.jobs.bulk'), [
            'action' => 'delete',
            'all' => true,
            'filters' => ['queue' => ['high'], 'status' => ['failed']],
        ])->assertRedirect();

        expect(TrackedJob::query()->where('queue', 'high')->pluck('status')->all())->toBe([JobStatus::Completed]);
    });

    it('only touches the statuses an action applies to', function () {
        TrackedJob::factory()->queued()->create();
        TrackedJob::factory()->completed()->create();

        $this->post(route('queue-pilot.jobs.bulk'), ['action' => 'retry', 'all' => true, 'filters' => ['status' => ['completed']]]);

        expect(flashed()['message'])->toBe('No jobs to retry.')
            ->and(TrackedJob::count())->toBe(2);
    });

    it('validates the request', function (array $data, string $field) {
        $this->post(route('queue-pilot.jobs.bulk'), $data)->assertSessionHasErrors($field);
    })->with([
        'missing action' => [['uuids' => ['a']], 'action'],
        'unknown action' => [['action' => 'explode', 'uuids' => ['a']], 'action'],
        'no selection' => [['action' => 'delete'], 'uuids'],
        'too many' => [['action' => 'delete', 'uuids' => array_fill(0, 1001, 'x')], 'uuids'],
    ]);
});

describe('failed and queue actions', function () {
    it('flushes failed jobs', function () {
        TrackedJob::factory()->failed()->count(2)->create();

        $this->delete(route('queue-pilot.failed.flush'))->assertRedirect(route('queue-pilot.failed.index'));

        expect(TrackedJob::count())->toBe(0)
            ->and(flashed()['message'])->toBe('Deleted 2 failed jobs.');
    });

    it('validates the flush age', function () {
        $this->delete(route('queue-pilot.failed.flush'), ['hours' => 0])->assertSessionHasErrors('hours');
    });

    it('clears a queue', function () {
        dispatch((new SuccessfulJob)->onConnection('database'));

        $this->post(route('queue-pilot.queues.clear'), ['connection' => 'database', 'queue' => 'default'])->assertRedirect();

        expect(flashed()['message'])->toBe('Deleted 1 job from the [default] queue.');
    });

    it('rejects unknown connections', function () {
        $this->post(route('queue-pilot.queues.clear'), ['connection' => 'nope', 'queue' => 'default'])
            ->assertSessionHasErrors(['connection' => 'The queue connection is not configured.']);
    });

    it('pauses a queue or explains why it cannot', function () {
        $this->post(route('queue-pilot.queues.pause'), ['connection' => 'database', 'queue' => 'default'])->assertRedirect();

        expect(flashed())->toBe(PauseQueue::supported()
            ? ['type' => 'success', 'message' => 'Paused the [default] queue.']
            : ['type' => 'error', 'message' => 'Pausing queues requires Laravel 12 or newer.']);
    });
});

describe('audit log', function () {
    it('records who did what', function () {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
            $logged[] = $event;
        });
        config()->set('queue-pilot.audit.channel', 'null');

        $job = TrackedJob::factory()->completed()->create();
        $this->delete(route('queue-pilot.jobs.destroy', $job->uuid));

        $entry = collect($logged)->firstWhere('message', '[QueuePilot] job.delete');

        expect($entry)->not->toBeNull()
            ->and($entry->level)->toBe('info')
            ->and($entry->context)->toMatchArray(['action' => 'job.delete', 'uuid' => $job->uuid, 'status' => 'completed'])
            ->and($entry->context['actor'])->toMatchArray(['type' => 'web', 'ip' => '127.0.0.1']);
    });

    it('never fails an action because logging failed', function () {
        config()->set('logging.channels.broken', ['driver' => 'custom', 'via' => fn () => throw new RuntimeException('log down')]);
        config()->set('queue-pilot.audit.channel', 'broken');

        $job = TrackedJob::factory()->completed()->create();

        $this->delete(route('queue-pilot.jobs.destroy', $job->uuid))->assertRedirect();
        expect(TrackedJob::count())->toBe(0);
    });
});

it('marks failed jobs that already have a newer copy', function () {
    $job = failedJob(new FlakyJob('M-1'));
    $this->post(route('queue-pilot.jobs.retry', $job->uuid));

    $this->get(route('queue-pilot.failed.index'))
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
            ->where('jobs.data.0.uuid', $job->uuid)
            ->where('jobs.data.0.retried', true)));

    $this->get(route('queue-pilot.jobs.show', $job->uuid))
        ->assertInertia(fn ($page) => $page
            ->where('job.retried', true)
            ->where('actions.retry', false)
            ->where('actions.retry_disabled_reason', 'This job has already been retried. Retry its latest copy instead.'));
});
