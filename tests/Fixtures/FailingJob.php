<?php

namespace Dossmedaziz\QueuePilot\Tests\Fixtures;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class FailingJob implements ShouldQueue
{
    use Queueable;

    public int $backoff = 30;

    public function __construct(public int $tries = 1, public string $message = 'Payment gateway exploded') {}

    public function handle(): void
    {
        throw new RuntimeException($this->message);
    }
}
