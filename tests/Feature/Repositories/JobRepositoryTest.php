<?php

use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Repositories\JobFilters;
use Dossmedaziz\QueuePilot\Repositories\JobRepository;

function filter(array $input): array
{
    return app(JobRepository::class)
        ->sorted(JobFilters::fromArray($input))
        ->pluck('uuid')
        ->all();
}

describe('filters', function () {
    it('filters by status (multi-select)', function () {
        $failed = TrackedJob::factory()->failed()->create();
        $completed = TrackedJob::factory()->completed()->create();
        TrackedJob::factory()->queued()->create();

        expect(filter(['status' => ['failed']]))->toBe([$failed->uuid])
            ->and(filter(['status' => ['failed', 'completed']]))->toEqualCanonicalizing([$failed->uuid, $completed->uuid])
            ->and(filter(['status' => 'failed,completed']))->toEqualCanonicalizing([$failed->uuid, $completed->uuid]);
    });

    it('filters by delayed and released statuses', function () {
        $delayed = TrackedJob::factory()->delayed()->create();
        $released = TrackedJob::factory()->released()->create();
        TrackedJob::factory()->processing()->create();

        expect(filter(['status' => ['delayed']]))->toBe([$delayed->uuid])
            ->and(filter(['status' => ['released']]))->toBe([$released->uuid]);
    });

    it('filters by queue (multi-select)', function () {
        $high = TrackedJob::factory()->onQueue('high')->create();
        $emails = TrackedJob::factory()->onQueue('emails')->create();
        TrackedJob::factory()->onQueue('default')->create();

        expect(filter(['queue' => ['high']]))->toBe([$high->uuid])
            ->and(filter(['queue' => ['high', 'emails']]))->toEqualCanonicalizing([$high->uuid, $emails->uuid]);
    });

    it('filters by connection', function () {
        $redis = TrackedJob::factory()->onQueue('default', 'redis')->create();
        TrackedJob::factory()->onQueue('default', 'database')->create();

        expect(filter(['connection' => 'redis']))->toBe([$redis->uuid]);
    });

    it('filters by job class', function () {
        $invoice = TrackedJob::factory()->forClass('App\Jobs\SendInvoice')->create();
        TrackedJob::factory()->forClass('App\Jobs\SendInvoiceReminder')->create();

        expect(filter(['job_class' => 'App\Jobs\SendInvoice']))->toBe([$invoice->uuid]);
    });

    it('searches by uuid', function () {
        $job = TrackedJob::factory()->create();
        TrackedJob::factory()->count(2)->create();

        expect(filter(['search' => $job->uuid]))->toBe([$job->uuid]);
    });

    it('searches by job class', function () {
        $job = TrackedJob::factory()->forClass('App\Jobs\ImportCatalogue')->create();
        TrackedJob::factory()->forClass('App\Jobs\SendInvoice')->create();

        expect(filter(['search' => 'catalogue']))->toBe([$job->uuid]);
    });

    it('searches by exception message', function () {
        $job = TrackedJob::factory()->failed('Connection refused by smtp.example.test')->create();
        TrackedJob::factory()->failed('Timeout')->create();

        expect(filter(['search' => 'refused']))->toBe([$job->uuid]);
    });

    it('searches by tag', function () {
        $job = TrackedJob::factory()->tagged(['tenant:acme', 'priority'])->create();
        TrackedJob::factory()->tagged(['tenant:globex'])->create();

        expect(filter(['search' => 'acme']))->toBe([$job->uuid]);
    });

    it('filters by exact tag', function () {
        $job = TrackedJob::factory()->tagged(['order:1', 'vip'])->create();
        TrackedJob::factory()->tagged(['order:10'])->create();
        TrackedJob::factory()->tagged([])->create();

        expect(filter(['tag' => 'order:1']))->toBe([$job->uuid])
            ->and(filter(['tag' => 'vip']))->toBe([$job->uuid]);
    });

    it('filters by queued_at date range', function () {
        $old = TrackedJob::factory()->create(['queued_at' => '2026-12-01 10:00:00']);
        $mid = TrackedJob::factory()->create(['queued_at' => '2026-12-10 10:00:00']);
        $new = TrackedJob::factory()->create(['queued_at' => '2026-12-14 23:30:00']);

        expect(filter(['from' => '2026-12-05']))->toEqualCanonicalizing([$mid->uuid, $new->uuid])
            ->and(filter(['to' => '2026-12-10']))->toEqualCanonicalizing([$old->uuid, $mid->uuid])
            ->and(filter(['from' => '2026-12-05', 'to' => '2026-12-12']))->toBe([$mid->uuid])
            ->and(filter(['to' => '2026-12-14']))->toContain($new->uuid);
    });

    it('filters by finished_at date range', function () {
        $early = TrackedJob::factory()->completed()->create(['finished_at' => '2026-12-01 10:00:00']);
        $late = TrackedJob::factory()->completed()->create(['finished_at' => '2026-12-10 10:00:00']);
        TrackedJob::factory()->queued()->create(['queued_at' => '2026-12-10 10:00:00']);

        expect(filter(['date_field' => 'finished_at', 'from' => '2026-12-05']))->toBe([$late->uuid])
            ->and(filter(['date_field' => 'finished_at', 'to' => '2026-12-05']))->toBe([$early->uuid]);
    });

    it('filters by runtime greater than', function () {
        $slow = TrackedJob::factory()->completed(5000)->create();
        TrackedJob::factory()->completed(100)->create();
        TrackedJob::factory()->queued()->create();

        expect(filter(['runtime_gt' => 1000]))->toBe([$slow->uuid]);
    });

    it('filters by exact exception message', function () {
        $job = TrackedJob::factory()->failed('Timeout')->create();
        TrackedJob::factory()->failed('Timeout while connecting')->create();

        expect(filter(['exception' => 'Timeout']))->toBe([$job->uuid]);
    });

    it('combines filters', function () {
        $match = TrackedJob::factory()->failed('Boom')->onQueue('high')->tagged(['vip'])->create();
        TrackedJob::factory()->failed('Boom')->onQueue('default')->tagged(['vip'])->create();
        TrackedJob::factory()->completed()->onQueue('high')->tagged(['vip'])->create();

        expect(filter(['status' => ['failed'], 'queue' => ['high'], 'tag' => 'vip', 'search' => 'boom']))
            ->toBe([$match->uuid]);
    });
});

