<?php

namespace Acme\QueuePilot\Listeners;

use Acme\QueuePilot\Tracking\JobRecorder;
use Illuminate\Queue\Events\JobExceptionOccurred;

class RecordJobExceptionOccurred
{
    public function __construct(protected JobRecorder $recorder) {}

    public function handle(JobExceptionOccurred $event): void
    {
        $this->recorder->exceptionOccurred($event);
    }
}
