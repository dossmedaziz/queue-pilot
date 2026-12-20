<?php

namespace Dossmedaziz\QueuePilot\Http\Controllers;

use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\Http\Controllers\Concerns\ListsJobs;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Repositories\JobFilters;
use Dossmedaziz\QueuePilot\Repositories\JobRepository;
use Dossmedaziz\QueuePilot\Repositories\StatsRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FailedJobsController
{
    use ListsJobs;

    public function __invoke(Request $request, JobRepository $jobs, StatsRepository $stats, NativeFailedJobs $native): Response
    {
        // Failures recorded before QueuePilot was installed live only in failed_jobs.
        $native->syncThrottled();

        $filters = JobFilters::fromArray($request->query())->with(['statuses' => [JobStatus::Failed->value]]);

        return Inertia::render('Failed/Index', [
            ...$this->listProps($filters, $jobs),
            'groups' => Inertia::defer(fn () => $stats->failureGroups($filters->with(['exception' => null])), 'groups'),
        ]);
    }
}
