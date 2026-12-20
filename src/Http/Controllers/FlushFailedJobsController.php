<?php

namespace Acme\QueuePilot\Http\Controllers;

use Acme\QueuePilot\Actions\FlushFailedJobs;
use Acme\QueuePilot\Http\Requests\FlushFailedRequest;
use Acme\QueuePilot\QueuePilot;
use Illuminate\Http\RedirectResponse;

class FlushFailedJobsController
{
    public function __invoke(FlushFailedRequest $request, FlushFailedJobs $flush): RedirectResponse
    {
        $deleted = $flush->handle($request->hours());

        QueuePilot::flash('Deleted '.number_format($deleted).' failed '.($deleted === 1 ? 'job' : 'jobs').'.');

        return redirect()->route(QueuePilot::ROUTE_PREFIX.'failed.index');
    }
}
