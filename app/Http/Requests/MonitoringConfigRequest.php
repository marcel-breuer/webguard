<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MonitoringConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', Rule::in([1])],
            'team_id' => ['sometimes', 'nullable', 'string'],
            'prune' => ['sometimes', 'boolean'],
            'groups' => ['sometimes', 'array'],
            'groups.*.id' => ['nullable', 'string', 'max:64'],
            'groups.*.key' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9_-]{0,63}$/', 'distinct'],
            'groups.*.name' => ['required', 'string', 'max:100'],
            'monitorings' => ['sometimes', 'array'],
            'monitorings.*.key' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9_-]{0,63}$/', 'distinct'],
            'monitorings.*.id' => ['nullable', 'string', 'max:64'],
            'monitorings.*.groups' => ['sometimes', 'array'],
            'monitorings.*.groups.*' => ['required', 'string'],
        ];
    }
}
