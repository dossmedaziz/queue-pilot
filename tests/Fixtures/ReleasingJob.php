<?php

namespace Dossmedaziz\QueuePilot\Tests\Fixtures;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReleasingJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function handle(): void
    {
        $this->release(60);
    }
}
