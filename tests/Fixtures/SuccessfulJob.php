<?php

namespace Dossmedaziz\QueuePilot\Tests\Fixtures;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SuccessfulJob implements ShouldQueue
{
    use Queueable;

    public static int $handled = 0;

    public function __construct(public string $data = 'hello') {}

    public function handle(): void
    {
        static::$handled++;
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['customer:42', 'vip'];
    }
}
