<?php

namespace Dossmedaziz\QueuePilot\Support;

use Dossmedaziz\QueuePilot\Models\TrackedJob;

/**
 * Prepares a stored payload for display: decoded, with the serialized job
 * command expanded into a tree, and sensitive keys masked.
 */
class PayloadPresenter
{
    public function __construct(protected PayloadMasker $masker) {}

    /**
     * @return array{state: 'stored'|'truncated'|'disabled'|'missing', data: mixed, raw: string|null}
     */
    public function present(TrackedJob $job): array
    {
        if ($job->payload === null) {
            return [
                'state' => config('queue-pilot.store_payload', true) ? 'missing' : 'disabled',
                'data' => null,
                'raw' => null,
            ];
        }

        $decoded = json_decode($job->payload, true);

        if (! is_array($decoded)) {
            // Truncated payloads are not valid JSON: mask what we can in the text.
            return ['state' => 'truncated', 'data' => null, 'raw' => $this->maskText($job->payload)];
        }

        $command = $decoded['data']['command'] ?? null;

        if (is_string($command)) {
            $decoded['data']['command'] = $this->expandCommand($command);
        }

        return ['state' => 'stored', 'data' => $this->masker->mask($decoded), 'raw' => null];
    }

    protected function expandCommand(string $command): mixed
    {
        if (preg_match('/^[OaC]:\d+:/', $command) === 1) {
            $parsed = SerializedParser::parse($command);

            return $parsed ?? $this->masker->maskSerialized($command);
        }

        // ShouldBeEncrypted jobs store an encrypted command.
        return '[encrypted]';
    }

    protected function maskText(string $text): string
    {
        $text = $this->masker->maskSerialized($text);

        return (string) preg_replace_callback(
            '/"([^"\\\\]+)"\s*:\s*"(?:[^"\\\\]|\\\\.)*"/',
            fn (array $m) => $this->masker->isSensitive($m[1]) ? '"'.$m[1].'":"'.PayloadMasker::MASK.'"' : $m[0],
            $text,
        );
    }
}
