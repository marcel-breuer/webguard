<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\MonitoringLifecycleStatus;
use App\Enums\MonitoringStatus;
use App\Models\Monitoring;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class MonitoringOverviewQuery
{
    /**
     * @return EloquentCollection<int, Monitoring>
     */
    public function monitoringsFor(User $user): EloquentCollection
    {
        return $this->query($user)->get($this->columns());
    }

    /**
     * Filters in memory because the state of a monitoring is resolved in PHP, not in SQL.
     *
     * @param  EloquentCollection<int, Monitoring>  $visibleMonitorings  ordered by name
     * @param  Collection<string, string>  $statuses  state per monitoring id
     * @param  list<string>  $quickViewStatuses  empty for all states
     * @param  list<string>  $tagIds
     * @param  list<string>  $types
     * @return LengthAwarePaginator<int, Monitoring>
     */
    public function paginateVisibleFor(
        EloquentCollection $visibleMonitorings,
        Collection $statuses,
        int $page,
        int $perPage,
        ?string $search,
        ?MonitoringLifecycleStatus $monitoringLifecycleStatus,
        array $tagIds,
        array $quickViewStatuses,
        array $types,
        ?string $groupId,
        string $sort,
    ): LengthAwarePaginator {
        $monitorings = $visibleMonitorings->filter(
            fn (Monitoring $monitoring): bool => ($quickViewStatuses === [] || in_array($statuses->get($monitoring->id), $quickViewStatuses, true))
                && ($search === null || mb_stripos($monitoring->name, $search) !== false || mb_stripos($monitoring->target, $search) !== false)
                && ($monitoringLifecycleStatus === null || $monitoring->status === $monitoringLifecycleStatus)
                && ($types === [] || in_array($monitoring->type->value, $types, true))
                && ($groupId === null || $monitoring->groups->contains('id', $groupId))
                && array_diff($tagIds, $monitoring->tags->modelKeys()) === []
        );

        // The database already sorted by name with its own collation, and PHP sorts are stable.
        $monitorings = match ($sort) {
            'name_desc' => $monitorings->reverse(),
            'status' => $monitorings->sortBy(fn (Monitoring $monitoring): int => match ($statuses->get($monitoring->id)) {
                MonitoringStatus::DOWN->value => 0,
                MonitoringStatus::UNKNOWN->value => 1,
                default => 2,
            }),
            default => $monitorings,
        };

        return new LengthAwarePaginator(
            $monitorings->forPage($page, $perPage)->values(),
            $monitorings->count(),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'page'],
        );
    }

    /**
     * @return Builder<Monitoring>
     */
    private function query(User $user): Builder
    {
        return Monitoring::query()
            ->select($this->columns())
            ->withMaintenanceWindowState()
            ->visibleTo($user)
            ->with([
                'latestResponseResult' => fn ($query) => $query->select([
                    'monitoring_response_results.id',
                    'monitoring_response_results.monitoring_id',
                    'monitoring_response_results.status',
                    'monitoring_response_results.http_status_code',
                    'monitoring_response_results.server_health_metrics',
                    'monitoring_response_results.vital_values',
                    'monitoring_response_results.response_time',
                    'monitoring_response_results.created_at',
                    'monitoring_response_results.updated_at',
                ]),
                'latestIncident' => fn ($query) => $query->select([
                    'incidents.id',
                    'incidents.monitoring_id',
                    'incidents.down_at',
                    'incidents.up_at',
                ]),
                'groups:id,name',
                'tags:id,name,color',
            ])
            ->orderBy('name');
    }

    /**
     * @return list<string>
     */
    private function columns(): array
    {
        return [
            'id',
            'user_id',
            'team_id',
            'name',
            'target',
            'type',
            'keyword',
            'response_time_degradation_percent',
            'status',
            'expected_http_statuses',
            'dns_expected_values',
            'server_health_cpu_threshold_percent',
            'server_health_ram_threshold_percent',
            'server_health_storage_threshold_percent',
            'server_health_load_threshold_per_cpu',
            'maintenance_from',
            'maintenance_until',
            'check_interval_minutes',
            'heartbeat_interval_minutes',
            'heartbeat_grace_minutes',
        ];
    }
}
