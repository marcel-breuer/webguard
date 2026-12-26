<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\MonitoringAvailabilityPayload;
use App\Models\Monitoring;
use App\Services\Availability\AggregatedAvailabilityCalculator;
use App\Services\Availability\AvailabilityIncidentCounter;
use App\Services\Availability\AvailabilityPayloadFactory;
use App\Services\Availability\AvailabilityTrackingStart;
use App\Services\Availability\RawAvailabilityCalculator;
use App\Services\Availability\RollingRangeAvailabilityCalculator;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/**
 * Entry point for uptime and downtime figures; delegates to the calculators in `App\Services\Availability`.
 */
class MonitoringAvailabilityService
{
    public function __construct(
        private readonly RawAvailabilityCalculator $rawAvailabilityCalculator,
        private readonly AggregatedAvailabilityCalculator $aggregatedAvailabilityCalculator,
        private readonly RollingRangeAvailabilityCalculator $rollingRangeAvailabilityCalculator,
        private readonly AvailabilityIncidentCounter $availabilityIncidentCounter,
        private readonly AvailabilityPayloadFactory $availabilityPayloadFactory,
        private readonly AvailabilityTrackingStart $availabilityTrackingStart,
    ) {}

    public function getUptimeDowntime(
        Monitoring $monitoring,
        Carbon $startDate,
        Carbon $endDate,
        bool $loadAggregatedData = false,
        bool $includeIntradayRawData = true,
        ?Carbon $trackingStartedAt = null
    ): MonitoringAvailabilityPayload {
        $startDate = $startDate->copy();
        $endDate = $endDate->copy();

        if ($endDate->isFuture()) {
            $endDate = Date::now();
        }

        if ($startDate->gt($endDate)) {
            return $this->availabilityPayloadFactory->empty($startDate, $endDate, null);
        }

        if ($loadAggregatedData) {
            return $this->aggregatedAvailabilityCalculator->calculate($monitoring, $startDate, $endDate, $includeIntradayRawData);
        }

        return $this->rawAvailabilityCalculator->calculate($monitoring, $startDate, $endDate, trackingStartedAt: $trackingStartedAt);
    }

    /**
     * @param  array<int, int>  $days
     * @return array<string, MonitoringAvailabilityPayload>
     */
    public function getUptimeDowntimesForRanges(
        Monitoring $monitoring,
        array $days,
        bool $includeIntradayRawData = true
    ): array {
        $normalizedDays = collect($days)
            ->filter(static fn (int $day): bool => $day > 0)
            ->unique()
            ->sort()
            ->values();

        if ($normalizedDays->isEmpty()) {
            return [];
        }

        $now = Date::now();
        $endDate = $now->copy()->endOfDay();
        /** @var Carbon $createdAt */
        $createdAt = $monitoring->created_at;
        $requiresRawFallback = $normalizedDays->contains(static fn (int $day): bool => $day <= 1)
            || $createdAt->diffInDays($now) < 1;

        if ($requiresRawFallback) {
            return $normalizedDays
                ->mapWithKeys(function (int $day) use ($monitoring, $createdAt, $now, $endDate): array {
                    $startDate = $now->copy()->subDays($day)->startOfDay();
                    $loadAggregatedData = $day > 1;
                    $includeIntradayRawData = $day <= 1;

                    if ($createdAt->diffInDays($now) < 1) {
                        $loadAggregatedData = false;
                    }

                    return [
                        (string) $day => $this->getUptimeDowntime(
                            $monitoring,
                            $startDate,
                            $endDate,
                            $loadAggregatedData,
                            $includeIntradayRawData
                        ),
                    ];
                })
                ->all();
        }

        return $this->rollingRangeAvailabilityCalculator->calculate($monitoring, $normalizedDays, $now, $includeIntradayRawData);
    }

