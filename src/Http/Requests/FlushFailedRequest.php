<?php

namespace Dossmedaziz\QueuePilot\Http\Requests;

class FlushFailedRequest extends ManageRequest
{
    public function rules(): array
    {
        return [
            'hours' => ['nullable', 'integer', 'min:1', 'max:87600'],
        ];
    }

    public function hours(): ?int
    {
        $hours = $this->validated('hours');

        return $hours === null ? null : (int) $hours;
    }
}
