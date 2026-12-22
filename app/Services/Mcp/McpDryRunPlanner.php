<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\Package;
use App\Models\User;
use Illuminate\Http\Request;
use Mcp\Server\Exception\ToolCallException;

final readonly class McpDryRunPlanner
{
    public function __construct(private Request $request, private McpRestBridge $bridge) {}

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    public function plan(string $tool, array $arguments): ?array
    {
        $user = $this->request->user();
        if (! $user instanceof User) {
            throw new ToolCallException('HTTP 403: This operation cannot be performed.');
        }

        if (in_array($tool, ['pause_monitoring', 'resume_monitoring'], true)) {
            $monitoring = $this->monitoring($user, (string) $arguments['monitoring_id']);
            return ['dry_run' => true, 'executed' => false, 'would_change' => [
                'monitoring_id' => $monitoring->id, 'name' => $monitoring->name,
                'from_status' => $monitoring->status->value,
                'to_status' => $tool === 'pause_monitoring' ? 'paused' : 'active',
            ]];
        }

        if ($tool === 'update_monitoring') {
            if (array_key_exists('type', $arguments)) {
                throw new ToolCallException('The monitoring type cannot be changed.');
            }
            $monitoring = $this->monitoring($user, (string) $arguments['monitoring_id']);
            unset($arguments['monitoring_id']);
            if ($arguments === []) {
                throw new ToolCallException('Provide at least one monitoring field to update.');
            }
            $changes = [];
            foreach ($arguments as $field => $value) {
                if ($monitoring->getAttribute($field) != $value) {
                    $changes[] = ['field' => $field, 'from' => $this->bridge->redact([$field => $monitoring->getAttribute($field)])[ $field] ?? null, 'to' => $this->bridge->redact([$field => $value])[$field] ?? null];
                }
            }
            $plan = $this->base('update_monitoring', 'monitoring', $monitoring->id, $monitoring->name);
            $plan['changes'] = $changes;
            if ($changes === []) $plan['warnings'][] = 'no changes';
            return $plan;
        }

        if (in_array($tool, ['delete_monitoring', 'reset_monitoring_results'], true)) {
            $monitoring = $this->monitoring($user, (string) $arguments['monitoring_id']);
            $plan = $this->base($tool, 'monitoring', $monitoring->id, $monitoring->name);
            $plan['impact'] = [
                'check_results' => $monitoring->responseResults()->count() + $monitoring->dailyResults()->count() + $monitoring->archivedResponseResults()->count(),
                'incidents' => $monitoring->incidents()->count(),
                'status_page_components' => $monitoring->statusPageComponents()->count(),
                'group_memberships' => $monitoring->groups()->count(),
            ];
            return $plan;
        }

        if (str_ends_with($tool, '_monitoring_group')) {
            $group = $tool === 'create_monitoring_group' ? null : $this->group($user, (string) ($arguments['group_id'] ?? ''));
            $plan = $this->base($tool, 'monitoring_group', $group instanceof MonitoringGroup ? $group->id : 'new', $group instanceof MonitoringGroup ? $group->name : (string) ($arguments['name'] ?? ''));
            if ($tool === 'delete_monitoring_group' && $group instanceof MonitoringGroup) $plan['impact'] = ['monitorings_untouched' => $group->monitorings()->count()];
            return $plan;
        }

        if ($tool === 'create_monitoring') {
            abort_if($user->isDemo(), 403);
            $plan = $this->base($tool, 'monitoring', 'new', (string) ($arguments['name'] ?? ''));
            $limit = $user->package instanceof Package ? $user->package->monitoring_limit : 0;
            if (blank($arguments['team_id'] ?? null) && $user->monitorings()->whereNull('team_id')->count() >= $limit) {
                $plan['would_execute'] = false;
                $plan['warnings'][] = 'monitoring limit reached';
            }
            return $plan;
        }

        if ($tool === 'schedule_maintenance' || $tool === 'cancel_one_off_maintenance') {
            if (isset($arguments['monitoring_id'])) {
                $monitoring = $this->monitoring($user, (string) $arguments['monitoring_id']);
                $target = ['type' => 'monitoring', 'id' => $monitoring->id, 'name' => $monitoring->name];
            } else {
                $group = $this->group($user, (string) ($arguments['monitoring_group_id'] ?? ''));
                $target = ['type' => 'monitoring_group', 'id' => $group->id, 'name' => $group->name];
            }
            $plan = $this->base($tool, $target['type'], $target['id'], $target['name']);
            if ($tool === 'schedule_maintenance') {
                $plan['changes'] = [['field' => 'window', 'from' => null, 'to' => array_intersect_key($arguments, array_flip(['maintenance_from', 'maintenance_until', 'recurring_starts_at', 'recurring_duration_minutes', 'recurrence', 'recurring_repeat_until', 'recurring_timezone']))]];
            } else {
                $monitoring = $this->monitoring($user, (string) ($arguments['monitoring_id'] ?? ''));
                if ($monitoring->maintenance_from === null && $monitoring->maintenance_until === null) {
                    $plan['warnings'][] = 'no one-off maintenance window exists';
                } else {
                    $plan['impact'] = ['maintenance_window' => ['starts_at' => $monitoring->maintenance_from?->toIso8601String(), 'ends_at' => $monitoring->maintenance_until?->toIso8601String()]];
                }
            }
            return $plan;
        }

        return null;
    }

    private function monitoring(User $user, string $id): Monitoring
    {
        $monitoring = Monitoring::query()->find($id);
        if ($monitoring === null) throw new ToolCallException('HTTP 404: Monitoring not found.');
        if ($user->isDemo() || ! $monitoring->isManageableBy($user)) throw new ToolCallException('HTTP 403: This monitoring cannot be managed.');
        return $monitoring;
    }

    private function group(User $user, string $id): MonitoringGroup
    {
        if ($user->isDemo()) throw new ToolCallException('HTTP 403: This monitoring group cannot be managed.');
        $group = $user->monitoringGroups()->whereKey($id)->first();
        if ($group === null) throw new ToolCallException('HTTP 404: Monitoring group not found.');
        return $group;
    }

    /** @return array<string, mixed> */
    private function base(string $tool, string $type, string $id, string $name): array
    {
        return ['dry_run' => true, 'executed' => false, 'tool' => $tool, 'target' => ['type' => $type, 'id' => $id, 'name' => $name], 'would_execute' => true, 'changes' => [], 'impact' => [], 'warnings' => []];
    }
}
