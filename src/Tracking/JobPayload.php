<?php

namespace Dossmedaziz\QueuePilot\Tracking;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * Read-only view over a decoded Laravel queue payload.
 */
final class JobPayload
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly array $data,
        public readonly string $raw,
    ) {}

    public static function fromJson(?string $raw): ?self
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $data = json_decode($raw, true);

        return is_array($data) ? new self($data, $raw) : null;
    }

    public function uuid(): ?string
    {
        $uuid = $this->data['uuid'] ?? null;

        return is_string($uuid) && $uuid !== '' ? $uuid : null;
    }

    /**
     * The class of the queued command (falls back to the raw handler class).
     */
    public function jobClass(): string
    {
        $command = $this->data['data']['commandName'] ?? null;

        if (is_string($command) && $command !== '') {
            return $command;
        }

        $job = $this->data['job'] ?? null;

        if (is_string($job) && $job !== '') {
            return explode('@', $job)[0];
        }

        return $this->displayName();
    }

    public function displayName(): string
    {
        $name = $this->data['displayName'] ?? null;

        return is_string($name) && $name !== '' ? $name : 'Unknown';
    }

    public function maxTries(): ?int
    {
        $tries = $this->data['maxTries'] ?? null;

        return is_numeric($tries) ? (int) $tries : null;
    }

    /**
     * Tags stored in the payload (e.g. by Horizon), if any.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        $tags = $this->data['tags'] ?? [];

        return is_array($tags) ? array_values(array_filter(array_map(
            fn ($tag) => is_scalar($tag) ? (string) $tag : null,
            $tags,
        ), fn ($tag) => $tag !== null && $tag !== '')) : [];
    }

    /**
     * When the job was created (Laravel adds "createdAt" on recent versions).
     */
    public function createdAt(): ?CarbonInterface
    {
        $createdAt = $this->data['createdAt'] ?? null;

        return is_numeric($createdAt) ? Date::createFromTimestamp((int) $createdAt, date_default_timezone_get()) : null;
    }
}