describe('sorting', function () {
    it('sorts newest first by default', function () {
        $first = TrackedJob::factory()->create();
        $second = TrackedJob::factory()->create();

        expect(filter([]))->toBe([$second->uuid, $first->uuid]);
    });

    it('sorts by a column in either direction', function (string $sort, string $column, array $values) {
        $jobs = collect($values)->map(fn ($value) => TrackedJob::factory()->completed()->create([$column => $value]));

        $ascending = $jobs->sortBy(fn ($job) => $job->getRawOriginal($column))->pluck('uuid')->all();

        expect(filter(['sort' => $sort, 'direction' => 'asc']))->toBe($ascending)
            ->and(filter(['sort' => $sort, 'direction' => 'desc']))->toBe(array_reverse($ascending));
    })->with([
        'queued_at' => ['queued_at', 'queued_at', ['2026-12-03 00:00:00', '2026-12-01 00:00:00', '2026-12-02 00:00:00']],
        'runtime' => ['runtime', 'runtime_ms', [300, 100, 200]],
        'attempts' => ['attempts', 'attempts', [3, 1, 2]],
        'status' => ['status', 'status', ['queued', 'completed', 'failed']],
    ]);

    it('ignores unknown sort columns', function () {
        expect(JobFilters::fromArray(['sort' => 'payload; drop table'])->sort)->toBeNull();
    });
});

describe('pagination', function () {
    it('paginates with the requested page size and keeps the query string', function () {
        TrackedJob::factory()->count(60)->create();
        request()->merge(['per_page' => 50, 'status' => ['queued']]);

        $page = app(JobRepository::class)->paginate(JobFilters::fromArray(['per_page' => 50]));

        expect($page->perPage())->toBe(50)
            ->and($page->total())->toBe(60)
            ->and($page->count())->toBe(50)
            ->and($page->url(2))->toContain('per_page=50');
    });

    it('falls back to the configured page size for unsupported sizes', function () {
        config()->set('queue-pilot.per_page', 50);

        expect(JobFilters::fromArray(['per_page' => 7])->perPage)->toBe(50)
            ->and(JobFilters::fromArray(['per_page' => 100])->perPage)->toBe(100);
    });

    it('leaves heavy columns out of list queries', function () {
        TrackedJob::factory()->failed()->create();

        $job = app(JobRepository::class)->paginate(new JobFilters)->first();

        expect($job->getAttributes())->not->toHaveKeys(['payload', 'exception_trace']);
    });
});

