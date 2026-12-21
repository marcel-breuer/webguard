<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MonitoringType;
use App\Models\Monitoring;
use Illuminate\Validation\Rule;

class InternalUiMonitoringRequest extends MonitoringRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tag_ids' => ['sometimes', 'array', 'max:20'],
            'tag_ids.*' => ['required', 'string', 'ulid', Rule::exists('monitoring_tags', 'id')->where(function ($query): void {
                $teamId = $this->input('team_id') ?? ($this->route('monitoring') instanceof Monitoring ? $this->route('monitoring')->team_id : null);
                $teamId === null ? $query->where('user_id', $this->user()?->id)->whereNull('team_id') : $query->where('team_id', $teamId);
            })],
            'incident_repeat_interval_minutes' => ['nullable', 'integer', 'between:0,10080'],
            'escalation_policy_id' => [
                'nullable',
                'string',
                Rule::exists('escalation_policies', 'id')->where(function ($query): void {
                    $monitoring = $this->route('monitoring');
                    $teamId = $this->input('team_id')
                        ?? ($monitoring instanceof Monitoring ? $monitoring->team_id : null);

                    if ($teamId === null) {
                        $query->whereRaw('1 = 0');

                        return;
                    }

                    $query->where('team_id', $teamId);
                }),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (in_array($this->input('type'), [MonitoringType::HTTP->value, MonitoringType::KEYWORD->value], true)
            && $this->input('http_headers') === null) {
            $this->merge(['http_headers' => []]);
        }
    }
}
