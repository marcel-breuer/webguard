<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MonitoringLifecycleStatus;
use App\Enums\MonitoringPerformanceStatus;
use App\Enums\MonitoringStatus;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringDomainResult;
use App\Models\MonitoringSslResult;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

final class DashboardAttentionService
{
    public function __construct(
        private readonly MaintenanceWindowService $maintenanceWindowService,
        private readonly MonitoringStateResolver $monitoringStateResolver,
    ) {}

    /**
     * @return array{items:list<array{type:string,monitoring_id:string,monitoring_name:string,monitoring_target:string,reason:string,since:string|null,days_left:int|null,incident_id:string|null}>}
     */
    public function for(User $user): array
    {
        $monitorings = Monitoring::query()
            ->visibleTo($user)
            ->where('status', MonitoringLifecycleStatus::ACTIVE)
            ->with(['sslResult', 'domainResult', 'performanceState', 'latestIncident', 'latestResponseResult'])
            ->get();
        $this->maintenanceWindowService->loadForMonitorings($monitorings);

        /** @var Collection<int, array{type:string,monitoring_id:string,monitoring_name:string,monitoring_target:string,reason:string,since:string|null,days_left:int|null,incident_id:string|null}> $items */
        $items = collect();
        foreach ($monitorings as $monitoring) {
            $status = $this->monitoringStateResolver->status($monitoring);
            $latestIncident = $monitoring->getRelationValue('latestIncident');
            $hasOpenIncident = $latestIncident instanceof Incident && $latestIncident->up_at === null;
            if ($status === MonitoringStatus::DOWN->value && ! $hasOpenIncident) {
                $items->push($this->item(
                    'down', $monitoring, 'Failed check', $monitoring->latestResponseResult?->created_at->toIso8601String(), null,
                ));
            } elseif ($status === MonitoringStatus::UNKNOWN->value) {
                $isUnchecked = $monitoring->latestResponseResult === null;
                $items->push($this->item(
                    $isUnchecked ? 'unknown' : 'stale',
                    $monitoring,
                    $isUnchecked ? 'No check result yet' : 'Check overdue',
                    $monitoring->latestResponseResult?->created_at->toIso8601String(),
                    null,
                ));
            }

            $this->addExpiryItem($items, $monitoring, $monitoring->sslResult, 'certificate', $monitoring->ssl_expiry_warning_days ?? 7);
            $this->addExpiryItem($items, $monitoring, $monitoring->domainResult, 'domain', $monitoring->ssl_expiry_warning_days ?? 7);

            if ($monitoring->performanceState?->status === MonitoringPerformanceStatus::DEGRADED) {
                $items->push($this->item(
                    'performance', $monitoring, 'Slower response times', $monitoring->performanceState->degraded_at?->toIso8601String(), null,
                ));
            }
        }

        Incident::query()
            ->with('monitoring')
            ->whereNull('up_at')
            ->whereHas('monitoring', fn (Builder $builder): Builder => $builder
                ->visibleTo($user)
                ->where('status', MonitoringLifecycleStatus::ACTIVE))
            ->orderBy('down_at')
            ->get()
            ->each(function (Incident $incident) use ($items): void {
                $monitoring = $incident->monitoring;
                $items->push($this->item(
                    'incident', $monitoring, 'Open incident', $incident->down_at->toIso8601String(), null, $incident->getKey(),
                ));
            });

        return ['items' => array_values($items->all())];
    }

    /**
     * @param  Collection<int, array{type:string,monitoring_id:string,monitoring_name:string,monitoring_target:string,reason:string,since:string|null,days_left:int|null,incident_id:string|null}>  $items
     */
    private function addExpiryItem(Collection $items, Monitoring $monitoring, MonitoringSslResult|MonitoringDomainResult|null $result, string $type, int $warningDays): void
    {
        if ($result === null) {
            return;
        }

        $expiresAt = $result->expires_at;
        $daysLeft = null;
        if ($expiresAt !== null) {
            $now = Date::now();
            $daysLeft = $expiresAt->isPast()
                ? -max(1, (int) ceil($expiresAt->diffInHours($now) / 24))
                : max(0, (int) ceil($now->diffInHours($expiresAt) / 24));
        }
        if ($result->is_valid && ($daysLeft === null || $daysLeft > $warningDays)) {
            return;
        }

        $items->push($this->item(
            $type,
            $monitoring,
            match (true) {
                $daysLeft !== null && $daysLeft < 0 => 'Expired',
                ! $result->is_valid => 'Invalid',
                default => 'Expiring soon',
            },
            $result->created_at->toIso8601String(),
            $daysLeft,
        ));
    }

    /**
     * @return array{type:string,monitoring_id:string,monitoring_name:string,monitoring_target:string,reason:string,since:string|null,days_left:int|null,incident_id:string|null}
     */
    private function item(string $type, Monitoring $monitoring, string $reason, ?string $since, ?int $daysLeft, ?string $incidentId = null): array
    {
        return [
            'type' => $type,
            'monitoring_id' => (string) $monitoring->getKey(),
            'monitoring_name' => $monitoring->name,
            'monitoring_target' => $monitoring->target,
            'reason' => $reason,
            'since' => $since,
            'days_left' => $daysLeft,
            'incident_id' => $incidentId,
        ];
    }
}
