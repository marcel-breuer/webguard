<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MaintenanceWindowRecurrence;
use App\Models\Monitoring;
use App\Models\User;
use App\Support\DemoSandboxPolicy;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaintenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && (! $user->isDemo() || app(DemoSandboxPolicy::class)->allows($user, $this->route()?->getName()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $demoStringLengths = $this->user()?->isDemo() ? [
            'mode' => 'max:20',
            'scope' => 'max:20',
            'monitoring_id' => 'max:26',
            'monitoring_group_id' => 'max:26',
            'maintenance_from' => 'max:100',
            'maintenance_until' => 'max:100',
            'recurring_starts_at' => 'max:100',
            'recurrence' => 'max:30',
            'recurring_repeat_until' => 'max:100',
            'recurring_timezone' => 'max:64',
        ] : [];
        $demoLengthRule = fn (string $field): array => isset($demoStringLengths[$field]) ? [$demoStringLengths[$field]] : [];

        return [
            'mode' => ['required', 'string', ...$demoLengthRule('mode'), Rule::in(['one_off', 'recurring'])],
            'scope' => ['required', 'string', ...$demoLengthRule('scope'), Rule::in(['monitoring', 'group'])],
            'monitoring_id' => [
                'nullable',
                'required_if:scope,monitoring',
                'string', ...$demoLengthRule('monitoring_id'),
            ],
            'monitoring_group_id' => [
                'nullable',
                'required_if:scope,group',
                'string', ...$demoLengthRule('monitoring_group_id'),
                Rule::exists('monitoring_groups', 'id')->where('user_id', $this->user()?->id),
            ],
            'maintenance_from' => ['nullable', 'required_if:mode,one_off', 'date', ...$demoLengthRule('maintenance_from')],
            'maintenance_until' => ['nullable', 'date', 'after:maintenance_from', ...$demoLengthRule('maintenance_until')],
            'recurring_starts_at' => ['nullable', 'required_if:mode,recurring', 'date', ...$demoLengthRule('recurring_starts_at')],
            'recurring_duration_minutes' => ['nullable', 'required_if:mode,recurring', 'integer', 'min:1', 'max:1440'],
            'recurrence' => ['nullable', 'required_if:mode,recurring', 'string', ...$demoLengthRule('recurrence'), Rule::enum(MaintenanceWindowRecurrence::class)],
            'recurring_repeat_until' => ['nullable', 'date', 'after:recurring_starts_at', ...$demoLengthRule('recurring_repeat_until')],
            'recurring_timezone' => ['nullable', 'required_if:mode,recurring', 'timezone', ...$demoLengthRule('recurring_timezone')],
        ];
    }

    /** @return array<int, Closure> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();
                if (! $user instanceof User) {
                    return;
                }

                if ($this->string('scope')->toString() === 'monitoring' && ! $validator->errors()->has('monitoring_id')) {
                    $monitoringId = $this->string('monitoring_id')->toString();
                    if ($monitoringId !== '' && ! Monitoring::query()->manageableBy($user)->whereKey($monitoringId)->exists()) {
                        $validator->errors()->add('monitoring_id', __('validation.exists', [
                            'attribute' => __('maintenance.form.monitoring'),
                        ]));
                    }
                }

                if ($user->isDemo() && ! $validator->errors()->any()) {
                    if ($this->string('mode')->toString() === 'one_off') {
                        $start = $this->date('maintenance_from');
                        $end = $this->date('maintenance_until');
                        if ($end === null) {
                            $validator->errors()->add('maintenance_until', __('maintenance.demo_end_required'));
                        } elseif ($start !== null && ($end->greaterThan($start->copy()->addDays(30)) || $start->greaterThan(now()->addDays(90)))) {
                            $validator->errors()->add('maintenance_until', __('maintenance.demo_window_limit'));
                        }
                    } else {
                        $start = $this->date('recurring_starts_at');
                        if ($start !== null && $start->greaterThan(now()->addDays(90))) {
                            $validator->errors()->add('recurring_starts_at', __('maintenance.demo_start_limit'));
                        }
                    }
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'mode' => $this->input('mode', 'one_off'),
        ]);
    }
}
