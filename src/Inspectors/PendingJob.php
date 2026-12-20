<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

use Carbon\CarbonInterface;
use Dossmedaziz\QueuePilot\Tracking\JobPayload;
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
        public readonly ?CarbonInterface $availableAt = null,
        public readonly ?CarbonInterface $queuedAt = null,
        public readonly bool $reserved = false,
    ) {}

    public static function fromPayload(string $raw, ?CarbonInterface $availableAt = null, ?CarbonInterface $queuedAt = null, ?int $attempts = null, bool $reserved = false): ?self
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