    /**
     * getUptimeDowntimesForRanges() for a collection, with a fixed number of queries per range.
     *
     * @param  Collection<int, Monitoring>  $monitorings
     * @param  array<int, int>  $days
     * @return array<string, array<array-key, MonitoringAvailabilityPayload>> keyed by monitoring ID, then by days
     */
    public function getUptimeDowntimesForRangesMany(Collection $monitorings, array $days): array
    {
        $normalizedDays = collect($days)->filter(static fn (int $day): bool => $day > 0)->unique()->sort()->values();
        if ($normalizedDays->isEmpty()) {
            return [];
        }

        $now = Date::now();
        if ($normalizedDays->contains(static fn (int $day): bool => $day <= 1)) {
            $trackingStarts = $this->availabilityTrackingStart->fromResponsesFor($monitorings);
            /** @var Collection<int, Monitoring> $young */
            $young = collect();
            /** @var Collection<int, Monitoring> $established */
            $established = collect();

            foreach ($monitorings as $monitoring) {
                /** @var Carbon $createdAt */
                $createdAt = $monitoring->created_at;

                ($createdAt->diffInDays($now) < 1 ? $young : $established)->push($monitoring);
            }
            $results = [];

            foreach ($normalizedDays as $day) {
                $startDate = $now->copy()->subDays($day)->startOfDay();
                $endDate = $now->copy();
                $raw = $this->rawAvailabilityCalculator->calculateEach(
                    $day <= 1 ? $monitorings : $young,
                    $startDate,
                    $endDate,
                    $trackingStarts
                );
                $aggregated = $day <= 1
                    ? []
                    : $this->aggregatedAvailabilityCalculator->calculateForMany(
                        $established,
                        $startDate,
                        $endDate,
                        true
                    );

                foreach ($raw + $aggregated as $monitoringId => $payload) {
                    $results[$monitoringId][(string) $day] = $payload;
                }
            }

            return $results;
        }

        $trackingStarts = $this->availabilityTrackingStart->fromResponsesFor($monitorings);
        /** @var Collection<int, Monitoring> $young */
        $young = collect();
        /** @var Collection<int, Monitoring> $established */
        $established = collect();

        foreach ($monitorings as $monitoring) {
            /** @var Carbon $createdAt */
            $createdAt = $monitoring->created_at;

            ($createdAt->diffInDays($now) < 1 ? $young : $established)->push($monitoring);
        }
        $results = [];

        foreach ($normalizedDays as $day) {
            $startDate = $now->copy()->subDays($day)->startOfDay();
            $endDate = $now->copy();
            $raw = $this->rawAvailabilityCalculator->calculateEach(
                $day <= 1 ? $monitorings : $young,
                $startDate,
                $endDate,
                $trackingStarts
            );
            $aggregated = $day <= 1
                ? []
                : $this->aggregatedAvailabilityCalculator->calculateForManyWithIntraday(
                    $established,
                    $startDate,
                    $endDate,
                    $trackingStarts
                );

            foreach ($raw + $aggregated as $monitoringId => $payload) {
                $results[$monitoringId][(string) $day] = $payload;
            }
        }

        return $results;
    }

    /**
     * Return raw uptime data for a shared time range without per-monitoring history lookups.
     *
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array<string, MonitoringAvailabilityPayload>
     */
    public function getRawUptimeDowntimesForMany(Collection $monitorings, Carbon $startDate, Carbon $endDate): array
    {
        return $this->rawAvailabilityCalculator->calculateEach(
            $monitorings,
            $startDate->copy(),
            $endDate->copy(),
            $this->availabilityTrackingStart->fromResponsesFor($monitorings)
        );
    }

    public function countIncidents(Monitoring $monitoring, Carbon $startDate, Carbon $endDate): int
    {
        return $this->availabilityIncidentCounter->countStartedBetween($monitoring, $startDate, $endDate);
    }

    /**
     * Sum current raw availability for a collection without per-monitoring history lookups.
     *
     * @param  Collection<int, Monitoring>  $monitorings
     */
    public function getCombinedRawUptimeDowntime(Collection $monitorings, Carbon $startDate, Carbon $endDate): MonitoringAvailabilityPayload
    {
        return $this->rawAvailabilityCalculator->calculateForMany($monitorings, $startDate, $endDate);
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array<string, MonitoringAvailabilityPayload>
     */
    public function getAggregatedUptimeDowntimeForMany(Collection $monitorings, Carbon $startDate, Carbon $endDate): array
    {
        return $this->aggregatedAvailabilityCalculator->calculateForMany($monitorings, $startDate, $endDate);
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array<string, int>
     */
    public function countOverlappingIncidentsFor(Collection $monitorings, Carbon $startDate, Carbon $endDate): array
    {
        return $this->availabilityIncidentCounter->countOverlappingFor($monitorings, $startDate, $endDate);
    }

    public function getAggregatedIncidentsCount(
        Monitoring $monitoring,
        Carbon $startDate,
        Carbon $endDate,
        bool $includeIntradayRawData = true
    ): int {
        $startDate = $startDate->copy()->startOfDay();
        $endDate = $endDate->copy()->endOfDay();

        if ($endDate->isFuture()) {
            $endDate = Date::now();
        }

        if ($startDate->gt($endDate)) {
            return 0;
        }

        if (! $includeIntradayRawData) {
            $endDate = $endDate->min(Date::today()->subDay()->endOfDay());
        }

        return $this->availabilityIncidentCounter->countOverlapping($monitoring, $startDate, $endDate);
    }
}
