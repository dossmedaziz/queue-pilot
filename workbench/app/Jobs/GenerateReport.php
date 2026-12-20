<?php

namespace Workbench\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Demo: a slow job (a few seconds) on the default queue.
 */
class GenerateReport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public function __construct(public string $report = 'monthly-sales', public int $seconds = 4)
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $rows = [];

        for ($i = 0; $i < $this->seconds * 10; $i++) {
            $rows[] = str_repeat('x', 10_000);
            usleep(100 * 1000);
        }

        unset($rows);
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['report:'.$this->report];
    }
}
