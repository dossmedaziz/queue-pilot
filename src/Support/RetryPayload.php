<?php

namespace Dossmedaziz\QueuePilot\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Queue\Console\RetryCommand;

/**
 * Prepares a payload for being pushed again exactly the way
 * `php artisan queue:retry` does on the installed Laravel version (reset
 * attempts, refresh retryUntil, queue options), by reusing its methods.
 *
 * @internal
 */
final class RetryPayload extends RetryCommand
{
    public static function using(Application $app): self
    {
        $instance = new self;
        $instance->setLaravel($app);

        return $instance;
    }

    public function prepare(string $payload): string
    {
        return (string) $this->refreshRetryUntil($this->resetAttempts($payload));
    }

    /**
     * Driver options for pushRaw() (e.g. SQS FIFO message groups, Laravel 13+).
     *
     * @return array<string, mixed>
     */
    public function optionsFor(object $queue, string $queueName, string $payload): array
    {
        if (! method_exists($this, 'getQueueableOptions')) {
            return [];
        }

        return (array) $this->getQueueableOptions($queue, (object) ['queue' => $queueName, 'payload' => $payload]);
    }
}
