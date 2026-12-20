<?php

namespace Dossmedaziz\QueuePilot\Listeners;

use Dossmedaziz\QueuePilot\Tracking\JobRecorder;
use Illuminate\Queue\Events\JobProcessed;

class RecordJobProcessed
{
    public function __construct(protected JobRecorder $recorder) {}

    public function handle(JobProcessed $event): void
    {
        $this->recorder->processed($event);
    }
}
