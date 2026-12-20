<?php

namespace Dossmedaziz\QueuePilot\Tests\Fixtures;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use LogicException;

class SelfFailingJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $this->fail(new LogicException('Gave up on purpose'));
    }
}
