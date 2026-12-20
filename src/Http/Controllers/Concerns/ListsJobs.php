<?php

namespace Dossmedaziz\QueuePilot\Http\Controllers\Concerns;

use Dossmedaziz\QueuePilot\Http\Resources\JobResource;
use Dossmedaziz\QueuePilot\Http\Resources\Paginated;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\Repositories\JobFilters;
use Dossmedaziz\QueuePilot\Repositories\JobRepository;
use Inertia\Inertia;

/**
 * Props shared by the jobs list and the failed-jobs list.
 */
trait ListsJobs
{
    /**
     * @return array<string, mixed>
     */
    protected function listProps(JobFilters $filters, JobRepository $jobs): array
    {
        return [
            'filters' => $filters->toArray(),
            'jobs' => Inertia::defer(fn () => Paginated::make($jobs->paginate($filters), JobResource::class)),
            'options' => fn () => [
                'statuses' => JobStatus::values(),
                'queues' => $jobs->queues(),
                'connections' => $jobs->connections(),
                'per_page' => JobFilters::PER_PAGE,
                'default_per_page' => JobFilters::fromArray([])->perPage,
                'sortable' => array_keys(JobFilters::SORTABLE),
            ],
        ];
    }
}
