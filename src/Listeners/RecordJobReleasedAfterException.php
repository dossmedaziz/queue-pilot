<?php

namespace Dossmedaziz\QueuePilot\Listeners;

use Dossmedaziz\QueuePilot\Tracking\JobRecorder;
use Illuminate\Queue\Events\JobReleasedAfterException;

class RecordJobReleasedAfterException
{
    public function __construct(protected JobRecorder $recorder) {}

    public function handle(JobReleasedAfterException $event): void
    {
        $this->recorder->released($event);
    }
}
