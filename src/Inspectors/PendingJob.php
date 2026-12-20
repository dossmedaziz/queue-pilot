<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

use Dossmedaziz\QueuePilot\Tracking\JobPayload;
use Illuminate\Support\Carbon;
use JsonSerializable;

/**
 * A job still sitting in the queue backend, as read by an inspector.
 */
final class PendingJob implements JsonSerializable
{
    public function __construct(
        public readonly ?string $uuid,
        public readonly string $displayName,
        public readonly string $jobClass,
        public readonly int $attempts,
        public readonly ?Carbon $availableAt = null,
        public readonly ?Carbon $queuedAt = null,
        public readonly bool $reserved = false,
    ) {}

    public static function fromPayload(string $raw, ?Carbon $availableAt = null, ?Carbon $queuedAt = null, ?int $attempts = null, bool $reserved = false): ?self
    {
        $payload = JobPayload::fromJson($raw);

        if ($payload === null) {
            return null;
        }

        return new self(
            uuid: $payload->uuid(),
            displayName: $payload->displayName(),
            jobClass: $payload->jobClass(),
            attempts: $attempts ?? (int) ($payload->data['attempts'] ?? 0),
            availableAt: $availableAt,
            queuedAt: $queuedAt ?? $payload->createdAt(),
            reserved: $reserved,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'uuid' => $this->uuid,
            'display_name' => $this->displayName,
            'job_class' => $this->jobClass,
            'attempts' => $this->attempts,
            'available_at' => $this->availableAt?->toIso8601String(),
            'queued_at' => $this->queuedAt?->toIso8601String(),
            'reserved' => $this->reserved,
        ];
    }
}