describe('JobFilters', function () {
    it('drops invalid values from untrusted input', function () {
        $filters = JobFilters::fromArray([
            'status' => ['failed', 'nonsense'],
            'queue' => ['', ' high '],
            'from' => 'not a date',
            'runtime_gt' => '-5',
            'date_field' => 'payload',
            'direction' => 'sideways',
            'search' => '   ',
        ]);

        expect($filters->statuses)->toBe(['failed'])
            ->and($filters->queues)->toBe(['high'])
            ->and($filters->from)->toBeNull()
            ->and($filters->runtimeGt)->toBeNull()
            ->and($filters->dateField)->toBe('queued_at')
            ->and($filters->direction)->toBe('desc')
            ->and($filters->search)->toBeNull()
            ->and($filters->isFiltered())->toBeTrue();
    });

    it('round-trips through the query string', function () {
        $input = [
            'status' => ['failed', 'released'],
            'queue' => ['high'],
            'connection' => 'redis',
            'job_class' => 'App\Jobs\SendInvoice',
            'search' => 'timeout',
            'tag' => 'vip',
            'date_field' => 'finished_at',
            'from' => '2026-12-01T00:00:00+00:00',
            'to' => '2026-12-02T00:00:00+00:00',
            'runtime_gt' => 1000,
            'sort' => 'runtime',
            'direction' => 'asc',
            'per_page' => 100,
        ];

        expect(JobFilters::fromArray(JobFilters::fromArray($input)->toQuery())->toQuery())
            ->toBe(JobFilters::fromArray($input)->toQuery())
            ->and(JobFilters::fromArray($input)->toQuery())->toMatchArray(['status' => ['failed', 'released'], 'sort' => 'runtime']);
    });

    it('exposes the complete filter state for the UI', function () {
        expect((new JobFilters)->toArray())->toBe([
            'status' => [], 'queue' => [], 'connection' => null, 'job_class' => null, 'search' => null,
            'tag' => null, 'exception' => null, 'date_field' => 'queued_at', 'from' => null, 'to' => null,
            'runtime_gt' => null, 'sort' => null, 'direction' => 'desc', 'per_page' => 25,
        ]);
    });

    it('omits defaults from the query string', function () {
        expect((new JobFilters)->toQuery())->toBe([])
            ->and((new JobFilters)->isFiltered())->toBeFalse();
    });

    it('creates modified copies', function () {
        $filters = new JobFilters(queues: ['high']);
        $failed = $filters->with(['statuses' => ['failed']]);

        expect($failed->statuses)->toBe(['failed'])
            ->and($failed->queues)->toBe(['high'])
            ->and($filters->statuses)->toBe([]);
    });
});

describe('lookups', function () {
    it('finds a job by uuid', function () {
        $job = TrackedJob::factory()->create();

        expect(app(JobRepository::class)->find($job->uuid)?->id)->toBe($job->id)
            ->and(app(JobRepository::class)->find('missing'))->toBeNull();
    });

    it('returns the whole retry chain from any member, oldest first', function () {
        $original = TrackedJob::factory()->failed()->create();
        $retry1 = TrackedJob::factory()->failed()->create(['retried_from_uuid' => $original->uuid]);
        $retry2 = TrackedJob::factory()->completed()->create(['retried_from_uuid' => $retry1->uuid]);
        TrackedJob::factory()->create();

        $expected = [$original->uuid, $retry1->uuid, $retry2->uuid];
        $repository = app(JobRepository::class);

        expect($repository->retryChain($original)->pluck('uuid')->all())->toBe($expected)
            ->and($repository->retryChain($retry1)->pluck('uuid')->all())->toBe($expected)
            ->and($repository->retryChain($retry2)->pluck('uuid')->all())->toBe($expected);
    });

    it('lists distinct queues, connections and job classes', function () {
        TrackedJob::factory()->onQueue('high', 'redis')->forClass('App\Jobs\B')->create();
        TrackedJob::factory()->onQueue('default', 'database')->forClass('App\Jobs\A')->create();
        TrackedJob::factory()->onQueue('high', 'redis')->forClass('App\Jobs\A')->create();

        $repository = app(JobRepository::class);

        expect($repository->queues())->toBe(['default', 'high'])
            ->and($repository->connections())->toBe(['database', 'redis'])
            ->and($repository->jobClasses())->toBe(['App\Jobs\A', 'App\Jobs\B'])
            ->and($repository->jobClasses('Jobs\B'))->toBe(['App\Jobs\B']);
    });

    it('counts and lazily iterates uuids matching filters', function () {
        $failed = TrackedJob::factory()->count(3)->failed()->create();
        TrackedJob::factory()->count(2)->completed()->create();

        $filters = new JobFilters(statuses: ['failed']);
        $repository = app(JobRepository::class);

        expect($repository->count($filters))->toBe(3)
            ->and($repository->uuids($filters, chunkSize: 2)->all())->toEqualCanonicalizing($failed->pluck('uuid')->all());
    });
});

it('reads date filters in the display timezone and queries in the app timezone', function () {
    config()->set('app.timezone', 'UTC');
    config()->set('queue-pilot.timezone', 'Europe/Paris');

    $filters = JobFilters::fromArray(['from' => '2026-12-15', 'to' => '2026-12-15T10:30', 'date_field' => 'queued_at']);

    expect($filters->from?->toIso8601String())->toBe('2026-12-14T23:00:00+00:00')
        ->and($filters->to?->toIso8601String())->toBe('2026-12-15T09:30:00+00:00')
        ->and(JobFilters::fromArray(['from' => '2026-12-15T10:00:00+02:00'])->from?->toIso8601String())->toBe('2026-12-15T08:00:00+00:00');

    $inside = TrackedJob::factory()->create(['queued_at' => '2026-12-15 09:00:00']);
    TrackedJob::factory()->create(['queued_at' => '2026-12-14 22:30:00']);
    TrackedJob::factory()->create(['queued_at' => '2026-12-15 09:45:00']);

    expect(app(JobRepository::class)->query($filters)->pluck('uuid')->all())->toBe([$inside->uuid]);
});
