<?php

namespace Workbench\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Demo: a job that always fails after 3 attempts.
 */
class ChargeInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [2, 5];

    public function __construct(public int $invoiceId)
    {
        $this->onQueue('high');
    }

    public function handle(): void
    {
        usleep(100 * 1000);

        throw new RuntimeException("Payment gateway timed out while charging invoice #{$this->invoiceId}.");
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['invoice:'.$this->invoiceId, 'billing'];
    }
}
