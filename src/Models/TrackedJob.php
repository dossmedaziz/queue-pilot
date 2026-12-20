<?php

namespace Dossmedaziz\QueuePilot\Models;

use Carbon\CarbonInterface;
use Dossmedaziz\QueuePilot\Database\Factories\TrackedJobFactory;
use Dossmedaziz\QueuePilot\JobStatus;
use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $uuid
 * @property string $connection
 * @property string $queue
 * @property string $display_name
 * @property string $job_class
 * @property JobStatus $status
 * @property int $attempts
 * @property int|null $max_tries
 * @property string|null $payload
 * @property array<array-key, string>|null $tags
 * @property string|null $exception_class
 * @property string|null $exception_message
 * @property string|null $exception_trace
 * @property CarbonInterface|null $queued_at
 * @property CarbonInterface|null $available_at
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $failed_at
 * @property int|null $runtime_ms
 * @property int|null $memory_peak
 * @property string|null $worker_host
 * @property int|null $worker_pid
 * @property string|null $retried_from_uuid
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read int|null $wait_ms
 */
class TrackedJob extends Model
{
    /** @use HasFactory<TrackedJobFactory> */
    use HasFactory;

    /**
     * Timestamps are stored with millisecond precision.
     */
    public const DATE_FORMAT = 'Y-m-d H:i:s.v';

    protected $table = 'queue_pilot_jobs';

    protected $guarded = ['id'];

    protected $dateFormat = self::DATE_FORMAT;

    protected function casts(): array
    {
        return [
            'status' => JobStatus::class,
            'tags' => 'array',
            'attempts' => 'integer',
            'max_tries' => 'integer',
            'runtime_ms' => 'integer',
            'memory_peak' => 'integer',
            'worker_pid' => 'integer',
            'queued_at' => 'datetime',
            'available_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function getConnectionName(): ?string
    {
        return QueuePilot::connection() ?? parent::getConnectionName();
    }

    /**
     * The job this one is a retry of.
     *
     * @return BelongsTo<TrackedJob, $this>
     */
    public function retriedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retried_from_uuid', 'uuid');
    }

    /**
     * Retries spawned from this job.
     *
     * @return HasMany<TrackedJob, $this>
     */
    public function retries(): HasMany
    {
        return $this->hasMany(self::class, 'retried_from_uuid', 'uuid');
    }

    /**
     * Milliseconds between the job becoming available and a worker picking it up.
     *
     * @return Attribute<int<0, max>|null, never>
     */
    protected function waitMs(): Attribute
    {
        return Attribute::get(function (): ?int {
            $from = $this->available_at ?? $this->queued_at;

            if ($from === null || $this->started_at === null) {
                return null;
            }

            return max(0, (int) round($from->diffInMilliseconds($this->started_at)));
        });
    }

    /**
     * @param  Builder<TrackedJob>  $query
     * @param  JobStatus|string|array<JobStatus|string>  $status
     */
    public function scopeStatus(Builder $query, JobStatus|string|array $status): void
    {
        $values = array_map(
            fn (JobStatus|string $s) => $s instanceof JobStatus ? $s->value : $s,
            is_array($status) ? $status : [$status],
        );

        $query->whereIn('status', $values);
    }

    public function hasStoredPayload(): bool
    {
        if ($this->payload === null) {
            return false;
        }

        json_decode($this->payload);

        return json_last_error() === JSON_ERROR_NONE;
    }

    protected static function newFactory(): TrackedJobFactory
    {
        return TrackedJobFactory::new();
    }
}
