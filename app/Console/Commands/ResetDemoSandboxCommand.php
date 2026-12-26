<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Incident;
use App\Models\IncidentTimelineEvent;
use App\Models\MaintenanceWindow;
use App\Models\MobileMaintenanceOperation;
use App\Models\Monitoring;
use App\Models\User;
use App\Services\MonitoringStatsCache;
use App\Services\OperationsOverviewCache;
use App\Support\StorageTime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

#[Description('Reset the demo sandbox changes')]
#[Signature('demo:reset')]
final class ResetDemoSandboxCommand extends Command
{
    public function handle(): int
    {
        $changedMonitoringIds = [];

        DB::transaction(function () use (&$changedMonitoringIds): void {
            User::query()->where('role', UserRole::DEMO)->orderBy('id')->each(function (User $user) use (&$changedMonitoringIds): void {
                $operations = MobileMaintenanceOperation::query()->where('user_id', $user->id)->orderBy('created_at')->orderBy('id')->get();
                $previousByMonitoring = [];
                $plannedByMonitoring = [];
                $incidentOperations = [];

                foreach ($operations as $operation) {
                    $result = $operation->result ?? [];
                    if ($operation->operation === 'schedule' && ($result['kind'] ?? null) === 'one_off') {
                        foreach (($result['_demo_reset_monitoring_ids'] ?? []) as $monitoringId) {
                            $monitoringId = (string) $monitoringId;
                            $previousByMonitoring[$monitoringId] ??= $result['_demo_previous_maintenance'][$monitoringId] ?? [
                                'maintenance_from' => null,
                                'maintenance_until' => null,
                            ];
                            $plannedByMonitoring[$monitoringId] = [
                                'maintenance_from' => $result['_demo_planned_maintenance']['maintenance_from'] ?? null,
                                'maintenance_until' => $result['_demo_planned_maintenance']['maintenance_until'] ?? null,
                            ];
                        }
                    } elseif ($operation->operation === 'schedule' && $operation->maintenance_window_id !== null) {
                        $maintenanceWindow = MaintenanceWindow::query()
                            ->whereKey($operation->maintenance_window_id)
                            ->where(function ($query) use ($user): void {
                                $query->whereHas('monitoring', fn ($monitorings) => $monitorings->where('user_id', $user->id)->whereNull('team_id'))
                                    ->orWhereHas('monitoringGroup', fn ($groups) => $groups->where('user_id', $user->id));
                            })
                            ->with(['monitoring', 'monitoringGroup.monitorings'])
                            ->first();
                        if ($maintenanceWindow instanceof MaintenanceWindow) {
                            if ($maintenanceWindow->monitoring instanceof Monitoring) {
                                $changedMonitoringIds[] = $maintenanceWindow->monitoring->id;
                            } elseif ($maintenanceWindow->monitoringGroup !== null) {
                                foreach ($maintenanceWindow->monitoringGroup->monitorings as $monitoring) {
                                    if ($monitoring->user_id === $user->id && $monitoring->team_id === null) {
                                        $changedMonitoringIds[] = $monitoring->id;
                                    }
                                }
                            }
                            $maintenanceWindow->delete();
                        }
                    } elseif ($operation->operation === 'acknowledge' && isset($result['incident_id'])) {
                        $incidentOperations[(string) $result['incident_id']] = $result;
                    }
                }

                foreach ($previousByMonitoring as $monitoringId => $previous) {
                    $planned = $plannedByMonitoring[$monitoringId];
                    $monitoring = Monitoring::query()->whereKey($monitoringId)->where('user_id', $user->id)->whereNull('team_id')->first();
                    if (! $monitoring instanceof Monitoring || ! $this->sameTimestamp($monitoring->maintenance_from, $planned['maintenance_from'])
                        || ! $this->sameTimestamp($monitoring->maintenance_until, $planned['maintenance_until'])) {
                        continue;
                    }

                    Monitoring::query()->whereKey($monitoringId)->where('user_id', $user->id)->whereNull('team_id')->update([
                        'maintenance_from' => StorageTime::convert($previous['maintenance_from'] ?? null),
                        'maintenance_until' => StorageTime::convert($previous['maintenance_until'] ?? null),
                    ]);
                    $changedMonitoringIds[] = $monitoringId;
                }

                foreach ($incidentOperations as $incidentId => $result) {
                    $incident = Incident::query()->whereKey($incidentId)->whereHas('monitoring', fn ($query) => $query->where('user_id', $user->id)->whereNull('team_id'))->first();
                    if (! $incident instanceof Incident) {
                        continue;
                    }

                    IncidentTimelineEvent::query()->where('incident_id', $incidentId)
                        ->where('actor_user_id', $user->id)
                        ->where('source_type', 'acknowledgement')
                        ->delete();
                    $changedMonitoringIds[] = $incident->monitoring_id;

                    if ((string) $incident->acknowledged_by === (string) $user->id) {
                        Incident::query()->whereKey($incidentId)->where('acknowledged_by', $user->id)->update([
                            'acknowledged_at' => null,
                            'acknowledged_by' => null,
                            'next_escalation_at' => StorageTime::convert($result['next_escalation_at'] ?? null),
                            'escalation_stopped_at' => StorageTime::convert($result['escalation_stopped_at'] ?? null),
                        ]);
                    }
                }

                MobileMaintenanceOperation::query()->where('user_id', $user->id)->delete();
            });
        });

        app(OperationsOverviewCache::class)->flush();
        foreach (array_unique($changedMonitoringIds) as $monitoringId) {
            $monitoring = Monitoring::query()->whereKey($monitoringId)->first();
            if ($monitoring instanceof Monitoring) {
                app(MonitoringStatsCache::class)->flush($monitoring);
            }
        }

        $this->info('Demo sandbox reset complete.');

        return self::SUCCESS;
    }

    private function sameTimestamp(mixed $actual, ?string $expected): bool
    {
        if ($actual === null || $expected === null) {
            return $actual === null && $expected === null;
        }

        return Carbon::parse($actual)->equalTo(Carbon::parse($expected));
    }
}
