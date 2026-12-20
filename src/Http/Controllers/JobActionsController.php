<?php

namespace Dossmedaziz\QueuePilot\Http\Controllers;

use Dossmedaziz\QueuePilot\Actions\ActionException;
use Dossmedaziz\QueuePilot\Actions\DeleteJob;
use Dossmedaziz\QueuePilot\Actions\RerunJob;
use Dossmedaziz\QueuePilot\Actions\RetryJob;
use Dossmedaziz\QueuePilot\Actions\RunBulkAction;
use Dossmedaziz\QueuePilot\Http\Requests\BulkActionRequest;
use Dossmedaziz\QueuePilot\Http\Requests\JobActionRequest;
use Dossmedaziz\QueuePilot\Http\Requests\ManageRequest;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Dossmedaziz\QueuePilot\QueuePilot;
use Dossmedaziz\QueuePilot\Repositories\JobRepository;
use Illuminate\Http\RedirectResponse;

class JobActionsController
{
    public function retry(JobActionRequest $request, string $uuid, JobRepository $jobs, RetryJob $retry): RedirectResponse
    {
        $job = $this->findOrFail($jobs, $uuid);

        try {
            $copy = $retry->handle($job, $request->targetQueue());
        } catch (ActionException $e) {
            return $this->refused($e);
        }

        QueuePilot::flash($copy->uuid === $job->uuid ? 'The job was pushed back onto the queue.' : 'The job was pushed back onto the queue as a new copy.');

        return redirect()->route(QueuePilot::ROUTE_PREFIX.'jobs.show', ['uuid' => $copy->uuid]);
    }

    public function rerun(JobActionRequest $request, string $uuid, JobRepository $jobs, RerunJob $rerun): RedirectResponse
    {
        $job = $this->findOrFail($jobs, $uuid);

        try {
            $copy = $rerun->handle($job, $request->targetQueue());
        } catch (ActionException $e) {
            return $this->refused($e);
        }

        QueuePilot::flash('The job was dispatched again as a new copy.');

        return redirect()->route(QueuePilot::ROUTE_PREFIX.'jobs.show', ['uuid' => $copy->uuid]);
    }

    public function destroy(ManageRequest $request, string $uuid, JobRepository $jobs, DeleteJob $delete): RedirectResponse
    {
        $job = $this->findOrFail($jobs, $uuid);

        try {
            $delete->handle($job);
        } catch (ActionException $e) {
            return $this->refused($e);
        }

        QueuePilot::flash('The job was deleted.');

        return redirect()->route(QueuePilot::ROUTE_PREFIX.($job->status === JobStatus::Failed ? 'failed.index' : 'jobs.index'));
    }

    public function bulk(BulkActionRequest $request, JobRepository $jobs, RunBulkAction $bulk): RedirectResponse
    {
        $outcome = $bulk->handle($request->action(), $request->uuids($jobs), array_filter([
            'all_matching' => $request->selectsAll() ?: null,
            'filters' => $request->selectsAll() ? $request->filters()->toQuery() : null,
        ]));

        QueuePilot::flash($outcome->message(), match (true) {
            $outcome->queued => 'info',
            $outcome->selected > 0 && $outcome->processed === 0 => 'error',
            default => 'success',
        });

        return back();
    }

    protected function findOrFail(JobRepository $jobs, string $uuid): TrackedJob
    {
        $job = $jobs->find($uuid);

        abort_if($job === null, 404);

        return $job;
    }

    protected function refused(ActionException $e): RedirectResponse
    {
        QueuePilot::flash($e->getMessage(), 'error');

        return back();
    }
}
