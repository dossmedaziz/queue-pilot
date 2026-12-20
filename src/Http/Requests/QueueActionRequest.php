<?php

namespace Dossmedaziz\QueuePilot\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Pause, resume or clear one queue of a configured connection.
 */
class QueueActionRequest extends ManageRequest
{
    public function rules(): array
    {
        return [
            'connection' => ['required', 'string', Rule::in(array_keys((array) config('queue.connections', [])))],
            'queue' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['connection.in' => 'The queue connection is not configured.'];
    }

    public function connectionName(): string
    {
        return (string) $this->validated('connection');
    }

    public function queueName(): string
    {
        return (string) $this->validated('queue');
    }
}
