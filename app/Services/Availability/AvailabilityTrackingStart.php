<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\MonitoringResponseArchived;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Determines when tracking of a monitoring began.
 */
class AvailabilityTrackingStart
{
    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array<string, Carbon>
     */
    public function fromResponsesFor(Collection $monitorings): array
    {
        $ids = $monitorings->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $starts = collect();
        foreach ([new MonitoringResponseArchived, new MonitoringResponse] as $response) {
            DB::table($response->getTable())
                ->whereIn('monitoring_id', $ids)
                ->selectRaw('monitoring_id, MIN(created_at) as created_at')
                ->groupBy('monitoring_id')
                ->get()
                ->each(static function (object $row) use ($starts): void {
                    $current = $starts->get((string) $row->monitoring_id);
                    if ($current === null || $row->created_at < $current) {
                        $starts->put((string) $row->monitoring_id, $row->created_at);
                    }
                });
        }

        return $starts->map(fn (string $date): Carbon => Date::parse($date))->all();
    }

    public function fromResponses(Monitoring $monitoring): ?Carbon
    {
        $trackingStartedAt = collect([
            DB::table((new MonitoringResponseArchived())->getTable())->where('monitoring_id', $monitoring->getKey())->min('created_at'),
            DB::table((new MonitoringResponse())->getTable())->where('monitoring_id', $monitoring->getKey())->min('created_at'),
        ])->filter()->map(fn ($date): Carbon => Date::parse($date))->sort()->first();

        return $trackingStartedAt instanceof Carbon ? $trackingStartedAt : null;
    }

    public function fromDailyResults(Monitoring $monitoring): ?Carbon
    {
        $trackingStartedAt = $monitoring->dailyResults()->min('date');

        if (! $trackingStartedAt) {
            return null;
        }

        return Date::parse($trackingStartedAt)->startOfDay();
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array<string, Carbon>
     */
    public function fromDailyResultsFor(Collection $monitorings): array
    {
        return DB::table('monitoring_daily_results')
            ->whereIn('monitoring_id', $monitorings->pluck('id')->all())
            ->selectRaw('monitoring_id, MIN(date) as date')
            ->groupBy('monitoring_id')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->monitoring_id => Date::parse($row->date)->startOfDay()])
            ->all();
    }
}
