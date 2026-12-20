<?php

use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\Repositories\JobFilters;
use Dossmedaziz\QueuePilot\Repositories\StatsRepository;
use Dossmedaziz\QueuePilot\Tracking\MetricsRecorder;

beforeEach(function () {
    $this->freezeTime();
    $this->stats = app(StatsRepository::class);
});

it('computes the overview numbers', function () {
    TrackedJob::factory()->queued()->create();
    TrackedJob::factory()->delayed()->create();
    TrackedJob::factory()->released()->create();
    TrackedJob::factory()->processing()->count(2)->create();
    TrackedJob::factory()->completed(100)->create(['finished_at' => now()->subMinutes(10)]);
    TrackedJob::factory()->completed(300)->create(['finished_at' => now()->subHours(3)]);
    TrackedJob::factory()->completed(999)->create(['finished_at' => now()->subDays(2)]);
    TrackedJob::factory()->failed()->create(['failed_at' => now()->subHour()]);
    TrackedJob::factory()->failed()->create(['failed_at' => now()->subDays(3)]);

    expect($this->stats->overview())->toBe([
        'queued' => 3,
        'processing' => 2,
        'completed' => 2,
        'failed' => 1,
        'throughput_per_minute' => round(1 / 60, 2),
        'avg_runtime_ms' => 200,
        'failure_rate' => round(1 / 3 * 100, 2),
    ]);
});

it('handles an empty database', function () {
    expect($this->stats->overview())->toMatchArray([
        'queued' => 0, 'completed' => 0, 'avg_runtime_ms' => null, 'failure_rate' => null,
    ]);
});

it('builds a continuous series from metrics', function () {
    $metrics = app(MetricsRecorder::class);
    $metrics->record('default', 'A', now()->subMinutes(5), 10, failed: false);
    $metrics->record('default', 'A', now()->subMinutes(5), 10, failed: false);
    $metrics->record('high', 'B', now()->subMinutes(5), 0, failed: true);
    $metrics->record('default', 'A', now()->subHours(2), 10, failed: false);

    $series = $this->stats->series('1h');

    expect($series)->toHaveCount(60)
        ->and(array_sum(array_column($series, 'processed')))->toBe(2)
        ->and(array_sum(array_column($series, 'failed')))->toBe(1)
        ->and(collect($series)->firstWhere('processed', 2)['failed'])->toBe(1);

    expect(array_sum(array_column($this->stats->series('24h'), 'processed')))->toBe(3);
});

it('builds the series from the jobs table when metrics are disabled', function () {
    config()->set('queue-pilot.metrics.enabled', false);
    TrackedJob::factory()->completed()->count(2)->create(['finished_at' => now()->subMinutes(3)]);
    TrackedJob::factory()->failed()->create(['finished_at' => now()->subMinutes(3), 'failed_at' => now()->subMinutes(3)]);
    TrackedJob::factory()->completed()->create(['finished_at' => now()->subDays(3)]);

    expect(array_sum(array_column($this->stats->series('1h'), 'processed')))->toBe(2)
        ->and(array_sum(array_column($this->stats->series('1h'), 'failed')))->toBe(1)
        ->and($this->stats->series('7d'))->toHaveCount(168)
        ->and(array_sum(array_column($this->stats->series('7d'), 'processed')))->toBe(3);
});

it('breaks numbers down per queue, including wait and run times', function () {
    config()->set('queue.default', 'sync');

    TrackedJob::factory()->onQueue('high')->completed(100)->create([
        'available_at' => now()->subSeconds(10),
        'started_at' => now()->subSeconds(8),
        'finished_at' => now()->subSeconds(7),
    ]);
    TrackedJob::factory()->onQueue('high')->completed(300)->create([
        'available_at' => now()->subSeconds(10),
        'started_at' => now()->subSeconds(6),
        'finished_at' => now()->subSeconds(5),
    ]);
    TrackedJob::factory()->onQueue('high')->failed()->create([
        'available_at' => now()->subSeconds(63),
        'started_at' => now()->subSeconds(60),
        'failed_at' => now()->subMinute(),
    ]);
    TrackedJob::factory()->onQueue('high')->processing()->create([
        'available_at' => now()->subSeconds(3),
        'started_at' => now(),
    ]);
    TrackedJob::factory()->onQueue('low', 'redis')->queued()->create();

    $queues = collect($this->stats->queues())->keyBy(fn ($q) => $q['connection'].':'.$q['queue']);
    $high = $queues['database:high'];

    expect($high['processing'])->toBe(1)
        ->and($high['failed'])->toBe(1)
        ->and($high['avg_runtime_ms'])->toBe(200)
        // Waits of 2s, 4s, 3s and 3s.
        ->and($high['avg_wait_ms'])->toBe(3000)
        ->and($queues->has('redis:low'))->toBeTrue();
});

it('groups failures by exception', function () {
    TrackedJob::factory()->count(3)->failed('Timeout', RuntimeException::class)->onQueue('high')->create();
    TrackedJob::factory()->failed('Timeout', LogicException::class)->create();
    TrackedJob::factory()->failed('Disk full')->create();
    TrackedJob::factory()->completed()->create(['exception_message' => 'Timeout']);

    $groups = $this->stats->failureGroups(new JobFilters);

    expect($groups)->toHaveCount(3)
        ->and($groups[0])->toMatchArray(['exception_class' => RuntimeException::class, 'exception_message' => 'Timeout', 'count' => 3])
        ->and($this->stats->failureGroups(new JobFilters(queues: ['high'])))->toHaveCount(1);
});
