<?php

namespace Acme\QueuePilot\Http\Controllers;

use Acme\QueuePilot\Actions\DeleteJob;
use Acme\QueuePilot\Actions\RerunJob;
use Acme\QueuePilot\Actions\RetryJob;
use Acme\QueuePilot\Failed\NativeFailedJobs;
use Acme\QueuePilot\Http\Controllers\Concerns\ListsJobs;
use Acme\QueuePilot\Http\Resources\JobDetailResource;
use Acme\QueuePilot\Http\Resources\JobResource;
use Acme\QueuePilot\JobStatus;
use Acme\QueuePilot\QueuePilot;
use Acme\QueuePilot\Repositories\JobFilters;
use Acme\QueuePilot\Repositories\JobRepository;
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
