<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Data\MonitoringAvailabilityPayload;
use App\Models\Monitoring;
use App\Support\MonitoringResponseHistory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\DB;
use stdClass;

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
     * Returns the same payload per monitoring as calculate(), with a fixed number of queries per chunk.
     *
     * @param  Collection<int, Monitoring>  $monitorings
     * @param  array<string, Carbon>  $trackingStarts  from AvailabilityTrackingStart::fromResponsesFor()
     * @return array<string, MonitoringAvailabilityPayload>
     */
    public function calculateEach(Collection $monitorings, Carbon $startDate, Carbon $endDate, array $trackingStarts): array
    {
        $results = [];
        $effectiveStarts = [];
        $tracked = [];

        foreach ($monitorings as $monitoring) {
            $id = (string) $monitoring->id;
            $trackingStartedAt = $trackingStarts[$id] ?? null;
            $results[$id] = $this->availabilityPayloadFactory->empty($startDate, $endDate, $trackingStartedAt);

            if ($trackingStartedAt === null || $trackingStartedAt->gt($endDate)) {
                continue;
            }

            $effectiveStartDate = $startDate->copy()->max($trackingStartedAt);
            if ($effectiveStartDate->lt($endDate)) {
                $effectiveStarts[$id] = $effectiveStartDate;
                $tracked[$id] = $monitoring;
            }
        }

        $table = MonitoringResponseHistory::queryForEndDate($endDate)->getModel()->getTable();
        $columns = ['monitoring_id', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at'];

        // Chunked so the response rows held in memory do not grow with the account size.
        foreach (array_chunk($effectiveStarts, 100, true) as $starts) {
            $atStart = null;
            foreach ($starts as $id => $effectiveStartDate) {
                // One indexed LIMIT 1 lookup per monitoring, sent as a single statement.
                $latest = DB::table($table)
                    ->select($columns)
                    ->where('monitoring_id', $id)
                    ->where('created_at', '<=', $effectiveStartDate)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(1);
                $atStart = $atStart === null ? $latest : $atStart->unionAll($latest);
            }
            /** @var array<string, object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}> $responsesAtStart */
            $responsesAtStart = $atStart->get()->keyBy('monitoring_id')->all();

            $incidentCounts = $this->availabilityIncidentCounter->countOverlappingSince($starts, $endDate);

            // No response precedes the tracking start, so the shared window start bounds every monitoring.
            // Streamed and grouped so only one monitoring's rows are held as objects at a time.
            $responses = DB::table($table)
                ->select($columns)
                ->whereIn('monitoring_id', array_keys($starts))
                ->whereBetween('created_at', [$startDate, $endDate])
                ->orderBy('monitoring_id')
                ->orderBy('created_at')
                ->orderBy('id')
                ->cursor()
                ->chunkWhile(static fn (object $row, int $key, Enumerable $chunk): bool => $row->monitoring_id === $chunk->last()?->monitoring_id);

            $build = function (string $id, iterable $monitoringResponses) use ($starts, $tracked, $responsesAtStart, $incidentCounts, $trackingStarts, $startDate, $endDate): MonitoringAvailabilityPayload {
                /** @var iterable<object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}> $monitoringResponses */
                $totals = $this->rawResponseAvailabilityAccumulator->accumulate(
                    $monitoringResponses,
                    collect([$id => $tracked[$id]]),
                    $starts[$id]->getTimestamp(),
                    $endDate->getTimestamp(),
                    array_intersect_key($responsesAtStart, [$id => true]),
                    true,
                    true,
                );

                return $this->availabilityPayloadFactory->build(
                    $startDate,
                    $endDate,
                    $trackingStarts[$id],
                    $totals['uptime_minutes'],
                    $totals['downtime_minutes'],
                    $totals['unknown_minutes'],
                    $totals['uptime_total'],
                    $totals['downtime_total'],
                    $totals['unknown_total'],
                    $incidentCounts[$id] ?? 0
                );
            };

            $withoutResponses = $starts;
            foreach ($responses as $rows) {
                $id = (string) $rows->first()?->monitoring_id;
                $results[$id] = $build($id, $rows);
                unset($withoutResponses[$id]);
            }

            foreach (array_keys($withoutResponses) as $id) {
                $results[$id] = $build($id, []);
            }
        }

        return $results;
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
        // One indexed "latest row" lookup per monitoring. A window function would rank the whole history first.
        // Chunked because SQLite caps the number of terms in a compound select.
        /** @var array<string, object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}> $responsesAtStart */
        $responsesAtStart = collect($startsById)
            ->map(static fn (int $timestamp, string $monitoringId) => DB::table($table)
                ->where('monitoring_id', $monitoringId)
                ->where('created_at', '<=', Carbon::createFromTimestamp($timestamp, (string) config('app.timezone')))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(1)
                ->select(['monitoring_id', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at']))
            ->chunk(100)
            ->flatMap(static fn (Collection $lookups): Collection => $lookups->values()
                ->slice(1)
                ->reduce(static fn ($union, $lookup) => $union->unionAll($lookup), $lookups->first())
                ->get())
            ->keyBy(static fn (stdClass $row): string => (string) $row->monitoring_id)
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
