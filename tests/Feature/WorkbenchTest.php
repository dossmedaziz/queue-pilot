<?php

use Illuminate\Support\Facades\Queue;
use Workbench\App\Jobs\ChargeInvoice;
use Workbench\App\Jobs\GenerateReport;
use Workbench\App\Jobs\ProcessOrder;
use Workbench\App\Jobs\SendReminderEmail;

it('dispatches the four demo jobs on two queues', function () {
    Queue::fake();

    $this->artisan('demo:dispatch', ['--count' => 1])->assertSuccessful();

    Queue::assertPushedOn('high', ProcessOrder::class);
    Queue::assertPushedOn('high', ChargeInvoice::class);
    Queue::assertPushedOn('default', GenerateReport::class);
    Queue::assertPushedOn('default', SendReminderEmail::class, fn ($job) => $job->delay !== null);
});
