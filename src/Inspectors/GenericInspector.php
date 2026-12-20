<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

use Illuminate\Contracts\Queue\Queue;
use Throwable;

/**
 * Size-only inspection through Queue::size() (SQS, Beanstalkd, custom drivers).
 */
class GenericInspector extends NullInspector
{
    public function __construct(protected Queue $queue) {}

    public function capabilities(): array
    {
        return ['size' => true] + parent::capabilities();
    }

    public function size(string $queue): QueueSize
    {
        try {
            return new QueueSize(pending: (int) $this->queue->size($queue));
        } catch (Throwable $e) {
            return QueueSize::unavailable($e->getMessage());
        }
    }
}
