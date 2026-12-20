<?php

namespace Dossmedaziz\QueuePilot\Http\Controllers;

use Dossmedaziz\QueuePilot\Actions\FlushFailedJobs;
use Dossmedaziz\QueuePilot\Http\Requests\FlushFailedRequest;
use Dossmedaziz\QueuePilot\QueuePilot;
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
