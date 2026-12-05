<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Data\MonitoringAvailabilityPayload;
use App\Models\Monitoring;
use App\Support\MonitoringResponseHistory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Walks raw check responses and attributes the time between them to the status in effect.
 */
class RawAvailabilityCalculator
{
    public function __construct(
        private readonly AvailabilityPayloadFactory $availabilityPayloadFactory,
        private readonly AvailabilityIncidentCounter $availabilityIncidentCounter,
        private readonly AvailabilityTrackingStart $availabilityTrackingStart,
        private readonly RawResponseAvailabilityAccumulator $rawResponseAvailabilityAccumulator,
    ) {}

    public function calculate(
        Monitoring $monitoring,
        Carbon $startDate,
        Carbon $endDate,
        bool $includeIncidentCount = true,
        ?Carbon $trackingStartedAt = null
    ): MonitoringAvailabilityPayload {
        $trackingStartedAt ??= $this->availabilityTrackingStart->fromResponses($monitoring);

        if (! $trackingStartedAt || $trackingStartedAt->gt($endDate)) {
            return $this->availabilityPayloadFactory->empty($startDate, $endDate, $trackingStartedAt);
        }

        $effectiveStartDate = $startDate->copy()->max($trackingStartedAt);
        $effectiveEndDate = $endDate->copy();

        if ($effectiveStartDate->gte($effectiveEndDate)) {
            return $this->availabilityPayloadFactory->empty($startDate, $endDate, $trackingStartedAt);
        }

        $responseModel = MonitoringResponseHistory::queryForEndDate($endDate)->getModel();
        $builder = DB::table($responseModel->getTable())->where('monitoring_id', $monitoring->id);
        /** @var object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}|null $responseAtStart */
        $responseAtStart = (clone $builder)
            ->where('created_at', '<=', $effectiveStartDate)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first(['monitoring_id', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at']);
        /** @var iterable<object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}> $responses */
        $responses = (clone $builder)
            ->whereBetween('created_at', [$effectiveStartDate, $effectiveEndDate])
            ->orderBy('created_at')
            ->orderBy('id')
            ->select(['monitoring_id', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at'])
            ->cursor();
        $totals = $this->rawResponseAvailabilityAccumulator->accumulate(
            $responses,
            collect([$monitoring->id => $monitoring]),
            $effectiveStartDate->getTimestamp(),
            $effectiveEndDate->getTimestamp(),
            $responseAtStart ? [$monitoring->id => $responseAtStart] : [],
            true,
            true,
        );

        $incidentsCount = $includeIncidentCount
            ? $this->availabilityIncidentCounter->countOverlapping($monitoring, $effectiveStartDate, $effectiveEndDate)
            : 0;

        return $this->availabilityPayloadFactory->build(
            $startDate,
            $endDate,
            $trackingStartedAt,
            $totals['uptime_minutes'],
            $totals['downtime_minutes'],
            $totals['unknown_minutes'],
            $totals['uptime_total'],
            $totals['downtime_total'],
            $totals['unknown_total'],
            $incidentsCount
        );
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     */
    public function calculateForMany(Collection $monitorings, Carbon $startDate, Carbon $endDate): MonitoringAvailabilityPayload
    {
        $trackingStarts = $this->availabilityTrackingStart->fromResponsesFor($monitorings);
        $monitoringsById = $monitorings->keyBy('id');
        $startsById = [];

        foreach ($monitoringsById as $monitoringId => $monitoring) {
            $trackingStart = $trackingStarts[(string) $monitoringId] ?? null;
            if ($trackingStart !== null && $trackingStart->lt($endDate)) {
                $startsById[(string) $monitoringId] = max($startDate->getTimestamp(), $trackingStart->getTimestamp());
            }
        }

        if ($startsById === []) {
            return $this->availabilityPayloadFactory->empty($startDate, $endDate, null);
        }

        $responseModel = MonitoringResponseHistory::queryForEndDate($endDate)->getModel();
        $table = $responseModel->getTable();
        $rankedAtStart = DB::table($table)
            ->where(static function ($query) use ($startsById): void {
                foreach ($startsById as $monitoringId => $timestamp) {
                    $query->orWhere(static fn ($query) => $query
                        ->where('monitoring_id', $monitoringId)
                        ->where('created_at', '<=', Carbon::createFromTimestamp($timestamp, (string) config('app.timezone'))));
                }
            })
            ->select(['monitoring_id', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY monitoring_id ORDER BY created_at DESC, id DESC) as response_rank');
        /** @var array<string, object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}> $responsesAtStart */
        $responsesAtStart = DB::query()->fromSub($rankedAtStart, 'ranked_responses')
            ->where('response_rank', 1)
            ->get()
            ->keyBy(static fn (object $row): string => (string) $row->monitoring_id)
            ->all();

        /** @var iterable<object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}> $responses */
        $responses = DB::table($table)
            ->where(static function ($query) use ($startsById, $endDate): void {
                foreach ($startsById as $monitoringId => $timestamp) {
                    $query->orWhere(static fn ($query) => $query
                        ->where('monitoring_id', $monitoringId)
                        ->whereBetween('created_at', [Carbon::createFromTimestamp($timestamp, (string) config('app.timezone')), $endDate]));
                }
            })
            ->orderBy('monitoring_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->select(['monitoring_id', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at'])
            ->cursor();

        $totals = $this->rawResponseAvailabilityAccumulator->accumulate(
            $responses,
            $monitoringsById,
            $startDate->getTimestamp(),
            $endDate->getTimestamp(),
            $responsesAtStart,
            includeEmptyMonitorings: true,
            attributeBeforeFirstResponse: true,
            startTimestampsByMonitoring: $startsById,
        );

        return $this->availabilityPayloadFactory->build(
            $startDate,
            $endDate,
            collect($trackingStarts)->sort()->first(),
            $totals['uptime_minutes'],
            $totals['downtime_minutes'],
            $totals['unknown_minutes'],
            $totals['uptime_total'],
            $totals['downtime_total'],
            $totals['unknown_total'],
            0,
        );
    }
}
