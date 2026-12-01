<?php

declare(strict_types=1);

namespace App\Services\MonitoringConfig;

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
                if ($operation['type'] !== 'monitoring' || ! in_array($operation['action'], ['create', 'update'], true)) {
                    continue;
                }

                /** @var list<string> $groupIds */
                $groupIds = $operation['group_keys'] === [] ? [] : $user->monitoringGroups()
                    ->whereIn('config_key', $operation['group_keys'])->pluck('id')->all();
                if ($operation['action'] === 'create') {
                    if ($operation['team_id'] !== null) {
                        $monitoring = Team::query()->findOrFail((string) $operation['team_id'])->monitorings()->create([
                            ...$operation['payload'], 'user_id' => null, 'created_by_user_id' => $user->id,
                        ]);
                    } else {
                        $monitoring = $user->monitorings()->create($operation['payload']);
                    }
                } else {
                    $monitoring = $operation['team_id'] === null
                        ? $user->monitorings()->whereNull('team_id')->whereKey($operation['id'])->firstOrFail()
                        : Team::query()->findOrFail((string) $operation['team_id'])->monitorings()->whereKey($operation['id'])->firstOrFail();
                    $monitoring->update($operation['payload']);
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
}
