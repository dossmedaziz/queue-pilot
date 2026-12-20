<?php

namespace Dossmedaziz\QueuePilot\Http\Requests;

/**
 * Retry / re-run a single job, optionally onto another queue.
 */
class JobActionRequest extends ManageRequest
{
    public function rules(): array
    {
        return [
            'queue' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function targetQueue(): ?string
    {
        $queue = $this->validated('queue');

        return is_string($queue) && trim($queue) !== '' ? trim($queue) : null;
    }
}
