<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Enums\RegionalConsensusStatus;
use App\Enums\StatusPageComponentSource;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\StatusPage;
use App\Models\StatusPageComponent;
use App\Support\PublicStatusResourceResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

class PublicStatusPayloadService
{
    public function __construct(
        private readonly MonitoringAvailabilityService $monitoringAvailabilityService,
        private readonly MonitoringStatusService $monitoringStatusService,
        private readonly PublicStatusResourceResolver $publicStatusResourceResolver,
        private readonly StatusPageUptimeCalendarService $statusPageUptimeCalendarService,
        private readonly RegionalConsensusService $regionalConsensusService,
        private readonly MaintenanceWindowService $maintenanceWindowService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(string $identifier): array
    {
        $resource = $this->publicStatusResourceResolver->resolve($identifier);

        return $resource instanceof StatusPage
            ? $this->statusPagePayload($resource)
            : $this->monitoringPayload($resource);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPagePayload(StatusPage $statusPage): array
    {
        abort_unless($statusPage->is_public, 404);

        $statusPage->loadMissing([
            'activeAnnouncement',
            'components.monitorings' => fn ($query) => $query->withoutGlobalScope('user')
                ->with(['latestIncident', 'latestResponseResult']),
            'components.monitoringGroup.monitorings' => fn ($query) => $query->withoutGlobalScope('user')
                ->with(['latestIncident', 'latestResponseResult'])
                ->orderBy('name'),
        ]);

        $monitorings = $statusPage->components
            ->flatMap(fn (StatusPageComponent $component): Collection => $this->componentMonitorings($component))
            ->unique('id')
            ->values();
        $this->maintenanceWindowService->loadForMonitorings($monitorings);
        $consensusByMonitoring = $this->regionalConsensusService->snapshotsFor($monitorings);
        $availabilityByMonitoring = $this->monitoringAvailabilityService->getUptimeDowntimesForRangesMany($monitorings, [30, 90]);
        $dailyByMonitoring = $this->statusPageUptimeCalendarService->getDailyForMonitorings($monitorings);
        $incidentCounts = $this->monitoringAvailabilityService->countOverlappingIncidentsFor(
            $monitorings,
            Date::now()->subDays(90)->startOfDay(),
            Date::now()
        );

        $components = $statusPage->components->map(function (StatusPageComponent $statusPageComponent) use (
            $consensusByMonitoring,
            $availabilityByMonitoring,
            $dailyByMonitoring
        ): array {
            $monitorings = $this->componentMonitorings($statusPageComponent)->map(function (Monitoring $monitoring) use (
                $consensusByMonitoring,
                $availabilityByMonitoring,
                $dailyByMonitoring
            ): array {
                $statusDetails = $this->monitoringStatusDetails($monitoring, $consensusByMonitoring->get($monitoring->id));
                $rangeSummaries = $availabilityByMonitoring[(string) $monitoring->id] ?? [];

                return [
                    'id' => $monitoring->id,
                    'name' => $monitoring->name,
                    'type' => $monitoring->type->value,
                    'status' => $statusDetails['status'],
                    'status_since' => $statusDetails['status_since'],
                    'uptime' => [
                        '30' => ($rangeSummaries['30'] ?? null)?->hasData ? $rangeSummaries['30']->uptime->percentage : null,
                        '90' => ($rangeSummaries['90'] ?? null)?->hasData ? $rangeSummaries['90']->uptime->percentage : null,
                    ],
                    'daily' => $dailyByMonitoring[(string) $monitoring->id] ?? [],
                    'is_under_maintenance' => $monitoring->isUnderMaintenance(),
                    'maintenance_window' => $this->publicMaintenanceWindow($monitoring),
                    'last_checked_at' => $monitoring->latestResponseResult?->updated_at?->toIso8601String(),
                ];
            })->values();

            return [
                'id' => $statusPageComponent->id,
                'name' => $statusPageComponent->name,
                'description' => $statusPageComponent->description,
                'status' => $this->aggregateStatus($monitorings->pluck('status')),
                'has_maintenance' => $monitorings->contains(
                    static fn (array $monitoring): bool => $monitoring['is_under_maintenance'] === true
                ),
                'monitorings' => $monitorings->all(),
            ];
        })->values();
        $uniqueMonitorings = $components
            ->flatMap(static fn (array $component): Collection => collect($component['monitorings']))
            ->unique('id')
            ->values();

        return [
            'kind' => 'status_page',
            'identifier' => $statusPage->id,
            'name' => $statusPage->name,
            'description' => $statusPage->description,
            'logo_url' => $statusPage->logo_path ? route('public-status-pages.logo', $statusPage) : $statusPage->logo_url,
            'logo_alt' => $statusPage->logo_path ? $statusPage->logo_alt : null,
            'accent_color' => $statusPage->accent_color,
            'footer_text' => $statusPage->footer_text,
            'status' => $this->aggregateStatus($components->pluck('status')),
            'summary' => [
                'operational_services' => $uniqueMonitorings->where('status', MonitoringStatus::UP->value)->count(),
                'total_services' => $uniqueMonitorings->count(),
                'uptime_30_days' => $this->combinedUptime($availabilityByMonitoring, '30'),
                'uptime_90_days' => $this->combinedUptime($availabilityByMonitoring, '90'),
                'incidents_90_days' => array_sum($incidentCounts),
            ],
            'announcement' => $statusPage->activeAnnouncement === null ? null : [
                'title' => $statusPage->activeAnnouncement->title,
                'message' => $statusPage->activeAnnouncement->message,
                'published_at' => $statusPage->activeAnnouncement->created_at?->toIso8601String(),
            ],
            'components' => $components->all(),
            'incidents' => $this->statusPageIncidents($statusPage),
            'uptime_calendar' => $this->statusPageUptimeCalendarService->getLast30Days($statusPage)->toArray(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function monitoringPayload(Monitoring $monitoring): array
    {
        abort_unless($monitoring->public_label_enabled, 404);

        $monitoring->loadMissing([
            'domainResult',
            'latestIncident',
            'latestResponseResult',
            'sslResult',
        ]);
        $statusSince = $this->monitoringStatusService->getStatusSince($monitoring);
        $statusNow = $this->monitoringStatusService->getStatusNow($monitoring);
        $status = $this->normalizeStatus($statusSince['status'] ?? $statusNow['status'] ?? MonitoringStatus::UNKNOWN->value);
        $rangeSummaries = $this->monitoringAvailabilityService->getUptimeDowntimesForRanges($monitoring, [7, 30, 90]);
        $daily = $this->statusPageUptimeCalendarService->getDailyForMonitorings(collect([$monitoring]))[(string) $monitoring->id] ?? [];

        return [
            'kind' => 'monitoring',
            'identifier' => $monitoring->id,
            'name' => $monitoring->name,
            'description' => null,
            'status' => $status,
            'monitoring' => [
                'type' => $monitoring->type->value,
                'target' => $monitoring->type === MonitoringType::HEARTBEAT ? null : $monitoring->target,
                'is_under_maintenance' => $monitoring->isUnderMaintenance(),
                'status_since' => $statusSince['since'] ?? null,
                'last_checked_at' => $statusNow['checked_at'] ?? null,
                'http_status_code' => $monitoring->latestResponseResult?->http_status_code,
                'maintenance_window' => $this->publicMaintenanceWindow($monitoring),
                'uptime' => collect($rangeSummaries)->mapWithKeys(
                    fn ($summary, string $days): array => [$days => $summary->toArray()]
                )->all(),
                'daily' => $daily,
            ],
            'incidents' => $this->monitoringIncidents($monitoring),
        ];
    }

    /**
     * @param  array{status:RegionalConsensusStatus,total_locations:int,reporting_locations:int,required_failures:int,affected_locations:list<string>,locations:list<array{code:string,status:string,checked_at:string|null,availability?:string}>}|null  $consensus
     */
    /**
     * @param  array{status:RegionalConsensusStatus,total_locations:int,reporting_locations:int,required_failures:int,affected_locations:list<string>,locations:list<array{code:string,status:string,checked_at:string|null,availability?:string}>}|null  $consensus
     * @return array{status: string, status_since: string|null}
     */
    private function monitoringStatusDetails(Monitoring $monitoring, ?array $consensus): array
    {
        $statusSince = $this->monitoringStatusService->getStatusSince($monitoring, $consensus);
        $statusNow = $this->monitoringStatusService->getStatusNow($monitoring, regionalConsensus: $consensus);

        return [
            'status' => $this->normalizeStatus($statusSince['status'] ?? $statusNow['status'] ?? MonitoringStatus::UNKNOWN->value),
            'status_since' => $statusSince['since'] ?? null,
        ];
    }

    /**
     * @param  array<string, array<string, \App\Data\MonitoringAvailabilityPayload>>  $availabilityByMonitoring
     */
    private function combinedUptime(array $availabilityByMonitoring, string $days): ?float
    {
        $uptimeMinutes = 0;
        $trackedMinutes = 0;

        foreach ($availabilityByMonitoring as $ranges) {
            $availability = $ranges[$days] ?? null;
            if ($availability === null || ! $availability->hasData) {
                continue;
            }

            $uptimeMinutes += $availability->uptime->minutes;
            $trackedMinutes += $availability->uptime->minutes
                + $availability->downtime->minutes
                + $availability->unknown->minutes;
        }

        return $trackedMinutes > 0 ? ($uptimeMinutes / $trackedMinutes) * 100 : null;
    }

    /**
     * @param  Collection<int, string>  $statuses
     */
    private function aggregateStatus(Collection $statuses): string
    {
        if ($statuses->isEmpty()) {
            return MonitoringStatus::UNKNOWN->value;
        }

        if ($statuses->contains(MonitoringStatus::DOWN->value)) {
            return MonitoringStatus::DOWN->value;
        }

        if ($statuses->contains(MonitoringStatus::UNKNOWN->value)) {
            return MonitoringStatus::UNKNOWN->value;
        }

        return MonitoringStatus::UP->value;
    }

    private function normalizeStatus(mixed $status): string
    {
        if ($status instanceof MonitoringStatus) {
            return $status->value;
        }

        return MonitoringStatus::tryFrom(mb_strtolower((string) $status))?->value ?? MonitoringStatus::UNKNOWN->value;
    }

    /**
     * @return array{starts_at: string, ends_at: string|null, active: bool, recurring: bool}|null
     */
    private function publicMaintenanceWindow(Monitoring $monitoring): ?array
    {
        $window = $monitoring->currentOrUpcomingMaintenanceWindow();
        if ($window === null) {
            return null;
        }

        return [
            'starts_at' => $window['starts_at']->toIso8601String(),
            'ends_at' => $window['ends_at']?->toIso8601String(),
            'active' => $window['active'],
            'recurring' => $window['recurring'],
        ];
    }

    /**
     * @return Collection<int, Monitoring>
     */
    private function componentMonitorings(StatusPageComponent $statusPageComponent): Collection
    {
        if ($statusPageComponent->source_type === StatusPageComponentSource::MONITORING_GROUP) {
            return $statusPageComponent->monitoringGroup?->monitorings ?? collect();
        }

        return $statusPageComponent->monitorings;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function statusPageIncidents(StatusPage $statusPage): array
    {
        $monitoringIds = $statusPage->components
            ->flatMap(fn (StatusPageComponent $statusPageComponent): Collection => $this->componentMonitorings($statusPageComponent)->pluck('id'))
            ->unique()
            ->values();

        if ($monitoringIds->isEmpty()) {
            return [];
        }

        $relations = [
            'monitoring' => fn ($query) => $query->withoutGlobalScope('user'),
            'updates' => fn ($query) => $query->whereNull('suppressed_at')->oldest(),
        ];
        $activeIncidents = Incident::query()
            ->with($relations)
            ->whereIn('monitoring_id', $monitoringIds)
            ->whereNull('up_at')
            ->latest('down_at')
            ->get();
        $resolvedLimit = max(0, 10 - $activeIncidents->count());
        $resolvedIncidents = $resolvedLimit > 0
            ? Incident::query()
                ->with($relations)
                ->whereIn('monitoring_id', $monitoringIds)
                ->whereNotNull('up_at')
                ->whereBetween('down_at', [Date::now()->subDays(90)->startOfDay(), Date::now()->endOfDay()])
                ->latest('down_at')
                ->limit($resolvedLimit)
                ->get()
            : collect();

        return array_values($activeIncidents->concat($resolvedIncidents)
            ->map(fn (Incident $incident): array => [
                'monitoring_name' => $incident->monitoring->name,
                'down_at' => $incident->down_at->toIso8601String(),
                'up_at' => $incident->up_at?->toIso8601String(),
                'updates' => array_values($incident->updates->map(fn ($update): array => [
                    'status' => $update->status->value,
                    'message' => $update->message,
                    'published_at' => $update->created_at?->toIso8601String(),
                ])->all()),
            ])
            ->values()
            ->all());
    }

    /**
     * @return list<array{monitoring_name: string, down_at: string, up_at: string|null, updates: list<array{status: string, message: string, published_at: string|null}>}>
     */
    private function monitoringIncidents(Monitoring $monitoring): array
    {
        $activeIncidents = Incident::query()
            ->with(['updates' => fn ($query) => $query->whereNull('suppressed_at')->oldest()])
            ->where('monitoring_id', $monitoring->id)
            ->whereNull('up_at')
            ->latest('down_at')
            ->get(['id', 'down_at', 'up_at']);
        $resolvedLimit = max(0, 10 - $activeIncidents->count());
        $resolvedIncidents = $resolvedLimit > 0
            ? Incident::query()
                ->with(['updates' => fn ($query) => $query->whereNull('suppressed_at')->oldest()])
                ->where('monitoring_id', $monitoring->id)
                ->whereNotNull('up_at')
                ->whereBetween('down_at', [Date::now()->subDays(90)->startOfDay(), Date::now()->endOfDay()])
                ->latest('down_at')
                ->limit($resolvedLimit)
                ->get(['id', 'down_at', 'up_at'])
            : collect();

        return array_values($activeIncidents->concat($resolvedIncidents)
            ->map(fn (Incident $incident): array => [
                'monitoring_name' => $monitoring->name,
                'down_at' => $incident->down_at->toIso8601String(),
                'up_at' => $incident->up_at?->toIso8601String(),
                'updates' => array_values($incident->updates->map(fn ($update): array => [
                    'status' => $update->status->value,
                    'message' => $update->message,
                    'published_at' => $update->created_at?->toIso8601String(),
                ])->all()),
            ])
            ->values()
            ->all());
    }
}
