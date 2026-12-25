<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MaintenanceWindowRecurrence;
use App\Models\MaintenanceWindow;
use App\Models\Monitoring;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;

final class MaintenanceWindowService
{
    /**
     * Load recurring windows for a batch of monitorings so status payloads do not query once per monitoring.
     *
     * @param  Collection<int, Monitoring>  $monitorings
     */
    public function loadForMonitorings(Collection $monitorings, ?string $monitoringGroupId = null): void
    {
        if ($monitorings->isEmpty()) {
            return;
        }

        $ids = $monitorings->pluck('id')->all();
        $groupsByMonitoring = $monitoringGroupId === null
            ? DB::table('monitoring_group_monitoring')
                ->whereIn('monitoring_id', $ids)
                ->get(['monitoring_id', 'monitoring_group_id'])
                ->groupBy('monitoring_id')
                ->map(static fn (Collection $rows): array => $rows->pluck('monitoring_group_id')->all())
            : collect($ids)->mapWithKeys(static fn (mixed $id): array => [(string) $id => [$monitoringGroupId]]);
        $groupIds = $monitoringGroupId === null
            ? $groupsByMonitoring->flatten()->unique()->values()->all()
            : [$monitoringGroupId];
        $windows = MaintenanceWindow::query()
            ->enabled()
            ->where(static fn ($query) => $query
                ->whereIn('monitoring_id', $ids)
                ->when($groupIds !== [], static fn ($query) => $query->orWhereIn('monitoring_group_id', $groupIds)))
            ->get();

        // Indexed once: filtering all windows per monitoring is quadratic for large accounts.
        $byMonitoring = [];
        $byGroup = [];
        foreach ($windows as $position => $window) {
            if ($window->monitoring_id !== null) {
                $byMonitoring[$window->monitoring_id][$position] = $window;
            }

            if ($window->monitoring_group_id !== null) {
                $byGroup[$window->monitoring_group_id][$position] = $window;
            }
        }

        foreach ($monitorings as $monitoring) {
            $own = $byMonitoring[$monitoring->id] ?? [];
            foreach ($groupsByMonitoring->get($monitoring->id, []) as $groupId) {
                $own += $byGroup[$groupId] ?? [];
            }

            ksort($own);
            $monitoring->setRelation('recurringMaintenanceWindows', new EloquentCollection(array_values($own)));
        }
    }

    /**
     * @return array{starts_at: CarbonInterface, ends_at: CarbonInterface, active: bool, recurring: bool}|null
     */
    public function currentOrUpcoming(Monitoring $monitoring, ?CarbonInterface $at = null): ?array
    {
        $at ??= Date::now();
        $windows = $this->recurringWindows($monitoring)
            ->map(fn (MaintenanceWindow $maintenanceWindow): ?array => $this->resolveOccurrence($maintenanceWindow, $at))
            ->filter()
            ->sortBy(fn (array $window): int => $window['active'] ? 0 : $window['starts_at']->getTimestamp());

        return $windows->first();
    }

    public function isUnderMaintenance(Monitoring $monitoring, ?CarbonInterface $at = null): bool
    {
        $window = $this->currentOrUpcoming($monitoring, $at);

        return $window !== null && $window['active'];
    }

    /**
     * @return array{starts_at: CarbonInterface, ends_at: CarbonInterface, active: bool, recurring: bool}|null
     */
    public function occurrence(MaintenanceWindow $maintenanceWindow, ?CarbonInterface $at = null): ?array
    {
        if (! $maintenanceWindow->enabled) {
            return null;
        }

        return $this->resolveOccurrence($maintenanceWindow, $at ?? Date::now());
    }

    /**
     * @return Collection<int, MaintenanceWindow>
     */
    private function recurringWindows(Monitoring $monitoring): Collection
    {
        if ($monitoring->relationLoaded('recurringMaintenanceWindows')) {
            return $monitoring->getRelation('recurringMaintenanceWindows');
        }

        if (array_key_exists('has_enabled_maintenance_windows', $monitoring->getAttributes())
            && ! $monitoring->has_enabled_maintenance_windows) {
            return collect();
        }

        return MaintenanceWindow::query()
            ->enabled()
            ->where(function ($query) use ($monitoring): void {
                $query
                    ->where('monitoring_id', $monitoring->getKey())
                    ->orWhereHas('monitoringGroup.monitorings', fn ($query) => $query->whereKey($monitoring->getKey()));
            })
            ->get();
    }

    /**
     * @return array{starts_at: CarbonInterface, ends_at: CarbonInterface, active: bool, recurring: bool}|null
     */
    private function resolveOccurrence(MaintenanceWindow $maintenanceWindow, CarbonInterface $at): ?array
    {
        $timezone = $maintenanceWindow->timezone;
        $anchor = $maintenanceWindow->starts_at->copy()->setTimezone($timezone);
        $reference = $at->copy()->setTimezone($timezone);

        if ($reference->lt($anchor)) {
            $startsAt = $anchor;
        } else {
            $startsAt = match ($maintenanceWindow->recurrence) {
                MaintenanceWindowRecurrence::WEEKLY => $anchor->copy()->addWeeks(
                    intdiv((int) $anchor->diffInDays($reference), 7)
                ),
                MaintenanceWindowRecurrence::MONTHLY => $anchor->copy()->addMonthsNoOverflow(
                    (($reference->year - $anchor->year) * 12) + ($reference->month - $anchor->month)
                ),
            };

            $endsAt = $startsAt->copy()->addMinutes($maintenanceWindow->duration_minutes);

            if ($endsAt->lt($reference)) {
                $startsAt = match ($maintenanceWindow->recurrence) {
                    MaintenanceWindowRecurrence::WEEKLY => $startsAt->copy()->addWeek(),
                    MaintenanceWindowRecurrence::MONTHLY => $startsAt->copy()->addMonthNoOverflow(),
                };
            }
        }

        if ($maintenanceWindow->repeat_until && $startsAt->gt($maintenanceWindow->repeat_until->copy()->setTimezone($timezone))) {
            return null;
        }

        $endsAt = $startsAt->copy()->addMinutes($maintenanceWindow->duration_minutes);

        return [
            'starts_at' => $startsAt->copy()->setTimezone(Date::now()->getTimezone()),
            'ends_at' => $endsAt->copy()->setTimezone(Date::now()->getTimezone()),
            'active' => $startsAt->lte($reference) && $endsAt->gte($reference),
            'recurring' => true,
        ];
    }
}
