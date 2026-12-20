<?php

namespace Dossmedaziz\QueuePilot\Repositories;

use Dossmedaziz\QueuePilot\Models\TrackedJob;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;

/**
 * All read/query logic over tracked jobs, shared by the dashboard and the CLI.
 */
class JobRepository
{
    /**
     * A query over tracked jobs with the given filters applied (no sorting).
     *
     * @return Builder<TrackedJob>
     */
    public function query(JobFilters $filters): Builder
    {
        $query = TrackedJob::query();

        if ($filters->statuses !== []) {
            $query->whereIn('status', $filters->statuses);
        }

        if ($filters->queues !== []) {
            $query->whereIn('queue', $filters->queues);
        }

        if ($filters->connection !== null) {
            $query->where('connection', $filters->connection);
        }

        if ($filters->jobClass !== null) {
            $query->where(fn (Builder $q) => $q
                ->where('job_class', $filters->jobClass)
                ->orWhere('display_name', $filters->jobClass));
        }

        if ($filters->search !== null) {
            $term = $this->contains($filters->search);

            // uuid is a UUID column on PostgreSQL: compare only real UUIDs.
            $query->where(fn (Builder $q) => $q
                ->when(Str::isUuid($filters->search), fn (Builder $q) => $q->where('uuid', $filters->search))
                ->orWhereLike('job_class', $term)
                ->orWhereLike('display_name', $term)
                ->orWhereLike('exception_message', $term)
                ->orWhereLike('tags', $term));
        }

        if ($filters->tag !== null) {
            $query->whereJsonContains('tags', $filters->tag);
        }

        if ($filters->exception !== null) {
            $query->where('exception_message', $filters->exception);
        }

        if ($filters->from !== null) {
            $query->where($filters->dateField, '>=', $filters->from->format(TrackedJob::DATE_FORMAT));
        }

        if ($filters->to !== null) {
            $query->where($filters->dateField, '<=', $filters->to->format(TrackedJob::DATE_FORMAT));
        }

        if ($filters->runtimeGt !== null) {
            $query->where('runtime_ms', '>', $filters->runtimeGt);
        }

        return $query;
    }

    /**
     * Filtered and sorted query.
     *
     * @return Builder<TrackedJob>
     */
    public function sorted(JobFilters $filters): Builder
    {
        $query = $this->query($filters);

        if ($filters->sort !== null) {
            $query->orderBy(JobFilters::SORTABLE[$filters->sort], $filters->direction);
        }

        // Newest first by default, and a stable tie-breaker for any sort.
        return $query->orderBy('id', $filters->sort !== null ? $filters->direction : 'desc');
    }

    /**
     * @return LengthAwarePaginator<int, TrackedJob>
     */
    public function paginate(JobFilters $filters): LengthAwarePaginator
    {
        return $this->sorted($filters)
            ->select($this->listColumns())
            ->withExists('retries as retried')
            ->paginate($filters->perPage)
            ->withQueryString();
    }

    public function count(JobFilters $filters): int
    {
        return $this->query($filters)->count();
    }

    /**
     * Lazily iterate UUIDs matching the filters (used by bulk actions).
     *
     * @return LazyCollection<int, string>
     */
    public function uuids(JobFilters $filters, int $chunkSize = 500): LazyCollection
    {
        return $this->query($filters)
            ->select(['id', 'uuid'])
            ->lazyById($chunkSize)
            ->map(fn (TrackedJob $job) => $job->uuid);
    }

    public function find(string $uuid): ?TrackedJob
    {
        return Str::isUuid($uuid) ? TrackedJob::query()->where('uuid', $uuid)->first() : null;
    }

    /**
     * The full retry chain the job belongs to, oldest first: the original
     * job, its retries, their retries, and so on.
     *
     * @return Collection<int, TrackedJob>
     */
    public function retryChain(TrackedJob $job, int $limit = 50): Collection
    {
        // Walk up to the original job.
        $root = $job;
        $seen = [$root->uuid => true];

        while ($root->retried_from_uuid !== null && count($seen) < $limit) {
            $parent = $this->find($root->retried_from_uuid);

            if ($parent === null || isset($seen[$parent->uuid])) {
                break;
            }

            $seen[$parent->uuid] = true;
            $root = $parent;
        }

        // Walk down breadth-first, one query per generation.
        $chain = collect([$root]);
        $frontier = [$root->uuid];
        $visited = [$root->uuid => true];

        while ($frontier !== [] && $chain->count() < $limit) {
            $children = TrackedJob::query()
                ->whereIn('retried_from_uuid', $frontier)
                ->orderBy('id')
                ->limit($limit - $chain->count())
                ->get()
                ->reject(fn (TrackedJob $child) => isset($visited[$child->uuid]));

            $frontier = [];

            foreach ($children as $child) {
                $visited[$child->uuid] = true;
                $frontier[] = $child->uuid;
                $chain->push($child);
            }
        }

        return $chain->values();
    }

    /**
     * @return list<string>
     */
    public function queues(): array
    {
        return $this->distinct('queue');
    }

    /**
     * @return list<string>
     */
    public function connections(): array
    {
        return $this->distinct('connection');
    }

    /**
     * Distinct job classes, optionally narrowed by a search term.
     *
     * @return list<string>
     */
    public function jobClasses(?string $search = null, int $limit = 50): array
    {
        return array_values(TrackedJob::query()
            ->when($search !== null && $search !== '', fn (Builder $q) => $q->whereLike('job_class', $this->contains((string) $search)))
            ->distinct()
            ->orderBy('job_class')
            ->limit($limit)
            ->pluck('job_class')
            ->all());
    }

    /**
     * Columns needed by list views (heavy text columns are left out).
     *
     * @return list<string>
     */
    public function listColumns(): array
    {
        return [
            'id', 'uuid', 'connection', 'queue', 'display_name', 'job_class', 'status',
            'attempts', 'max_tries', 'tags', 'exception_class', 'exception_message',
            'queued_at', 'available_at', 'started_at', 'finished_at', 'failed_at',
            'runtime_ms', 'memory_peak', 'worker_host', 'retried_from_uuid',
            'created_at', 'updated_at',
        ];
    }

    /**
     * A LIKE pattern matching values that contain $term.
     *
     * MySQL and PostgreSQL treat "\\" as the LIKE escape character, which would
     * break searches for namespaced class names, so it is escaped there.
     */
    protected function contains(string $term): string
    {
        $driver = (new TrackedJob)->getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            $term = str_replace('\\', '\\\\', $term);
        }

        return '%'.$term.'%';
    }

    /**
     * @return list<string>
     */
    protected function distinct(string $column): array
    {
        return array_values(TrackedJob::query()
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->all());
    }
}
