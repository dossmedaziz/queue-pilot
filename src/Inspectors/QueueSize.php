<?php

namespace Dossmedaziz\QueuePilot\Inspectors;

use JsonSerializable;

/**
 * Live size of a queue. Null values mean "not supported by this driver".
 */
final class QueueSize implements JsonSerializable
{
    public function __construct(
        public readonly ?int $pending = null,
        public readonly ?int $delayed = null,
        public readonly ?int $reserved = null,
        public readonly ?string $error = null,
    ) {}

    public static function unavailable(string $error): self
    {
        return new self(error: $error);
    }

    public function total(): ?int
    {
        if ($this->pending === null && $this->delayed === null && $this->reserved === null) {
            return null;
        }

        return (int) $this->pending + (int) $this->delayed + (int) $this->reserved;
    }

    /**
     * @return array{pending: int|null, delayed: int|null, reserved: int|null, total: int|null, error: string|null}
     */
    public function toArray(): array
    {
        return [
            'pending' => $this->pending,
            'delayed' => $this->delayed,
            'reserved' => $this->reserved,
            'total' => $this->total(),
            'error' => $this->error,
        ];
    }

    /**
     * @return array{pending: int|null, delayed: int|null, reserved: int|null, total: int|null, error: string|null}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
