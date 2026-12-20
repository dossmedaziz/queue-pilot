<?php

namespace Acme\QueuePilot\Listeners;

use Acme\QueuePilot\Tracking\JobRecorder;
use Illuminate\Queue\Events\JobProcessed;

class RecordJobProcessed
{
    public function __construct(protected JobRecorder $recorder) {}

    public function handle(JobProcessed $event): void
    {
        $this->recorder->processed($event);
    }
}
