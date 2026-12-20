<?php

use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\FailingJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\ReleasingJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\SelfFailingJob;
use Dossmedaziz\QueuePilot\Tests\Fixtures\SuccessfulJob;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    config()->set('queue.default', 'database');
    SuccessfulJob::$handled = 0;
});

describe('JobQueued', function () {
    it('records a queued job with its payload and metadata', function () {
        SuccessfulJob::dispatch()->onQueue('high');

        $job = TrackedJob::sole();
        $raw = DB::table('jobs')->value('payload');

        expect($job->status)->toBe(JobStatus::Queued)
            ->and($job->uuid)->toBe(json_decode($raw, true)['uuid'])
            ->and($job->connection)->toBe('database')
            ->and($job->queue)->toBe('high')
            ->and($job->job_class)->toBe(SuccessfulJob::class)
            ->and($job->display_name)->toBe(SuccessfulJob::class)
            ->and($job->tags)->toBe(['customer:42', 'vip'])
            ->and($job->attempts)->toBe(0)
            ->and($job->payload)->toBe($raw)
            ->and($job->queued_at)->not->toBeNull()
            ->and($job->available_at->equalTo($job->queued_at))->toBeTrue();
    });

    it('records the max tries from the payload', function () {
        FailingJob::dispatch(tries: 3);

        expect(TrackedJob::sole()->max_tries)->toBe(3);
    });

    it('marks delayed jobs as delayed with a future available_at', function () {
        $this->freezeTime();

        SuccessfulJob::dispatch()->delay(now()->addMinutes(5));

        $job = TrackedJob::sole();

        expect($job->status)->toBe(JobStatus::Delayed)
            ->and($job->available_at->timestamp)->toBe(now()->addMinutes(5)->timestamp);
    });

    it('does not regress the status when a worker already picked the job up', function () {
        $existing = TrackedJob::factory()->processing()->create();
        $payload = json_encode(['uuid' => $existing->uuid, 'displayName' => 'X', 'job' => 'X', 'data' => ['commandName' => 'X']]);

        event(new JobQueued('database', 'default', 1, new SuccessfulJob, $payload, null));

        $job = $existing->fresh();

        expect($job->status)->toBe(JobStatus::Processing)
            ->and($job->payload)->toBe($payload)
            ->and(TrackedJob::count())->toBe(1);
    });
});

describe('JobProcessing', function () {
    it('marks the job as processing with worker info', function () {
        $snapshot = null;
        Event::listen(JobProcessing::class, function () use (&$snapshot) {
            $snapshot = TrackedJob::sole()->toArray();
        });

        SuccessfulJob::dispatch();
        runWorker();

        expect($snapshot['status'])->toBe('processing')
            ->and($snapshot['attempts'])->toBe(1)
            ->and($snapshot['started_at'])->not->toBeNull()
            ->and($snapshot['worker_host'])->toBe(gethostname())
            ->and($snapshot['worker_pid'])->toBe(getmypid());
    });
});

describe('JobProcessed', function () {
    it('marks the job as completed with runtime and memory', function () {
        SuccessfulJob::dispatch();
        runWorker();

        $job = TrackedJob::sole();

        expect(SuccessfulJob::$handled)->toBe(1)
            ->and($job->status)->toBe(JobStatus::Completed)
            ->and($job->finished_at)->not->toBeNull()
            ->and($job->runtime_ms)->toBeGreaterThanOrEqual(0)
            ->and($job->memory_peak)->toBeGreaterThan(0)
            ->and($job->wait_ms)->toBeGreaterThanOrEqual(0)
            ->and($job->failed_at)->toBeNull();
    });

    it('aggregates per-minute metrics', function () {
        SuccessfulJob::dispatch();
        SuccessfulJob::dispatch();
        runWorker(2);

        $metric = DB::table('queue_pilot_metrics')->sole();

        expect($metric->queue)->toBe('default')
            ->and($metric->job_class)->toBe(SuccessfulJob::class)
            ->and((int) $metric->processed_count)->toBe(2)
            ->and((int) $metric->failed_count)->toBe(0);
    });

    it('records a job that released itself as released', function () {
        ReleasingJob::dispatch();
        runWorker();

        $job = TrackedJob::sole();

        expect($job->status)->toBe(JobStatus::Released)
            ->and($job->attempts)->toBe(1)
            ->and($job->finished_at)->toBeNull();
    });
});

