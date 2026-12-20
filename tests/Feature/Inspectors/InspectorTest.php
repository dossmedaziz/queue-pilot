<?php

use Aws\Sqs\SqsClient;
use Dossmedaziz\QueuePilot\Inspectors\DatabaseInspector;
use Dossmedaziz\QueuePilot\Inspectors\GenericInspector;
use Dossmedaziz\QueuePilot\Inspectors\InspectorManager;
use Dossmedaziz\QueuePilot\Inspectors\NullInspector;
use Dossmedaziz\QueuePilot\Inspectors\QueueInspector;
use Dossmedaziz\QueuePilot\Inspectors\RedisInspector;
use Dossmedaziz\QueuePilot\Tests\Fixtures\SuccessfulJob;
use Illuminate\Queue\NullQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

it('resolves one inspector per driver', function (string $connection, array $config, string $expected) {
    config()->set("queue.connections.{$connection}", $config);

    expect(app(InspectorManager::class)->for($connection))->toBeInstanceOf($expected);
})->with([
    'database' => ['db', ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default'], DatabaseInspector::class],
    'redis' => ['rq', ['driver' => 'redis', 'connection' => 'default', 'queue' => 'default'], RedisInspector::class],
    'sync' => ['sync2', ['driver' => 'sync'], NullInspector::class],
    'unknown' => ['custom', ['driver' => 'something-else'], NullInspector::class],
]);

it('uses the size-only inspector for SQS when the AWS SDK is installed', function () {
    config()->set('queue.connections.aws', ['driver' => 'sqs', 'key' => 'k', 'secret' => 's', 'prefix' => 'https://sqs.eu-west-1.amazonaws.com/1', 'queue' => 'default', 'region' => 'eu-west-1']);

    expect(app(InspectorManager::class)->for('aws'))
        ->toBeInstanceOf(class_exists(SqsClient::class) ? GenericInspector::class : NullInspector::class);
});

it('reports sizes through Queue::size() with the generic inspector', function () {
    $inspector = new GenericInspector(new NullQueue);

    expect($inspector->capabilities()['size'])->toBeTrue()
        ->and($inspector->capabilities()['delayed'])->toBeFalse()
        ->and($inspector->size('default')->toArray())->toBe(['pending' => 0, 'delayed' => null, 'reserved' => null, 'total' => 0, 'error' => null]);
});

it('returns a null inspector for unconfigured connections', function () {
    expect(app(InspectorManager::class)->for('missing'))->toBeInstanceOf(NullInspector::class);
});

it('supports inspectors for custom drivers', function () {
    config()->set('queue.connections.custom', ['driver' => 'kafka']);
    $custom = new NullInspector;

    app(InspectorManager::class)->extend('kafka', fn () => $custom);

    expect(app(InspectorManager::class)->for('custom'))->toBe($custom);
});

describe('database', function () {
    beforeEach(function () {
        config()->set('queue.default', 'database');
        $this->inspector = app(InspectorManager::class)->for('database');
    });

    it('counts pending, delayed and reserved jobs', function () {
        SuccessfulJob::dispatch()->onQueue('high');
        SuccessfulJob::dispatch()->onQueue('high');
        SuccessfulJob::dispatch()->onQueue('high')->delay(now()->addHour());
        SuccessfulJob::dispatch()->onQueue('low');
        DB::table('jobs')->where('queue', 'high')->limit(1)->update(['reserved_at' => now()->getTimestamp()]);

        $size = $this->inspector->size('high');

        expect($size->toArray())->toBe(['pending' => 1, 'delayed' => 1, 'reserved' => 1, 'total' => 3, 'error' => null])
            ->and($this->inspector->size('low')->pending)->toBe(1)
            ->and($this->inspector->size('empty')->total())->toBe(0);
    });

    it('lists queues and pending jobs straight from the jobs table', function () {
        SuccessfulJob::dispatch()->onQueue('high');
        SuccessfulJob::dispatch()->onQueue('low');

        $jobs = $this->inspector->pendingJobs('high');

        expect($this->inspector->queues())->toBe(['high', 'low'])
            ->and($jobs)->toHaveCount(1)
            ->and($jobs[0]->jobClass)->toBe(SuccessfulJob::class)
            ->and($jobs[0]->uuid)->not->toBeNull()
            ->and($jobs[0]->reserved)->toBeFalse();
    });

    it('reports errors instead of throwing', function () {
        $inspector = new DatabaseInspector(DB::connection(), 'missing_table');

        expect($inspector->size('default')->error)->not->toBeNull()
            ->and($inspector->pendingJobs('default'))->toBe([])
            ->and($inspector->queues())->toBe([]);
    });
});

describe('redis', function () {
    beforeEach(function () {
        // Isolate from any real data in the local Redis.
        config()->set('database.redis.options.prefix', 'queue_pilot_test_'.bin2hex(random_bytes(4)).':');
        config()->set('queue.connections.redis', ['driver' => 'redis', 'connection' => 'default', 'queue' => 'default', 'retry_after' => 90]);

        try {
            app('redis')->connection()->ping();
        } catch (Throwable) {
            $this->markTestSkipped('Redis is not available.');
        }

        $this->inspector = app(InspectorManager::class)->for('redis');
    });

    afterEach(function () {
        try {
            $redis = app('redis')->connection();
            foreach (['queues:qp', 'queues:qp:delayed', 'queues:qp:reserved', 'queues:qp:notify'] as $key) {
                $redis->del($key);
            }
        } catch (Throwable) {
        }
    });

    it('counts pending, delayed and reserved jobs from the lists and sorted sets', function () {
        Queue::connection('redis')->push(new SuccessfulJob, '', 'qp');
        Queue::connection('redis')->push(new SuccessfulJob, '', 'qp');
        Queue::connection('redis')->later(now()->addHour(), new SuccessfulJob, '', 'qp');
        app('redis')->connection()->zadd('queues:qp:reserved', now()->addMinute()->getTimestamp(), '{"uuid":"r"}');

        $size = $this->inspector->size('qp');

        expect($size->toArray())->toBe(['pending' => 2, 'delayed' => 1, 'reserved' => 1, 'total' => 4, 'error' => null])
            ->and($size->total())->toBe(Queue::connection('redis')->size('qp'));
    });

    it('lists pending and delayed jobs', function () {
        Queue::connection('redis')->push(new SuccessfulJob, '', 'qp');
        Queue::connection('redis')->later(now()->addHour(), new SuccessfulJob, '', 'qp');

        $jobs = $this->inspector->pendingJobs('qp');

        expect($jobs)->toHaveCount(2)
            ->and($jobs[0]->availableAt)->toBeNull()
            ->and($jobs[1]->availableAt?->isFuture())->toBeTrue()
            ->and($jobs[1]->jobClass)->toBe(SuccessfulJob::class);
    });
});

it('never throws from an inspector, even when the backend is down', function () {
    config()->set('database.redis.default.port', 1);
    config()->set('queue.connections.redis', ['driver' => 'redis', 'connection' => 'default', 'queue' => 'default']);
    app()->forgetInstance('redis');

    /** @var QueueInspector $inspector */
    $inspector = app(InspectorManager::class)->for('redis');

    expect($inspector->size('default')->error)->not->toBeNull()
        ->and($inspector->pendingJobs('default'))->toBe([]);
});
