<?php

namespace Dossmedaziz\QueuePilot\Actions;

use Dossmedaziz\QueuePilot\JobStatus;

enum BulkAction: string
{
    case Retry = 'retry';
    case Delete = 'delete';

    /**
     * Statuses the action applies to; other selected jobs are skipped.
     *
     * @return list<string>
     */
    public function statuses(): array
    {
        return match ($this) {
            self::Retry => [JobStatus::Failed->value],
            self::Delete => [JobStatus::Completed->value, JobStatus::Failed->value],
        };
    }

    public function verb(): string
    {
        return match ($this) {
            self::Retry => 'Retried',
            self::Delete => 'Deleted',
        };
    }
}
