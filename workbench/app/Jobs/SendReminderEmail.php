<?php

namespace Workbench\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Demo: a job dispatched with a delay; it shows up as "delayed" until due.
 */
class SendReminderEmail implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $email = 'jane@example.test')
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        usleep(50 * 1000);
    }

    public function displayName(): string
    {
        return 'Send reminder email';
    }
}
