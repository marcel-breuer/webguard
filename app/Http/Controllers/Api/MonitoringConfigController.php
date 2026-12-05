<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\MonitoringType;
use App\Http\Controllers\Controller;
use App\Http\Requests\MonitoringConfigExportRequest;
use App\Http\Requests\MonitoringConfigRequest;
use App\Models\MonitoringGroup;
use App\Models\Team;
use App\Models\User;
use App\Services\MonitoringConfig\MonitoringConfigApplier;
use App\Services\MonitoringConfig\MonitoringConfigPlanner;
use App\Services\Monitorings\MonitoringGroupAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MonitoringConfigController extends Controller
{
    public function plan(MonitoringConfigRequest $request, MonitoringConfigPlanner $planner): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $plan = $planner->plan($request->all(), $user);

        return response()->json(['data' => ['summary' => $plan['summary'], 'changes' => $plan['changes']]]);
    }

    public function apply(
        MonitoringConfigRequest $request,
        MonitoringConfigApplier $applier,
        MonitoringGroupAssignmentService $assignmentService
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);

        return response()->json(['data' => $applier->apply($request->all(), $user, $assignmentService)]);
    }

    public function export(MonitoringConfigExportRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $teamId = isset($validated['team_id']) ? (string) $validated['team_id'] : null;
        if ($teamId !== null && ! Team::query()->administeredBy($user)->whereKey($teamId)->exists()) {
            throw ValidationException::withMessages(['team_id' => [__('api.config.team_not_manageable')]]);
        }
        $team = $teamId === null ? null : Team::query()->administeredBy($user)->findOrFail($teamId);
        $groups = $team === null ? $user->monitoringGroups()->orderBy('name')->orderBy('id')->get() : collect();
        $monitorings = $team === null
            ? $user->monitorings()->whereNull('team_id')->with('groups')->orderBy('name')->orderBy('id')->get()
            : $team->monitorings()->with('groups')->orderBy('name')->orderBy('id')->get();
        $policies = $team?->escalationPolicies()->with('steps')->orderBy('name')->orderBy('id')->get() ?? collect();
        $usedPolicyKeys = [];
        $policyKeysById = [];
        $policyDocuments = [];
        foreach ($policies as $policy) {
            $key = $this->uniqueKey($policy->config_key, $policy->name, 'policy', $usedPolicyKeys);
            $usedPolicyKeys[$key] = true;
            $policyKeysById[$policy->id] = $key;
            $policyDocuments[] = [
                'id' => $policy->id, 'key' => $key, 'name' => $policy->name, 'repeat_count' => $policy->repeat_count,
                'steps' => $policy->steps->map(static fn ($step): array => [
                    'delay_minutes' => $step->delay_minutes, 'target_type' => $step->target_type,
                    'target_user_id' => $step->target_user_id, 'target_schedule_id' => $step->target_schedule_id,
                    'channel' => $step->channel,
                ])->values()->all(),
            ];
        }
        $groupKeys = [];
        $groupKeysById = [];
        $groupDocuments = [];
        foreach ($groups as $group) {
            $key = $this->uniqueKey($group->config_key, $group->name, 'group', $groupKeys);
            $groupKeys[$key] = true;
            $groupKeysById[$group->id] = $key;
            $groupDocuments[] = ['id' => $group->id, 'key' => $key, 'name' => $group->name];
        }

        $monitoringKeys = [];
        $monitoringDocuments = [];
        $defaultPolicyId = $team?->default_escalation_policy_id;
        $commonFields = [
            'name', 'type', 'status', 'public_label_enabled', 'preferred_location', 'preferred_locations',
            'notification_on_failure', 'notification_channels', 'failure_confirmation_threshold', 'ssl_expiry_warning_days',
        ];
        foreach ($monitorings as $monitoring) {
            $key = $this->uniqueKey($monitoring->config_key, $monitoring->name, 'monitoring', $monitoringKeys);
            $monitoringKeys[$key] = true;
            $document = ['id' => $monitoring->id, 'key' => $key];
            $policyId = $monitoring->escalation_policy_id;
            $document['escalation_policy_id'] = $policyId;
            $document['escalation_policy_key'] = $policyId === null ? null : ($policyKeysById[$policyId] ?? null);
            $typeFields = match ($monitoring->type) {
                MonitoringType::HTTP => ['target', 'timeout', 'check_interval_minutes', 'http_method', 'expected_http_statuses', 'http_headers', 'http_body', 'auth_username', 'response_time_threshold_ms', 'response_time_confirmation_threshold', 'response_time_degradation_percent'],
                MonitoringType::KEYWORD => ['target', 'keyword', 'timeout', 'check_interval_minutes', 'http_method', 'expected_http_statuses', 'http_headers', 'http_body', 'auth_username', 'response_time_threshold_ms', 'response_time_confirmation_threshold', 'response_time_degradation_percent'],
                MonitoringType::PING, MonitoringType::DOMAIN_EXPIRATION => ['target'],
                MonitoringType::PORT => ['target', 'port'],
                MonitoringType::DNS_RECORD => ['target', 'dns_record_type', 'dns_expected_values'],
                MonitoringType::HEARTBEAT => ['heartbeat_interval_minutes', 'heartbeat_grace_minutes'],
                MonitoringType::SERVER_HEALTH => [
                    'server_health_cpu_threshold_percent', 'server_health_ram_threshold_percent', 'server_health_storage_threshold_percent',
                    'server_health_load_threshold_per_cpu', 'server_health_service_response_time_threshold_ms',
                    'server_health_report_interval_minutes', 'server_health_grace_minutes',
                ],
            };
            foreach ([...$commonFields, ...$typeFields] as $field) {
                $document[$field] = $monitoring->getAttribute($field);
            }
            $document['groups'] = $team === null
                ? $monitoring->groups->where('user_id', $user->id)->map(fn (MonitoringGroup $group): string => $groupKeysById[$group->id])->values()->all()
                : [];
            $monitoringDocuments[] = $document;
        }

        return response()->json(['data' => [
            'version' => 1, 'team_id' => $teamId, 'prune' => false,
            'default_escalation_policy_id' => $defaultPolicyId,
            'default_escalation_policy_key' => $defaultPolicyId === null ? null : ($policyKeysById[$defaultPolicyId] ?? null),
            'groups' => $groupDocuments, 'monitorings' => $monitoringDocuments, 'policies' => $policyDocuments,
        ]]);
    }

    /** @param array<string, bool> $used */
    private function uniqueKey(?string $configuredKey, string $name, string $fallback, array $used): string
    {
        $base = $configuredKey ?: (Str::slug($name) ?: $fallback);
        $base = mb_substr($base, 0, 64);
        $key = $base;
        for ($suffix = 2; isset($used[$key]); $suffix++) {
            $suffixText = '-' . $suffix;
            $key = mb_substr($base, 0, 64 - mb_strlen($suffixText)) . $suffixText;
        }

        return $key;
    }
}
