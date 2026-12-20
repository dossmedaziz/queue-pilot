<?php

use Dossmedaziz\QueuePilot\QueuePilotServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

it('merges the package config', function () {
    expect(config('queue-pilot.path'))->toBe('queue-pilot')
        ->and(config('queue-pilot.middleware'))->toBe(['web'])
        ->and(config('queue-pilot.store_payload'))->toBeTrue()
        ->and(config('queue-pilot.retention.completed'))->toBe(24);
});

it('registers publishable config, migrations and assets', function (string $tag) {
    $paths = ServiceProvider::pathsToPublish(QueuePilotServiceProvider::class, $tag);

    expect($paths)->not->toBeEmpty();
})->with([
    'queue-pilot-config',
    'queue-pilot-migrations',
    'queue-pilot-assets',
]);

it('publishes assets to public/vendor/queue-pilot', function () {
    $paths = ServiceProvider::pathsToPublish(QueuePilotServiceProvider::class, 'queue-pilot-assets');

    expect(array_values($paths))->toBe([public_path('vendor/queue-pilot')]);
});

it('creates the queue_pilot_jobs table with the expected columns', function () {
    expect(Schema::hasColumns('queue_pilot_jobs', [
        'id', 'uuid', 'connection', 'queue', 'display_name', 'job_class', 'status',
        'attempts', 'max_tries', 'payload', 'tags', 'exception_class',
        'exception_message', 'exception_trace', 'queued_at', 'available_at',
        'started_at', 'finished_at', 'failed_at', 'runtime_ms', 'memory_peak',
        'worker_host', 'worker_pid', 'retried_from_uuid', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('creates the queue_pilot_metrics table with the expected columns', function () {
    expect(Schema::hasColumns('queue_pilot_metrics', [
        'bucket_at', 'queue', 'job_class', 'processed_count', 'failed_count',
        'total_runtime_ms', 'avg_runtime_ms',
    ]))->toBeTrue();
});

it('runs migrations on the configured connection', function () {
    config()->set('database.connections.queue_pilot', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);
    config()->set('queue-pilot.database.connection', 'queue_pilot');

    $this->artisan('migrate', [
        '--database' => 'queue_pilot',
        '--path' => realpath(__DIR__.'/../../database/migrations'),
        '--realpath' => true,
    ])->assertSuccessful();

    expect(Schema::connection('queue_pilot')->hasTable('queue_pilot_jobs'))->toBeTrue()
        ->and(Schema::connection('queue_pilot')->hasTable('queue_pilot_metrics'))->toBeTrue();
});
