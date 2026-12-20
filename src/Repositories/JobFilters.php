<?php

namespace Dossmedaziz\QueuePilot\Repositories;

use Carbon\CarbonInterface;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Immutable set of filters, sorting and page size for job listings.
 *
 * Built from a query string (UI) or command options (CLI) so both share the
 * exact same filtering semantics.
 */
final class JobFilters
{
    public const SORTABLE = [
        'queued_at' => 'queued_at',
        'runtime' => 'runtime_ms',
        'attempts' => 'attempts',
        'status' => 'status',
        'finished_at' => 'finished_at',
    ];

    public const DATE_FIELDS = ['queued_at', 'finished_at'];

    public const PER_PAGE = [25, 50, 100];

    /**
     * @param  list<string>  $statuses
     * @param  list<string>  $queues
     */
    public function __construct(
        public readonly array $statuses = [],
        public readonly array $queues = [],
        public readonly ?string $connection = null,
        public readonly ?string $jobClass = null,
        public readonly ?string $search = null,
        public readonly ?string $tag = null,
        public readonly ?string $exception = null,
        public readonly string $dateField = 'queued_at',
        public readonly ?CarbonInterface $from = null,
        public readonly ?CarbonInterface $to = null,
        public readonly ?int $runtimeGt = null,
        public readonly ?string $sort = null,
        public readonly string $direction = 'desc',
        public readonly int $perPage = 25,
    ) {}

    /**
     * Build filters from untrusted input (a query string), ignoring invalid values.
     *
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        $defaultPerPage = (int) config('queue-pilot.per_page', 25);
        $perPage = (int) ($input['per_page'] ?? $defaultPerPage);

        $sort = self::string($input['sort'] ?? null);
        $dateField = self::string($input['date_field'] ?? null);
        $runtime = $input['runtime_gt'] ?? null;

        return new self(
            statuses: array_values(array_intersect(self::list($input['status'] ?? []), JobStatus::values())),
            queues: self::list($input['queue'] ?? []),
            connection: self::string($input['connection'] ?? null),
            jobClass: self::string($input['job_class'] ?? null),
            search: self::string($input['search'] ?? null),
            tag: self::string($input['tag'] ?? null),
            exception: self::string($input['exception'] ?? null),
            dateField: in_array($dateField, self::DATE_FIELDS, true) ? $dateField : 'queued_at',
            from: self::date($input['from'] ?? null, endOfDay: false),
            to: self::date($input['to'] ?? null, endOfDay: true),
            runtimeGt: is_numeric($runtime) && (int) $runtime >= 0 ? (int) $runtime : null,
            sort: $sort !== null && array_key_exists($sort, self::SORTABLE) ? $sort : null,
            direction: strtolower((string) ($input['direction'] ?? '')) === 'asc' ? 'asc' : 'desc',
            perPage: in_array($perPage, self::PER_PAGE, true) ? $perPage : (in_array($defaultPerPage, self::PER_PAGE, true) ? $defaultPerPage : 25),
        );
    }

    /**
     * A copy with some properties replaced.
     *
     * @param  array<string, mixed>  $changes
     */
    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }

    /**
     * The filters as a query-string array (only non-default values), so the
     * UI can reflect them in the URL.
     *
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        return array_filter([
            'status' => $this->statuses ?: null,
            'queue' => $this->queues ?: null,
            'connection' => $this->connection,
            'job_class' => $this->jobClass,
            'search' => $this->search,
            'tag' => $this->tag,
            'exception' => $this->exception,
            'date_field' => ($this->from || $this->to) && $this->dateField !== 'queued_at' ? $this->dateField : null,
            'from' => $this->from?->toIso8601String(),
            'to' => $this->to?->toIso8601String(),
            'runtime_gt' => $this->runtimeGt,
            'sort' => $this->sort,
            'direction' => $this->sort !== null ? $this->direction : null,
            'per_page' => $this->perPage !== (int) config('queue-pilot.per_page', 25) ? $this->perPage : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * The complete filter state (defaults included) for the UI.
     *
     * @return array{status: list<string>, queue: list<string>, connection: string|null, job_class: string|null, search: string|null, tag: string|null, exception: string|null, date_field: string, from: string|null, to: string|null, runtime_gt: int|null, sort: string|null, direction: string, per_page: int}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->statuses,
            'queue' => $this->queues,
            'connection' => $this->connection,
            'job_class' => $this->jobClass,
            'search' => $this->search,
            'tag' => $this->tag,
            'exception' => $this->exception,
            'date_field' => $this->dateField,
            'from' => $this->from?->toIso8601String(),
            'to' => $this->to?->toIso8601String(),
            'runtime_gt' => $this->runtimeGt,
            'sort' => $this->sort,
            'direction' => $this->direction,
            'per_page' => $this->perPage,
        ];
    }

    /**
     * Whether any narrowing filter (not sorting/paging) is active.
     */
    public function isFiltered(): bool
    {
        return $this->statuses !== [] || $this->queues !== [] || $this->connection !== null
            || $this->jobClass !== null || $this->search !== null || $this->tag !== null || $this->exception !== null
            || $this->from !== null || $this->to !== null || $this->runtimeGt !== null;
    }

    /**
     * @return list<string>
     */
    private static function list(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($item) => is_scalar($item) ? trim((string) $item) : '', $value),
            fn (string $item) => $item !== '',
        )));
    }

    private static function string(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function date(mixed $value, bool $endOfDay): ?CarbonInterface
    {
        $value = self::string($value);

        if ($value === null) {
            return null;
        }

        // Dates without an offset are in the dashboard's display timezone
        // (what the user sees); queries need the app timezone, which is how
        // the timestamps are stored.
        try {
            $date = Date::parse($value, QueuePilot::timezone());
        } catch (Throwable) {
            return null;
        }

        // A bare date ("2026-12-15") covers the whole day.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $date = $endOfDay ? $date->endOfDay() : $date->startOfDay();
        }

        return $date->setTimezone((string) config('app.timezone', 'UTC'));
    }
}
