<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Data\MonitoringAvailabilityPayload;
use App\Models\Monitoring;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;

/**
 * Sums pre-aggregated daily results and adds raw data for the current day.
 */
class AggregatedAvailabilityCalculator
{
    public function __construct(
        private readonly RawAvailabilityCalculator $rawAvailabilityCalculator,
        private readonly AvailabilityPayloadFactory $availabilityPayloadFactory,
        private readonly AvailabilityIncidentCounter $availabilityIncidentCounter,
        private readonly AvailabilityTrackingStart $availabilityTrackingStart,
    ) {}

    public function calculate(
        Monitoring $monitoring,
        Carbon $startDate,
        Carbon $endDate,
        bool $includeIntradayRawData = true
    ): MonitoringAvailabilityPayload {
        $trackingStartedAt = $includeIntradayRawData
            ? $this->availabilityTrackingStart->fromResponses($monitoring)
            : $this->availabilityTrackingStart->fromDailyResults($monitoring);

        if (! $trackingStartedAt || $trackingStartedAt->gt($endDate)) {
            return $this->availabilityPayloadFactory->empty($startDate, $endDate, $trackingStartedAt);
        }

        $uptimeMinutes = 0;
        $downtimeMinutes = 0;
        $unknownMinutes = 0;
        $uptimeTotal = 0;
        $downtimeTotal = 0;
        $unknownTotal = 0;

        $today = Date::today();
        $historicalEndDate = $includeIntradayRawData
            ? $endDate->copy()->min($today->copy()->subDay()->endOfDay())
            : $endDate->copy();

        if ($startDate->lte($historicalEndDate)) {
            $aggregatedData = $monitoring->dailyResults()
                ->whereBetween('date', [$startDate->toDateString(), $historicalEndDate->toDateString()])
                ->selectRaw('
                    SUM(uptime_minutes) as uptime_minutes,
                    SUM(downtime_minutes) as downtime_minutes,
                    SUM(unknown_minutes) as unknown_minutes,
                    SUM(uptime_total) as uptime_total,
                    SUM(downtime_total) as downtime_total,
                    SUM(unknown_total) as unknown_total
                ')
                ->first();

            $uptimeMinutes += (int) ($aggregatedData->uptime_minutes ?? 0);
            $downtimeMinutes += (int) ($aggregatedData->downtime_minutes ?? 0);
            $unknownMinutes += (int) ($aggregatedData->unknown_minutes ?? 0);
            $uptimeTotal += (int) ($aggregatedData->uptime_total ?? 0);
            $downtimeTotal += (int) ($aggregatedData->downtime_total ?? 0);
            $unknownTotal += (int) ($aggregatedData->unknown_total ?? 0);
        }

        if ($includeIntradayRawData && $endDate->gte($today)) {
            $liveStartDate = $startDate->copy()->max($today);
            $liveUptimeDowntime = $this->rawAvailabilityCalculator->calculate($monitoring, $liveStartDate, $endDate);

            $uptimeMinutes += $liveUptimeDowntime->uptime->minutes;
            $downtimeMinutes += $liveUptimeDowntime->downtime->minutes;
            $unknownMinutes += $liveUptimeDowntime->unknown->minutes;
            $uptimeTotal += $liveUptimeDowntime->uptime->total;
            $downtimeTotal += $liveUptimeDowntime->downtime->total;
            $unknownTotal += $liveUptimeDowntime->unknown->total;
        }

        $incidentsCount = $this->availabilityIncidentCounter->countOverlapping($monitoring, $startDate, $endDate);

        return $this->availabilityPayloadFactory->build(
            $startDate,
            $endDate,
            $trackingStartedAt,
            $uptimeMinutes,
            $downtimeMinutes,
            $unknownMinutes,
            $uptimeTotal,
            $downtimeTotal,
            $unknownTotal,
            $incidentsCount
        );
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array<string, MonitoringAvailabilityPayload>
     */
    public function calculateForMany(Collection $monitorings, Carbon $startDate, Carbon $endDate, bool $includeIncidentCounts = false): array
    {
        $ids = $monitorings->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $trackingStarts = $this->availabilityTrackingStart->fromDailyResultsFor($monitorings);
        $daily = DB::table('monitoring_daily_results')
            ->whereIn('monitoring_id', $ids)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->selectRaw('monitoring_id, SUM(uptime_minutes) as uptime_minutes, SUM(downtime_minutes) as downtime_minutes, SUM(unknown_minutes) as unknown_minutes, SUM(uptime_total) as uptime_total, SUM(downtime_total) as downtime_total, SUM(unknown_total) as unknown_total')
            ->groupBy('monitoring_id')
            ->get()
            ->keyBy(static fn (object $row): string => (string) $row->monitoring_id);
        $incidentCounts = $includeIncidentCounts
            ? $this->availabilityIncidentCounter->countOverlappingFor($monitorings, $startDate, $endDate)
            : [];

        return $monitorings->mapWithKeys(function (Monitoring $monitoring) use ($trackingStarts, $daily, $incidentCounts, $startDate, $endDate): array {
            $trackingStartedAt = $trackingStarts[$monitoring->id] ?? null;
            if ($trackingStartedAt === null || $trackingStartedAt->gt($endDate)) {
                return [$monitoring->id => $this->availabilityPayloadFactory->empty($startDate, $endDate, $trackingStartedAt)];
            }

            $aggregated = $daily->get($monitoring->id);

            return [$monitoring->id => $this->availabilityPayloadFactory->build(
                $startDate,
                $endDate,
                $trackingStartedAt,
                (int) ($aggregated->uptime_minutes ?? 0),
                (int) ($aggregated->downtime_minutes ?? 0),
                (int) ($aggregated->unknown_minutes ?? 0),
                (int) ($aggregated->uptime_total ?? 0),
                (int) ($aggregated->downtime_total ?? 0),
                (int) ($aggregated->unknown_total ?? 0),
                $incidentCounts[$monitoring->id] ?? 0,
            )];
        })->all();
    }
}
