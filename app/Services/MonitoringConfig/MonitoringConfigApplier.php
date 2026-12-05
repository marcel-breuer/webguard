<?php

declare(strict_types=1);

namespace App\Services\MonitoringConfig;

use App\Models\EscalationPolicy;
use App\Models\Monitoring;
use App\Models\Team;
use App\Models\User;
use App\Services\Monitorings\MonitoringGroupAssignmentService;
use Illuminate\Support\Facades\DB;

class MonitoringConfigApplier
{
    public function __construct(private readonly MonitoringConfigPlanner $planner) {}

    /**
     * @param  array<string, mixed>  $document
     * @return array{summary: array<string, int>, changes: list<array<string, mixed>>, applied: bool}
     */
    public function apply(array $document, User $user, MonitoringGroupAssignmentService $assignmentService): array
    {
        return DB::transaction(function () use ($document, $user, $assignmentService): array {
            $plan = $this->planner->plan($document, $user);
            $policyIds = [];
            foreach ($plan['operations'] as $operation) {
                if ($operation['type'] !== 'escalation_policy') {
                    continue;
                }
                $policyId = $operation['id'];
                if ($operation['action'] === 'create') {
                    $policy = Team::query()->whereKey($operation['team_id'])->firstOrFail()->escalationPolicies()->create($operation['payload']);
                    $this->replacePolicySteps($policy, $operation['steps']);
                    $policyId = $policy->id;
                    $this->setId($plan, 'escalation_policy', $operation['key'], $policyId);
                } elseif ($operation['action'] === 'update') {
                    $policy = EscalationPolicy::query()->where('team_id', $operation['team_id'])->whereKey($policyId)->firstOrFail();
                    $policy->update($operation['payload']);
                    if (in_array('steps', $operation['fields'], true)) {
                        $this->replacePolicySteps($policy, $operation['steps']);
                    }
                }
                $policyIds[$operation['key']] = $policyId;
            }

            foreach ($plan['operations'] as $operation) {
                if ($operation['type'] !== 'monitoring_group' || ! in_array($operation['action'], ['create', 'update'], true)) {
                    continue;
                }

                if ($operation['action'] === 'create') {
                    $group = $user->monitoringGroups()->create($operation['payload']);
                } else {
                    $group = $user->monitoringGroups()->whereKey($operation['id'])->firstOrFail();
                    $group->update($operation['payload']);
                }
                $this->setId($plan, 'monitoring_group', $operation['key'], $group->id);
            }

            foreach ($plan['operations'] as $operation) {
                if ($operation['type'] === 'team' && $operation['action'] === 'update') {
                    $payload = $operation['payload'];
                    if ($operation['policy_key'] !== null) {
                        $payload['default_escalation_policy_id'] = $policyIds[$operation['policy_key']] ?? $payload['default_escalation_policy_id'];
                    }
                    Team::query()->whereKey($operation['id'])->firstOrFail()->update($payload);
                }
            }

            foreach ($plan['operations'] as $operation) {
                if ($operation['type'] !== 'monitoring' || ! in_array($operation['action'], ['create', 'update'], true)) {
                    continue;
                }

                /** @var list<string> $groupIds */
                $groupIds = $operation['group_keys'] === [] ? [] : $user->monitoringGroups()
                    ->whereIn('config_key', $operation['group_keys'])->pluck('id')->all();
                $payload = $operation['payload'];
                if ($operation['policy_key'] !== null) {
                    $payload['escalation_policy_id'] = $policyIds[$operation['policy_key']] ?? $payload['escalation_policy_id'];
                }
                if ($operation['action'] === 'create') {
                    if ($operation['team_id'] !== null) {
                        $monitoring = Team::query()->findOrFail((string) $operation['team_id'])->monitorings()->create([
                            ...$payload, 'user_id' => null, 'created_by_user_id' => $user->id,
                        ]);
                    } else {
                        $monitoring = $user->monitorings()->create($payload);
                    }
                } else {
                    $monitoring = $operation['team_id'] === null
                        ? $user->monitorings()->whereNull('team_id')->whereKey($operation['id'])->firstOrFail()
                        : Team::query()->findOrFail((string) $operation['team_id'])->monitorings()->whereKey($operation['id'])->firstOrFail();
                    $monitoring->update($payload);
                }
                /** @var Monitoring $monitoring */
                if ($operation['team_id'] === null) {
                    $assignmentService->syncGroupsForPrivateMonitoring($monitoring, $user, $groupIds);
                }
                $this->setId($plan, 'monitoring', $operation['key'], $monitoring->id);
            }

            foreach ($plan['operations'] as $operation) {
                if ($operation['action'] !== 'delete') {
                    continue;
                }
                $operation['model']->delete();
            }

            return ['summary' => $plan['summary'], 'changes' => $plan['changes'], 'applied' => true];
        });
    }

    /** @param array<string, mixed> $plan */
    private function setId(array &$plan, string $type, string $key, string $id): void
    {
        foreach ($plan['changes'] as &$change) {
            if ($change['type'] === $type && $change['key'] === $key && $change['id'] === null) {
                $change['id'] = $id;
                break;
            }
        }
        unset($change);
    }

    /** @param list<array<string, mixed>> $steps */
    private function replacePolicySteps(EscalationPolicy $policy, array $steps): void
    {
        $policy->steps()->delete();
        foreach ($steps as $position => $step) {
            $policy->steps()->create(['position' => $position + 1, ...$step]);
        }
    }
}
