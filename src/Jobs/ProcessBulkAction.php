<?php

namespace Dossmedaziz\QueuePilot\Jobs;

use Dossmedaziz\QueuePilot\Actions\BulkAction;
use Dossmedaziz\QueuePilot\Actions\RunBulkAction;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One chunk of a bulk retry/delete, run by a queue worker.
 * QueuePilot does not track its own jobs.
 */
class ProcessBulkAction implements ShouldQueue
{
    use Batchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /**
     * @param  list<string>  $uuids
     */
    public function __construct(
        public BulkAction $action,
        public array $uuids,
    ) {}

    public function handle(RunBulkAction $bulk): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $bulk->process($this->action, $this->uuids);
    }
}
