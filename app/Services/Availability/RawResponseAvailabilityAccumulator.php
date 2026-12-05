<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Enums\MonitoringStatus;
use App\Models\Monitoring;
use App\Services\MonitoringHealthEvaluator;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Collection;

/**
 * Accumulates status durations from ordered raw response rows without hydrating models.
 */
final class RawResponseAvailabilityAccumulator
{
    private readonly DateTimeZone $timezone;

    public function __construct(private readonly MonitoringHealthEvaluator $monitoringHealthEvaluator)
    {
        $this->timezone = new DateTimeZone((string) config('app.timezone'));
    }

    /**
     * @param  iterable<object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}>  $responses  Ordered by monitoring_id, created_at, then id.
     * @param  Collection<string, Monitoring>  $monitoringsById
     * @param  array<string, object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}>  $responsesAtStart
     * @param  array<string, int>  $startTimestampsByMonitoring
     * @return array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int,uptime_total:int,downtime_total:int,unknown_total:int}
     */
    public function accumulate(
        iterable $responses,
        Collection $monitoringsById,
        int $startTimestamp,
        int $endTimestamp,
        array $responsesAtStart = [],
        bool $includeEmptyMonitorings = false,
        bool $attributeBeforeFirstResponse = false,
        array $startTimestampsByMonitoring = [],
    ): array {
        $totals = [
            'uptime_minutes' => 0,
            'downtime_minutes' => 0,
            'unknown_minutes' => 0,
            'uptime_total' => 0,
            'downtime_total' => 0,
            'unknown_total' => 0,
        ];
        $currentMonitoringId = null;
        $cursor = null;
        $status = null;
        /** @var array<string, array<string, MonitoringStatus>> $statusCache */
        $statusCache = [];
        $processedMonitorings = [];

        foreach ($responses as $response) {
            $monitoringId = (string) $response->monitoring_id;

            if ($currentMonitoringId !== $monitoringId) {
                if ($cursor !== null) {
                    $this->addSegment($status, $cursor, $endTimestamp, $totals);
                }

                $currentMonitoringId = $monitoringId;
                $processedMonitorings[$monitoringId] = true;
                $monitoringStart = $startTimestampsByMonitoring[$monitoringId] ?? $startTimestamp;
                $cursor = $attributeBeforeFirstResponse || isset($responsesAtStart[$monitoringId])
                    ? $monitoringStart
                    : null;
                $status = isset($responsesAtStart[$monitoringId])
                    ? $this->status($monitoringsById->get($monitoringId), $responsesAtStart[$monitoringId], $statusCache)
                    : null;
            }

            $monitoring = $monitoringsById->get($monitoringId);
            if (! $monitoring instanceof Monitoring) {
                continue;
            }

            $responseTimestamp = (new DateTimeImmutable($response->created_at, $this->timezone))->getTimestamp();
            if ($cursor !== null) {
                $this->addSegment($status, $cursor, $responseTimestamp, $totals);
            }
            $cursor = $responseTimestamp;
            $status = $this->status($monitoring, $response, $statusCache);
            $this->addStatusTotal($status, $totals);
        }

        if ($cursor !== null) {
            $this->addSegment($status, $cursor, $endTimestamp, $totals);
        }

        if ($includeEmptyMonitorings) {
            foreach ($monitoringsById as $monitoringId => $monitoring) {
                if (isset($processedMonitorings[(string) $monitoringId])) {
                    continue;
                }

                $status = isset($responsesAtStart[(string) $monitoringId])
                    ? $this->status($monitoring, $responsesAtStart[(string) $monitoringId], $statusCache)
                    : null;
                $this->addSegment($status, $startTimestampsByMonitoring[(string) $monitoringId] ?? $startTimestamp, $endTimestamp, $totals);
            }
        }

        return $totals;
    }

    /**
     * @param  object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}  $response
     * @param  array<string, array<string, MonitoringStatus>>  $statusCache
     */
    private function status(
        ?Monitoring $monitoring,
        object $response,
        array &$statusCache,
    ): ?MonitoringStatus {
        if (! $monitoring) {
            return null;
        }

        $status = $response->status ?? null;
        $httpStatusCode = $response->http_status_code === null ? null : (int) $response->http_status_code;
        $serverHealthMetrics = $response->server_health_metrics === null ? null : json_decode($response->server_health_metrics, true);
        $vitalValues = $response->vital_values === null ? null : json_decode($response->vital_values, true);
        $monitoringStatus = MonitoringStatus::tryFrom((string) $status);
        $key = $this->monitoringHealthEvaluator->memoKey(
            $monitoring,
            $monitoringStatus,
            $httpStatusCode,
            $serverHealthMetrics,
            $vitalValues,
        );

        if (isset($statusCache[$monitoring->id][$key])) {
            return $statusCache[$monitoring->id][$key];
        }

        return $statusCache[$monitoring->id][$key] = $this->monitoringHealthEvaluator->availabilityFromValues(
            $monitoring,
            $monitoringStatus,
            $httpStatusCode,
            $serverHealthMetrics,
            $vitalValues,
        );
    }

    /** @param array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int,uptime_total:int,downtime_total:int,unknown_total:int} $totals */
    private function addSegment(?MonitoringStatus $status, int $from, int $to, array &$totals): void
    {
        $minutes = intdiv(max(0, $to - $from), 60);
        if ($minutes === 0) {
            return;
        }

        match ($status) {
            MonitoringStatus::UP => $totals['uptime_minutes'] += $minutes,
            MonitoringStatus::DOWN => $totals['downtime_minutes'] += $minutes,
            default => $totals['unknown_minutes'] += $minutes,
        };
    }

    /** @param array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int,uptime_total:int,downtime_total:int,unknown_total:int} $totals */
    private function addStatusTotal(?MonitoringStatus $status, array &$totals): void
    {
        match ($status) {
            MonitoringStatus::UP => $totals['uptime_total']++,
            MonitoringStatus::DOWN => $totals['downtime_total']++,
            default => $totals['unknown_total']++,
        };
    }
}
