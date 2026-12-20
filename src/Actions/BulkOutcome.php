<?php

namespace Dossmedaziz\QueuePilot\Actions;

/**
 * What a bulk action did (or, when queued, what it will work through).
 */
final class BulkOutcome
{
    public function __construct(
        public readonly BulkAction $action,
        public readonly int $selected,
        public readonly int $processed = 0,
        public readonly int $skipped = 0,
        public readonly ?string $batchId = null,
        public readonly bool $queued = false,
    ) {}

    public function message(): string
    {
        $jobs = fn (int $count) => number_format($count).' '.($count === 1 ? 'job' : 'jobs');

        if ($this->selected === 0) {
            return 'No jobs to '.$this->action->value.'.';
        }

        if ($this->queued) {
            $verb = $this->action === BulkAction::Retry ? 'Retrying' : 'Deleting';

            return "{$verb} {$jobs($this->selected)} in the background.";
        }

        $message = "{$this->action->verb()} {$jobs($this->processed)}.";

        if ($this->skipped > 0) {
            $message .= " Skipped {$jobs($this->skipped)} that could not be ".($this->action === BulkAction::Retry ? 'retried' : 'deleted').'.';
        }

        return $message;
    }
}
