<?php

namespace Dossmedaziz\QueuePilot\Listeners;

use Dossmedaziz\QueuePilot\Tracking\JobRecorder;
use Illuminate\Queue\Events\JobQueued;

class RecordJobQueued
{
    public function __construct(protected JobRecorder $recorder) {}

    public function handle(JobQueued $event): void
    {
        $this->recorder->queued($event);
    }
}
