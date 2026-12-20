<?php

namespace Workbench\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Demo: a fast job that always succeeds. Carries a fake API key so the
 * dashboard's payload masking can be seen in action.
 */
class ProcessOrder implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string>  $credentials
     */
    public function __construct(
        public int $orderId,
        public array $credentials = ['api_key' => 'sk_test_demo_1234567890'],
    ) {
        $this->onQueue('high');
    }

    public function handle(): void
    {
        usleep(random_int(50, 400) * 1000);
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['order:'.$this->orderId, 'demo'];
    }
}
