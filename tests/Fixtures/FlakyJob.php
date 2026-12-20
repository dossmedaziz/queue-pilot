<?php

namespace Dossmedaziz\QueuePilot\Tests\Fixtures;

use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Fails while FlakyJob::$failuresLeft > 0, then succeeds.
 */
class FlakyJob implements ShouldQueue
{
    use Queueable;

    public static int $failuresLeft = 0;

    public static int $handled = 0;

    public int $tries = 1;

    public function __construct(public string $reference = 'flaky', public bool $withDeadline = false) {}

    public function retryUntil(): ?DateTimeInterface
    {
        return $this->withDeadline ? now()->addHour() : null;
    }

    public function handle(): void
    {
        if (static::$failuresLeft > 0) {
            static::$failuresLeft--;

            throw new RuntimeException("Flaky failure for {$this->reference}");
        }

        static::$handled++;
    }
}
