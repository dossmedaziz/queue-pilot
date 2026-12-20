<?php

namespace Dossmedaziz\QueuePilot\Http\Requests;

use Dossmedaziz\QueuePilot\QueuePilot;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for every mutating dashboard request: allowed only to users who
 * pass QueuePilot::canManage() (the "manageQueuePilot" gate).
 */
class ManageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return QueuePilot::canManage($this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
