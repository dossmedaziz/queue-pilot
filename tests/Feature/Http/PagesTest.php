<?php

use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\Tests\Fixtures\SuccessfulJob;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    QueuePilot::auth(fn () => true);
});

describe('dashboard', function () {
    it('renders stats and a chart series', function () {
        TrackedJob::factory()->completed(200)->create(['finished_at' => now()->subMinutes(5)]);
        TrackedJob::factory()->failed()->create(['failed_at' => now()->subMinutes(5)]);
        TrackedJob::factory()->queued()->create();

        $this->get('/queue-pilot')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Dashboard')
            ->where('range', '1h')
            ->where('ranges', ['1h', '24h', '7d'])
            ->where('stats.completed', 1)
            ->where('stats.failed', 1)
            ->where('stats.queued', 1)
            ->where('stats.failure_rate', 50)
            ->has('series', 60)
            ->has('series.0', fn (Page $point) => $point->hasAll(['time', 'processed', 'failed']))
            ->missing('queues')
            ->loadDeferredProps(fn (Page $reload) => $reload
                ->has('queues', 1)
                ->where('queues.0.queue', 'default')
            )
        );
    });

    it('accepts known ranges only', function (string $range, string $expected, int $points) {
        $this->get('/queue-pilot?range='.$range)->assertInertia(fn (Page $page) => $page
            ->where('range', $expected)
            ->has('series', $points)
        );
    })->with([
        ['24h', '24h', 48],
        ['7d', '7d', 168],
        ['1y', '1h', 60],
    ]);

    it('shares QueuePilot config with every page', function () {
        config()->set('queue-pilot.poll_interval', 7000);

        $this->get('/queue-pilot')->assertInertia(fn (Page $page) => $page
            ->where('queuePilot.basePath', '/queue-pilot')
            ->where('queuePilot.pollInterval', 7000)
            ->where('queuePilot.canManage', true)
            ->where('queuePilot.storePayload', true)
            ->where('queuePilot.routes', fn ($routes) => $routes['dashboard'] === '/queue-pilot'
                && $routes['jobs.show'] === '/queue-pilot/jobs/{uuid}')
            ->has('queuePilot.assets', fn (Page $assets) => $assets->hasAll(['published', 'current']))
        );
    });

    it('shares flash messages', function () {
        $this->withSession([QueuePilot::FLASH_KEY => ['type' => 'success', 'message' => 'Retried 3 jobs.']])
            ->get('/queue-pilot')
            ->assertInertia(fn (Page $page) => $page->where('flash.message', 'Retried 3 jobs.'));
    });
});

