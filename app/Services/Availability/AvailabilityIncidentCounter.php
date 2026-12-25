<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Models\Incident;
use App\Models\Monitoring;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Counts incidents of a monitoring that overlap a date range.
 */
class AvailabilityIncidentCounter
{
    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array<string, int>
     */
    public function countOverlappingFor(Collection $monitorings, Carbon $startDate, Carbon $endDate): array
    {
        return DB::table((new Incident)->getTable())
            ->whereIn('monitoring_id', $monitorings->pluck('id')->all())
            ->where('down_at', '<=', $endDate)
            ->where(static fn (Builder $builder) => $builder->where('up_at', '>=', $startDate)->orWhereNull('up_at'))
            ->selectRaw('monitoring_id, COUNT(*) as incident_count')
            ->groupBy('monitoring_id')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->monitoring_id => (int) $row->incident_count])
            ->all();
    }

    /**
     * countOverlapping() for monitorings whose ranges share the end but not the start.
     *
     * @param  non-empty-array<string, Carbon>  $startDates  keyed by monitoring ID
     * @return array<string, int>
     */
    public function countOverlappingSince(array $startDates, Carbon $endDate): array
    {
        $earliest = min($startDates);
        $counts = [];

        DB::table((new Incident)->getTable())
            ->whereIn('monitoring_id', array_keys($startDates))
            ->where('down_at', '<=', $endDate)
            ->where(static fn (Builder $builder) => $builder->where('up_at', '>=', $earliest)->orWhereNull('up_at'))
            ->get(['monitoring_id', 'up_at'])
            ->each(static function (object $row) use ($startDates, &$counts): void {
                $id = (string) $row->monitoring_id;
                if ($row->up_at === null || $row->up_at >= $startDates[$id]->toDateTimeString()) {
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                }
            });

        return $counts;
    }

    public function countStartedBetween(Monitoring $monitoring, Carbon $startDate, Carbon $endDate): int
    {
        return (int) $monitoring->incidents()
            ->whereBetween('down_at', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()])
            ->count();
    }

    public function countOverlapping(Monitoring $monitoring, Carbon $startDate, Carbon $endDate): int
    {
        return (int) $monitoring->incidents()
            ->where('down_at', '<=', $endDate)
            ->where(function (Builder $builder) use ($startDate) {
                $builder->where('up_at', '>=', $startDate)
                    ->orWhereNull('up_at');
            })
            ->count();
    }

    /**
     * @return Collection<int, Incident>
     */
    public function overlapping(Monitoring $monitoring, Carbon $startDate, Carbon $endDate): Collection
    {
        return $monitoring->incidents()
            ->where('down_at', '<=', $endDate)
            ->where(function (Builder $builder) use ($startDate): void {
                $builder->where('up_at', '>=', $startDate)
                    ->orWhereNull('up_at');
            })
            ->get(['down_at', 'up_at']);
    }

    /**
     * @param  Collection<int, Incident>  $incidents
     */
    public function countOverlappingIn(Collection $incidents, Carbon $startDate, Carbon $endDate): int
    {
        return $incidents
            ->filter(function (Incident $incident) use ($startDate, $endDate): bool {
                return $incident->down_at->lte($endDate)
                    && ($incident->up_at === null || $incident->up_at->gte($startDate));
            })
            ->count();
    }
}
