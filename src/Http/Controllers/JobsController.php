<?php

namespace Dossmedaziz\QueuePilot\Http\Controllers;

use Dossmedaziz\QueuePilot\Actions\DeleteJob;
use Dossmedaziz\QueuePilot\Actions\RerunJob;
use Dossmedaziz\QueuePilot\Actions\RetryJob;
use Dossmedaziz\QueuePilot\Failed\NativeFailedJobs;
use Dossmedaziz\QueuePilot\Http\Controllers\Concerns\ListsJobs;
use Dossmedaziz\QueuePilot\Http\Resources\JobDetailResource;
use Dossmedaziz\QueuePilot\Http\Resources\JobResource;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\Repositories\JobFilters;
use Dossmedaziz\QueuePilot\Repositories\JobRepository;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class JobsController
{
    use ListsJobs;

    public function index(Request $request, JobRepository $jobs): Response
    {
        $filters = JobFilters::fromArray($request->query());

        return Inertia::render('Jobs/Index', $this->listProps($filters, $jobs));
    }

    public function show(
        Request $request,
        string $uuid,
        JobRepository $jobs,
        NativeFailedJobs $native,
        RetryJob $retry,
        RerunJob $rerun,
        DeleteJob $delete,
    ): Response {
        $job = $jobs->find($uuid);

        abort_if($job === null, 404);

        $nativeRecord = $job->status === JobStatus::Failed && $native->find($job->uuid) !== null;
        $canManage = QueuePilot::canManage($request);

        $retryRefusal = $job->status === JobStatus::Failed ? $retry->refusal($job, $nativeRecord) : null;
        $rerunRefusal = $job->status === JobStatus::Completed ? $rerun->refusal($job) : null;
        $deleteRefusal = $delete->refusal($job);

        return Inertia::render('Jobs/Show', [
            'job' => (new JobDetailResource($job))->resolve($request),
            'retryChain' => array_values(JobResource::collection($jobs->retryChain($job))->resolve($request)),
            'queues' => $jobs->queues(),
            // What the current user can do here; a *_disabled_reason explains
            // an action that applies to this kind of job but is not possible.
            'actions' => [
                'retry' => $canManage && $job->status === JobStatus::Failed && $retryRefusal === null,
                'retry_disabled_reason' => $canManage ? $retryRefusal : null,
                'rerun' => $canManage && $job->status === JobStatus::Completed && $rerunRefusal === null,
                'rerun_disabled_reason' => $canManage ? $rerunRefusal : null,
                'delete' => $canManage && $deleteRefusal === null,
            ],
            'native_failed_record' => $nativeRecord,
            'commands' => array_values(array_filter([
                $job->status === JobStatus::Failed ? 'php artisan queue-pilot:retry '.$job->uuid : null,
                $nativeRecord ? 'php artisan queue:retry '.$job->uuid : null,
            ])),
        ]);
    }
}
