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
            'default_escalation_policy_id' => ['sometimes', 'nullable', 'string'],
            'default_escalation_policy_key' => ['sometimes', 'nullable', 'string'],
            'prune' => ['sometimes', 'boolean'],
            'groups' => ['sometimes', 'array'],
            'groups.*.id' => ['nullable', 'string', 'max:64'],
            'groups.*.key' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9_-]{0,63}$/', 'distinct'],
            'groups.*.name' => ['required', 'string', 'max:100'],
            'monitorings' => ['sometimes', 'array'],
            'monitorings.*.key' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9_-]{0,63}$/', 'distinct'],
            'monitorings.*.id' => ['nullable', 'string', 'max:64'],
            'monitorings.*.escalation_policy_id' => ['sometimes', 'nullable', 'string'],
            'monitorings.*.escalation_policy_key' => ['sometimes', 'nullable', 'string'],
            'monitorings.*.groups' => ['sometimes', 'array'],
            'monitorings.*.groups.*' => ['required', 'string'],
            'policies' => ['sometimes', 'array'],
            'policies.*.id' => ['nullable', 'string', 'max:64'],
            'policies.*.key' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9_-]{0,63}$/', 'distinct'],
            'policies.*.name' => ['required', 'string', 'max:120'],
            'policies.*.repeat_count' => ['required', 'integer', 'between:0,100'],
            'policies.*.steps' => ['required', 'array', 'min:1', 'max:20'],
            'policies.*.steps.*.delay_minutes' => ['required', 'integer', 'between:0,10080'],
            'policies.*.steps.*.target_type' => ['required', Rule::in(['on_call', 'user', 'team_admins', 'team_channel'])],
            'policies.*.steps.*.target_user_id' => ['nullable', 'string'],
            'policies.*.steps.*.target_schedule_id' => ['nullable', 'string'],
            'policies.*.steps.*.channel' => ['nullable', 'string'],
        ];
    }
}
