<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\MonitoringUptimeCalendarDayPayload;
use App\Data\MonitoringUptimeCalendarMonthPayload;
use App\Data\MonitoringUptimeCalendarPayload;
use App\Enums\StatusPageComponentSource;
use App\Models\Monitoring;
use App\Models\MonitoringDailyResult;
use App\Models\StatusPage;
use App\Models\StatusPageComponent;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

final class StatusPageUptimeCalendarService
{
    public const LOOKBACK_DAYS = 30;

    public const DETAIL_LOOKBACK_DAYS = 90;

    public function __construct(private readonly MonitoringAvailabilityService $monitoringAvailabilityService) {}

    public function getLast30Days(StatusPage $statusPage): MonitoringUptimeCalendarPayload
    {
        $statusPage->loadMissing([
            'components.monitorings' => fn ($query) => $query->withoutGlobalScope('user'),
            'components.monitoringGroup.monitorings' => fn ($query) => $query->withoutGlobalScope('user'),
        ]);

        $monitorings = $statusPage->components
            ->flatMap(fn (StatusPageComponent $statusPageComponent): Collection => $this->componentMonitorings($statusPageComponent))
            ->unique('id')
            ->values();
        $monitoringIds = $monitorings->pluck('id');

        $endDate = Date::now()->endOfDay();
        $startDate = $endDate->copy()->subDays(self::LOOKBACK_DAYS - 1)->startOfDay();

        $historicalData = MonitoringDailyResult::query()
            ->whereIn('monitoring_id', $monitoringIds->all())
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->select(['monitoring_id', 'date', 'uptime_minutes', 'downtime_minutes'])
            ->get()
            ->groupBy(fn (MonitoringDailyResult $monitoringDailyResult): string => Date::parse($monitoringDailyResult->date)->toDateString());

        $dailyUptimeData = [];
        $monthlyMinutes = [];
        $today = Date::now()->startOfDay();
        $currentDayAvailability = $today->betweenIncluded($startDate, $endDate)
            ? $this->monitoringAvailabilityService->getCombinedRawUptimeDowntime($monitorings, $today, Date::now())
            : null;
        $carbonPeriod = CarbonPeriod::create($startDate->copy()->startOfMonth(), '1 month', $endDate->copy()->endOfMonth());

        foreach ($carbonPeriod as $monthDate) {
            $monthYear = $monthDate->format('Y-m');
            $monthDays = [];
            $monthlyMinutes[$monthYear] = [
                'uptime_minutes' => 0,
                'downtime_minutes' => 0,
            ];

            for ($day = 1; $day <= $monthDate->daysInMonth; $day++) {
                $currentDay = $monthDate->copy()->setDay($day)->startOfDay();
                $dateString = $currentDay->toDateString();
                $uptimeMinutes = 0;
                $downtimeMinutes = 0;

                if ($currentDay->between($startDate, $endDate)) {
                    $results = $historicalData->get($dateString, collect());
                    $uptimeMinutes = (int) $results->sum('uptime_minutes');
                    $downtimeMinutes = (int) $results->sum('downtime_minutes');
                }

                if ($currentDay->isSameDay($today)) {
                    $uptimeMinutes = $currentDayAvailability?->uptime->minutes ?? 0;
                    $downtimeMinutes = $currentDayAvailability?->downtime->minutes ?? 0;
                }

                $trackedMinutes = $uptimeMinutes + $downtimeMinutes;
                $uptimePercentage = $trackedMinutes > 0
                    ? ($uptimeMinutes / $trackedMinutes) * 100
                    : null;

                $monthlyMinutes[$monthYear]['uptime_minutes'] += $uptimeMinutes;
                $monthlyMinutes[$monthYear]['downtime_minutes'] += $downtimeMinutes;

                $monthDays[] = new MonitoringUptimeCalendarDayPayload(
                    date: $currentDay->toIso8601String(),
                    uptimePercentage: $uptimePercentage
                );
            }

            $dailyUptimeData[$monthYear] = collect($monthDays);
        }

        $months = collect($dailyUptimeData)
            ->mapWithKeys(function (Collection $days, string $monthYear) use ($monthlyMinutes): array {
                $uptimeMinutes = $monthlyMinutes[$monthYear]['uptime_minutes'] ?? 0;
                $downtimeMinutes = $monthlyMinutes[$monthYear]['downtime_minutes'] ?? 0;
                $totalTrackedMinutes = $uptimeMinutes + $downtimeMinutes;

                return [
                    $monthYear => new MonitoringUptimeCalendarMonthPayload(
                        days: $days,
                        monthlyAverageUptime: $totalTrackedMinutes > 0
                            ? ($uptimeMinutes / $totalTrackedMinutes) * 100
                            : null
                    ),
                ];
            });

        return new MonitoringUptimeCalendarPayload($months);
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array<string, list<array{date: string, uptime_percentage: float|null}>>
     */
    public function getDailyForMonitorings(Collection $monitorings, int $days = self::DETAIL_LOOKBACK_DAYS): array
    {
        if ($monitorings->isEmpty()) {
            return [];
        }

        $days = max(1, $days);
        $now = Date::now();
        $today = $now->copy()->startOfDay();
        $startDate = $today->copy()->subDays($days - 1);
        $historicalEndDate = $today->copy()->subDay();
        $historicalData = $startDate->lte($historicalEndDate)
            ? MonitoringDailyResult::query()
                ->whereIn('monitoring_id', $monitorings->pluck('id')->all())
                ->where('date', '>=', $startDate->toDateString())
                ->where('date', '<', $historicalEndDate->copy()->addDay()->toDateString())
                ->select(['monitoring_id', 'date', 'uptime_minutes', 'downtime_minutes'])
                ->get()
                ->keyBy(fn (MonitoringDailyResult $result): string => $result->monitoring_id . '|' . Date::parse($result->date)->toDateString())
            : collect();
        $todayAvailability = $this->monitoringAvailabilityService->getRawUptimeDowntimesForMany($monitorings, $today, $now);

        return $monitorings->mapWithKeys(function (Monitoring $monitoring) use ($days, $startDate, $today, $historicalData, $todayAvailability): array {
            $monitoringId = (string) $monitoring->id;
            $daily = [];

            for ($offset = 0; $offset < $days; $offset++) {
                $currentDay = $startDate->copy()->addDays($offset);
                $date = $currentDay->toDateString();

                if ($currentDay->isSameDay($today)) {
                    $availability = $todayAvailability[$monitoringId] ?? null;
                    $uptimeMinutes = $availability?->uptime->minutes ?? 0;
                    $downtimeMinutes = $availability?->downtime->minutes ?? 0;
                } else {
                    $result = $historicalData->get($monitoringId . '|' . $date);
                    $uptimeMinutes = $result === null ? 0 : (int) $result->uptime_minutes;
                    $downtimeMinutes = $result === null ? 0 : (int) $result->downtime_minutes;
                }

                $trackedMinutes = $uptimeMinutes + $downtimeMinutes;
                $daily[] = [
                    'date' => $date,
                    'uptime_percentage' => $trackedMinutes > 0 ? ($uptimeMinutes / $trackedMinutes) * 100 : null,
                ];
            }

            return [$monitoringId => $daily];
        })->all();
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
}
