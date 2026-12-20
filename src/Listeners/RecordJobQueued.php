<?php

namespace Acme\QueuePilot\Listeners;

use Acme\QueuePilot\Tracking\JobRecorder;
use Illuminate\Queue\Events\JobQueued;

class RecordJobQueued
{
    public function __construct(protected JobRecorder $recorder) {}

    public function handle(JobQueued $event): void
    {
        $this->recorder->queued($event);
    }
}
