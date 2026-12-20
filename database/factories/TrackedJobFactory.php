<?php

namespace Dossmedaziz\QueuePilot\Database\Factories;

use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TrackedJob>
 */
class TrackedJobFactory extends Factory
{
    protected $model = TrackedJob::class;

    public function definition(): array
    {
        $class = 'App\\Jobs\\'.$this->faker->randomElement(['SendInvoice', 'SyncCustomer', 'GenerateReport', 'ResizeImage']);
        $uuid = (string) Str::uuid();
        $queuedAt = now()->subMinutes($this->faker->numberBetween(1, 120));

        return [
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'display_name' => $class,
            'job_class' => $class,
            'status' => JobStatus::Queued,
            'attempts' => 0,
            'max_tries' => null,
            'payload' => json_encode([
                'uuid' => $uuid,
                'displayName' => $class,
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'maxTries' => null,
                'data' => ['commandName' => $class, 'command' => 'O:8:"stdClass":0:{}'],
                'attempts' => 0,
            ]),
            'tags' => [],
            'queued_at' => $queuedAt,
            'available_at' => $queuedAt,
        ];
    }

    public function queued(): static
    {
        return $this->state(['status' => JobStatus::Queued]);
    }

    public function delayed(int $seconds = 300): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => JobStatus::Delayed,
            'available_at' => now()->addSeconds($seconds),
        ]);
    }

    public function processing(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => JobStatus::Processing,
            'attempts' => 1,
            'started_at' => now(),
            'worker_host' => 'worker-1',
            'worker_pid' => 1234,
        ]);
    }

    public function completed(int $runtimeMs = 250): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => JobStatus::Completed,
            'attempts' => 1,
            'started_at' => $attributes['queued_at']->copy()->addSecond(),
            'finished_at' => $attributes['queued_at']->copy()->addSecond()->addMilliseconds($runtimeMs),
            'runtime_ms' => $runtimeMs,
            'memory_peak' => 32 * 1024 * 1024,
            'worker_host' => 'worker-1',
            'worker_pid' => 1234,
        ]);
    }

    public function failed(string $message = 'Something went wrong', string $class = \RuntimeException::class): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => JobStatus::Failed,
            'attempts' => 1,
            'started_at' => $attributes['queued_at']->copy()->addSecond(),
            'finished_at' => $attributes['queued_at']->copy()->addSeconds(2),
            'failed_at' => $attributes['queued_at']->copy()->addSeconds(2),
            'runtime_ms' => 1000,
            'exception_class' => $class,
            'exception_message' => $message,
            'exception_trace' => "{$class}: {$message} in /app/app/Jobs/Example.php:10\nStack trace:\n#0 {main}",
        ]);
    }

    public function released(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => JobStatus::Released,
            'attempts' => 1,
            'available_at' => now()->addSeconds(30),
        ]);
    }

    public function onQueue(string $queue, string $connection = 'database'): static
    {
        return $this->state(['queue' => $queue, 'connection' => $connection]);
    }

    public function forClass(string $class): static
    {
        return $this->state(['job_class' => $class, 'display_name' => $class]);
    }

    /**
     * @param  list<string>  $tags
     */
    public function tagged(array $tags): static
    {
        return $this->state(['tags' => $tags]);
    }
}