describe('JobFailed', function () {
    it('marks the job as failed with exception details', function () {
        FailingJob::dispatch(tries: 1);
        runWorker();

        $job = TrackedJob::sole();

        expect($job->status)->toBe(JobStatus::Failed)
            ->and($job->attempts)->toBe(1)
            ->and($job->exception_class)->toBe(RuntimeException::class)
            ->and($job->exception_message)->toBe('Payment gateway exploded')
            ->and($job->exception_trace)->toContain('RuntimeException: Payment gateway exploded')
            ->and($job->exception_trace)->toContain('FailingJob.php')
            ->and($job->failed_at)->not->toBeNull()
            ->and($job->finished_at)->not->toBeNull()
            ->and(DB::table('queue_pilot_metrics')->value('failed_count'))->toEqual(1);
    });

    it('keeps a job that called fail() as failed', function () {
        SelfFailingJob::dispatch();
        runWorker();

        $job = TrackedJob::sole();

        expect($job->status)->toBe(JobStatus::Failed)
            ->and($job->exception_class)->toBe(LogicException::class)
            ->and($job->exception_message)->toBe('Gave up on purpose');
    });
});

describe('JobExceptionOccurred', function () {
    it('records the exception and marks the job failed', function () {
        $snapshot = null;
        Event::listen(JobExceptionOccurred::class, function () use (&$snapshot) {
            $snapshot = TrackedJob::sole()->toArray();
        });

        FailingJob::dispatch(tries: 3);
        runWorker();

        expect($snapshot['status'])->toBe('failed')
            ->and($snapshot['exception_class'])->toBe(RuntimeException::class)
            ->and($snapshot['exception_message'])->toBe('Payment gateway exploded');
    });
});

describe('JobReleasedAfterException', function () {
    it('marks a retryable failure as released with its backoff', function () {
        $this->freezeTime();

        FailingJob::dispatch(tries: 3);
        runWorker();

        $job = TrackedJob::sole();

        expect($job->status)->toBe(JobStatus::Released)
            ->and($job->attempts)->toBe(1)
            ->and($job->failed_at)->toBeNull()
            ->and($job->exception_message)->toBe('Payment gateway exploded')
            ->and($job->available_at->timestamp)->toBe(now()->addSeconds(30)->timestamp);
    });

    it('ends as failed once attempts are exhausted', function () {
        FailingJob::dispatch(tries: 2);

        runWorker();
        expect(TrackedJob::sole()->status)->toBe(JobStatus::Released);

        $this->travel(31)->seconds();
        runWorker();

        $job = TrackedJob::sole();

        expect($job->status)->toBe(JobStatus::Failed)
            ->and($job->attempts)->toBe(2);
    });
});

describe('sync driver', function () {
    it('tracks jobs run synchronously', function () {
        SuccessfulJob::dispatch()->onConnection('sync');

        $job = TrackedJob::sole();

        expect($job->status)->toBe(JobStatus::Completed)
            ->and($job->connection)->toBe('sync')
            ->and($job->job_class)->toBe(SuccessfulJob::class)
            ->and($job->payload)->not->toBeNull()
            ->and($job->runtime_ms)->not->toBeNull();
    });

    it('tracks synchronous failures', function () {
        try {
            FailingJob::dispatch()->onConnection('sync');
        } catch (RuntimeException) {
            // Expected: sync jobs rethrow.
        }

        $job = TrackedJob::sole();

        expect($job->status)->toBe(JobStatus::Failed)
            ->and($job->exception_message)->toBe('Payment gateway exploded');
    });
});

it('creates the row on processing for jobs queued before tracking started', function () {
    config()->set('queue-pilot.enabled', false);
    SuccessfulJob::dispatch();
    expect(TrackedJob::count())->toBe(0);

    config()->set('queue-pilot.enabled', true);
    runWorker();

    $job = TrackedJob::sole();

    expect($job->status)->toBe(JobStatus::Completed)
        ->and($job->queue)->toBe('default')
        ->and($job->job_class)->toBe(SuccessfulJob::class)
        ->and($job->payload)->not->toBeNull();
});

it('links the native jobs table and tracked rows by uuid', function () {
    SuccessfulJob::dispatch();

    $uuid = json_decode(DB::table('jobs')->value('payload'), true)['uuid'];

    expect(TrackedJob::where('uuid', $uuid)->exists())->toBeTrue();
});
