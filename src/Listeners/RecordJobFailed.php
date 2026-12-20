<?php

namespace Dossmedaziz\QueuePilot\Listeners;

use Dossmedaziz\QueuePilot\Tracking\JobRecorder;
use Illuminate\Queue\Events\JobFailed;

class RecordJobFailed
{
    public function __construct(protected JobRecorder $recorder) {}

    public function handle(JobFailed $event): void
    {
        $this->recorder->failed($event);
    }
}
