<?php

namespace Dossmedaziz\QueuePilot;

enum JobStatus: string
{
    case Queued = 'queued';
    case Delayed = 'delayed';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Released = 'released';

    /**
     * Statuses where the job is still waiting to be (re)picked by a worker.
     *
     * @return list<self>
     */
    public static function pending(): array
    {
        return [self::Queued, self::Delayed, self::Released];
    }

    public function isFinal(): bool
    {
        return $this === self::Completed || $this === self::Failed;
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
