<?php

namespace Dossmedaziz\QueuePilot\Listeners;

use Dossmedaziz\QueuePilot\Tracking\JobRecorder;
use Illuminate\Queue\Events\JobProcessing;

class RecordJobProcessing
{
    public function __construct(protected JobRecorder $recorder) {}

    public function handle(JobProcessing $event): void
    {
        $this->recorder->processing($event);
    }
}
