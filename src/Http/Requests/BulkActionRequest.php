<?php

namespace Dossmedaziz\QueuePilot\Http\Requests;

use Dossmedaziz\QueuePilot\Actions\BulkAction;
use Dossmedaziz\QueuePilot\Repositories\JobFilters;
use Dossmedaziz\QueuePilot\Repositories\JobRepository;
use Illuminate\Validation\Rule;

/**
 * Retry or delete either the selected jobs ("uuids") or every job matching
 * the list's current filters ("all" + "filters").
 */
class BulkActionRequest extends ManageRequest
{
    public const MAX_SELECTED = 1000;

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(BulkAction::class)],
            'all' => ['sometimes', 'boolean'],
            'uuids' => ['required_unless:all,true', 'array', 'max:'.self::MAX_SELECTED],
            'uuids.*' => ['string', 'max:64'],
            'filters' => ['sometimes', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'uuids.required_unless' => 'Select at least one job.',
            'uuids.max' => 'Select at most :max jobs, or apply the action to all matching jobs.',
        ];
    }

    public function action(): BulkAction
    {
        return BulkAction::from((string) $this->validated('action'));
    }

    public function selectsAll(): bool
    {
        return $this->boolean('all');
    }

    /**
     * The filters the "all matching" selection was made with, narrowed to
     * the statuses the action applies to.
     */
    public function filters(): JobFilters
    {
        /** @var array<string, mixed> $input */
        $input = (array) $this->validated('filters', []);
        $filters = JobFilters::fromArray($input);
        $allowed = $this->action()->statuses();

        $statuses = $filters->statuses === []
            ? $allowed
            : array_values(array_intersect($filters->statuses, $allowed));

        // An impossible status keeps the query empty when nothing is allowed.
        return $filters->with(['statuses' => $statuses === [] ? ['__none__'] : $statuses]);
    }

    /**
     * @return iterable<string>
     */
    public function uuids(JobRepository $jobs): iterable
    {
        if ($this->selectsAll()) {
            return $jobs->uuids($this->filters());
        }

        /** @var list<string> $uuids */
        $uuids = array_values((array) $this->validated('uuids', []));

        return $uuids;
    }
}