describe('jobs index', function () {
    it('renders filters and options, and defers the job list', function () {
        TrackedJob::factory()->failed('Boom')->onQueue('high')->create();
        TrackedJob::factory()->completed()->onQueue('default')->create();

        $this->get('/queue-pilot/jobs?status[]=failed&queue[]=high&sort=runtime&direction=asc')
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Jobs/Index')
                ->where('filters.status', ['failed'])
                ->where('filters.queue', ['high'])
                ->where('filters.sort', 'runtime')
                ->where('filters.direction', 'asc')
                ->where('filters.per_page', 25)
                ->where('options.queues', ['default', 'high'])
                ->where('options.statuses', ['queued', 'delayed', 'processing', 'completed', 'failed', 'released'])
                ->where('options.per_page', [25, 50, 100])
                ->missing('jobs')
                ->loadDeferredProps(fn (Page $reload) => $reload
                    ->has('jobs.data', 1)
                    ->where('jobs.data.0.status', 'failed')
                    ->where('jobs.data.0.queue', 'high')
                    ->where('jobs.meta.total', 1)
                    ->has('jobs.links', fn (Page $links) => $links->hasAll(['prev', 'next']))
                )
            );
    });

    it('serializes jobs in the shape the frontend expects', function () {
        TrackedJob::factory()->completed(321)->tagged(['vip'])->forClass('App\Jobs\SendInvoice')->create();

        $this->get('/queue-pilot/jobs')->assertInertia(fn (Page $page) => $page
            ->loadDeferredProps(fn (Page $reload) => $reload->has('jobs.data.0', fn (Page $job) => $job
                ->where('short_name', 'SendInvoice')
                ->where('runtime_ms', 321)
                ->where('tags', ['vip'])
                ->where('queued_at', fn ($value) => str_ends_with($value, 'Z'))
                ->hasAll([
                    'uuid', 'display_name', 'job_class', 'connection', 'queue', 'status', 'attempts',
                    'max_tries', 'exception_class', 'exception_message', 'available_at', 'started_at',
                    'finished_at', 'failed_at', 'wait_ms', 'worker_host', 'retried_from_uuid', 'retried',
                ])
            ))
        );
    });

    it('paginates with the requested size', function () {
        TrackedJob::factory()->count(30)->create();

        $this->get('/queue-pilot/jobs?per_page=25&page=2')->assertInertia(fn (Page $page) => $page
            ->loadDeferredProps(fn (Page $reload) => $reload
                ->has('jobs.data', 5)
                ->where('jobs.meta.current_page', 2)
                ->where('jobs.meta.last_page', 2)
                ->where('jobs.links.next', null)
                ->where('jobs.links.prev', fn ($url) => str_contains($url, 'per_page=25') && str_contains($url, 'page=1'))
            )
        );
    });

    it('searches job classes for the filter', function () {
        TrackedJob::factory()->forClass('App\Jobs\SendInvoice')->create();
        TrackedJob::factory()->forClass('App\Jobs\ResizeImage')->create();

        $this->getJson('/queue-pilot/api/job-classes?search=invoice')
            ->assertOk()
            ->assertExactJson(['data' => ['App\Jobs\SendInvoice']]);
    });
});

describe('job detail', function () {
    it('renders the job with a masked, expanded payload', function () {
        $command = new stdClass;
        $command->password = 'secret-data';
        $command->orderId = 42;
        $command = serialize($command);

        $job = TrackedJob::factory()->completed()->create([
            'payload' => json_encode([
                'uuid' => 'x',
                'displayName' => 'App\Jobs\Charge',
                'api_key' => 'sk_live_123',
                'data' => ['commandName' => 'App\Jobs\Charge', 'command' => $command],
            ]),
        ]);

        $this->get("/queue-pilot/jobs/{$job->uuid}")->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Jobs/Show')
            ->where('job.uuid', $job->uuid)
            ->where('job.payload.state', 'stored')
            ->where('job.payload.data.api_key', '********')
            ->where('job.payload.data.data.command.__class', 'stdClass')
            ->where('job.payload.data.data.command.orderId', 42)
            ->where('job.payload.data.data.command.password', '********')
            ->where('actions.rerun', true)
            ->where('actions.retry', false)
            ->where('actions.rerun_disabled_reason', null)
            ->has('retryChain', 1)
            // Retry commands only apply to failed jobs.
            ->where('commands', [])
        );
    });

    it('explains why a job without payload cannot be re-run', function () {
        config()->set('queue-pilot.store_payload', false);
        $job = TrackedJob::factory()->completed()->create(['payload' => null]);

        $this->get("/queue-pilot/jobs/{$job->uuid}")->assertInertia(fn (Page $page) => $page
            ->where('job.payload.state', 'disabled')
            ->where('actions.rerun', false)
            ->where('actions.rerun_disabled_reason', fn ($reason) => str_contains($reason, 'store_payload'))
        );
    });

    it('shows truncated payloads as masked text', function () {
        $job = TrackedJob::factory()->completed()->create(['payload' => '{"token":"abc","data":{"x":"'.str_repeat('y', 50)."\n…[truncated 10 bytes]"]);

        $this->get("/queue-pilot/jobs/{$job->uuid}")->assertInertia(fn (Page $page) => $page
            ->where('job.payload.state', 'truncated')
            ->where('job.payload.raw', fn ($raw) => str_contains($raw, '"token":"********"') && ! str_contains($raw, 'abc'))
            ->where('actions.rerun', false)
        );
    });

    it('includes the full exception and the retry chain', function () {
        $original = TrackedJob::factory()->failed('First failure')->create();
        $retry = TrackedJob::factory()->failed('Second failure')->create(['retried_from_uuid' => $original->uuid]);

        $this->get("/queue-pilot/jobs/{$retry->uuid}")->assertInertia(fn (Page $page) => $page
            ->where('job.exception_message', 'Second failure')
            ->where('job.exception_trace', fn ($trace) => str_contains($trace, 'Stack trace'))
            ->where('retryChain.0.uuid', $original->uuid)
            ->where('retryChain.1.uuid', $retry->uuid)
            ->where('actions.retry', true)
        );
    });

    it('returns 404 for unknown jobs', function () {
        $this->get('/queue-pilot/jobs/does-not-exist')->assertNotFound();
    });
});

describe('failed jobs', function () {
    it('lists failed jobs only, with top failure groups', function () {
        TrackedJob::factory()->count(3)->failed('Timeout talking to Stripe')->create();
        TrackedJob::factory()->failed('Disk full')->create();
        TrackedJob::factory()->completed()->create();

        $this->get('/queue-pilot/failed?status[]=completed')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Failed/Index')
            ->where('filters.status', ['failed'])
            ->loadDeferredProps(fn (Page $reload) => $reload
                ->where('jobs.meta.total', 4)
                ->has('groups', 2)
                ->where('groups.0.exception_message', 'Timeout talking to Stripe')
                ->where('groups.0.count', 3)
                ->where('groups.1.count', 1)
            )
        );
    });

    it('imports failures from the native failed_jobs table', function () {
        app('queue.failer')->log('database', 'emails', json_encode([
            'uuid' => '9d1c1b5e-0000-4000-8000-000000000001',
            'displayName' => 'App\Jobs\SendWelcomeEmail',
            'job' => 'Illuminate\Queue\CallQueuedHandler@call',
            'maxTries' => 3,
            'attempts' => 3,
            'data' => ['commandName' => 'App\Jobs\SendWelcomeEmail', 'command' => 'O:8:"stdClass":0:{}'],
        ]), new RuntimeException('SMTP connection refused'));

        $this->get('/queue-pilot/failed')->assertInertia(fn (Page $page) => $page
            ->loadDeferredProps(fn (Page $reload) => $reload
                ->where('jobs.meta.total', 1)
                ->where('jobs.data.0.uuid', '9d1c1b5e-0000-4000-8000-000000000001')
                ->where('jobs.data.0.queue', 'emails')
                ->where('jobs.data.0.exception_class', RuntimeException::class)
                ->where('jobs.data.0.exception_message', 'SMTP connection refused')
            )
        );

        expect(TrackedJob::sole()->max_tries)->toBe(3);
    });
});

describe('queues', function () {
    it('lists queues with live sizes from the database driver', function () {
        config()->set('queue.default', 'database');
        DB::table('jobs')->insert([
            ['queue' => 'high', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => now()->subMinute()->getTimestamp(), 'created_at' => now()->getTimestamp()],
            ['queue' => 'high', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => now()->addHour()->getTimestamp(), 'created_at' => now()->getTimestamp()],
            ['queue' => 'high', 'payload' => '{}', 'attempts' => 1, 'reserved_at' => now()->getTimestamp(), 'available_at' => now()->getTimestamp(), 'created_at' => now()->getTimestamp()],
        ]);

        $this->get('/queue-pilot/queues')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Queues/Index')
            ->where('capabilities.pause', method_exists(QueueManager::class, 'pause'))
            ->where('queues', fn ($queues) => collect($queues)->contains(fn ($q) => $q['connection'] === 'database'
                && $q['queue'] === 'high'
                && $q['pending'] === 1 && $q['delayed'] === 1 && $q['reserved'] === 1
                && $q['live'] === true && $q['clearable'] === true && $q['inspectable'] === true))
            ->where('inspected', null)
        );
    });

    it('lists pending jobs of an inspected queue', function () {
        config()->set('queue.default', 'database');
        SuccessfulJob::dispatch()->onQueue('high');

        $this->get('/queue-pilot/queues?connection=database&inspect=high')->assertInertia(fn (Page $page) => $page
            ->where('inspected.queue', 'high')
            ->has('inspected.jobs', 1)
            ->where('inspected.jobs.0.job_class', SuccessfulJob::class)
        );
    });
});
