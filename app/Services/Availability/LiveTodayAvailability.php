<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Services\MonitoringHealthEvaluator;
use App\Support\HttpStatusCodeRanges;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use ReflectionClass;

/**
 * Today's availability minutes, resumed from a cached checkpoint so each call only reads new responses.
 *
 * A checkpoint is only reused while the database holds exactly as many responses before its end as
 * went into it, so late commits, clock skew and deletes lead to a recompute. Responses are never
 * edited in place; code that starts doing so during their day must change the cache key.
 *
 * @phpstan-type Row array{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}
 * @phpstan-type State array{until:string,rows:int,uptime_minutes:int,downtime_minutes:int,unknown_minutes:int,last:array<string, Row>}
 */
final class LiveTodayAvailability
{
    /** Younger responses stay out of the checkpoint, so that slow commits do not invalidate it. */
    private const COMMIT_LAG_SECONDS = 60;

    public function __construct(private readonly RawResponseAvailabilityAccumulator $rawResponseAvailabilityAccumulator) {}

    /**
     * @param  EloquentCollection<int, Monitoring>  $monitorings
     * @return array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int}
     */
    public function minutes(EloquentCollection $monitorings, Carbon $start, Carbon $now): array
    {
        $monitoringsById = $monitorings->toBase()->keyBy('id');
        $state = ['until' => $start->toDateTimeString(), 'rows' => 0, 'uptime_minutes' => 0, 'downtime_minutes' => 0, 'unknown_minutes' => 0, 'last' => []];
        $cut = $now->copy()->subSeconds(self::COMMIT_LAG_SECONDS);
        // Wall clock time repeats or skips on offset change days, so rows cannot be split by it then.
        $key = $cut->gt($start) && $start->getOffset() === $now->getOffset() ? $this->key($monitorings, $start) : null;

        $split = null;

        if ($key !== null) {
            $cached = rescue(static fn () => Cache::get($key));

            if ($cached !== null && $this->countResponses($monitoringsById->keys()->all(), $start, $cached['until']) === $cached['rows']) {
                $state = $cached;
            }

            $split = max($state['until'], $cut->toDateTimeString());
        }

        /** @var iterable<object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}> $rows */
        $rows = $this->responses()
            ->whereIn('monitoring_id', $monitoringsById->keys()->all())
            ->where('created_at', '>=', $state['until'])
            ->where('created_at', '<=', $now->toDateTimeString())
            ->orderBy('monitoring_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->select(['monitoring_id', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at'])
            ->cursor();
        // Responses that may still be joined by late commits are counted, but not checkpointed.
        $recent = [];
        $settled = (static function () use ($rows, $split, &$recent) {
            foreach ($rows as $row) {
                if ($split !== null && $row->created_at >= $split) {
                    $recent[] = $row;
                } else {
                    yield $row;
                }
            }
        })();
        $state = $this->advance($state, $monitoringsById, $start, $settled);

        if ($split !== null && $split > $state['until']) {
            $state['until'] = $split;
            rescue(static fn () => Cache::put($key, $state, $start->copy()->addDay()));
        }

        $state = $this->advance($state, $monitoringsById, $start, $recent);

        // The segment from each latest response until now.
        $open = $this->rawResponseAvailabilityAccumulator->accumulate(
            [],
            $monitoringsById->only(array_keys($state['last'])),
            $start->getTimestamp(),
            $now->getTimestamp(),
            array_map(static fn (array $row): object => (object) $row, $state['last']),
            includeEmptyMonitorings: true,
            startTimestampsByMonitoring: $this->timestamps($state['last']),
        );

        return [
            'uptime_minutes' => $state['uptime_minutes'] + $open['uptime_minutes'],
            'downtime_minutes' => $state['downtime_minutes'] + $open['downtime_minutes'],
            'unknown_minutes' => $state['unknown_minutes'] + $open['unknown_minutes'],
        ];
    }

    /**
     * Adds the segments closed by responses that follow the state's latest ones.
     *
     * @param  State  $state
     * @param  \Illuminate\Support\Collection<string, Monitoring>  $monitoringsById
     * @param  iterable<object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}>  $rows
     * @return State
     */
    private function advance(array $state, $monitoringsById, Carbon $start, iterable $rows): array
    {
        $last = $state['last'];
        $count = $state['rows'];
        $tracked = (static function () use ($rows, &$last, &$count) {
            foreach ($rows as $row) {
                $count++;
                /** @var Row $values */
                $values = (array) $row;
                $last[$row->monitoring_id] = $values;

                yield $row;
            }
        })();

        // Ending the window at its start leaves out the still open segments.
        $closed = $this->rawResponseAvailabilityAccumulator->accumulate(
            $tracked,
            $monitoringsById,
            $start->getTimestamp(),
            $start->getTimestamp(),
            array_map(static fn (array $row): object => (object) $row, $state['last']),
            startTimestampsByMonitoring: $this->timestamps($state['last']),
        );

        $state['uptime_minutes'] += $closed['uptime_minutes'];
        $state['downtime_minutes'] += $closed['downtime_minutes'];
        $state['unknown_minutes'] += $closed['unknown_minutes'];
        $state['last'] = $last;
        $state['rows'] = $count;

        return $state;
    }

    /**
     * Forced, because the optimizer otherwise picks an index that only narrows by monitoring and then
     * walks its whole history.
     */
    private function responses(): Builder
    {
        return DB::table((new MonitoringResponse())->getTable())
            ->forceIndex('idx_monitoring_response_results_monitoring_created_id');
    }

    /**
     * Answered from the (monitoring_id, created_at) index without reading any row.
     *
     * @param  array<int, int|string>  $monitoringIds
     */
    private function countResponses(array $monitoringIds, Carbon $start, string $until): int
    {
        return $this->responses()
            ->whereIn('monitoring_id', $monitoringIds)
            ->where('created_at', '>=', $start->toDateTimeString())
            ->where('created_at', '<', $until)
            ->count();
    }

    /**
     * @param  array<string, Row>  $rows
     * @return array<string, int>
     */
    private function timestamps(array $rows): array
    {
        $timezone = new DateTimeZone((string) config('app.timezone'));

        return array_map(static fn (array $row): int => (new DateTimeImmutable($row['created_at'], $timezone))->getTimestamp(), $rows);
    }

    /**
     * Covers the monitoring set, every setting that changes how a stored response is evaluated, and the
     * evaluating code itself, so that a deployment does not keep totals computed by the previous release.
     *
     * @param  EloquentCollection<int, Monitoring>  $monitorings
     */
    private function key(EloquentCollection $monitorings, Carbon $start): string
    {
        $settings = $monitorings->sortBy('id')->map(static fn (Monitoring $monitoring): array => array_map(
            static fn (string $attribute): mixed => $monitoring->getAttributes()[$attribute] ?? null,
            MonitoringHealthEvaluator::EVALUATED_ATTRIBUTES,
        ))->values()->all();
        $code = array_map(
            static fn (string $class): string => (string) hash_file('xxh128', (string) (new ReflectionClass($class))->getFileName()),
            [self::class, RawResponseAvailabilityAccumulator::class, MonitoringHealthEvaluator::class, HttpStatusCodeRanges::class],
        );

        return sprintf('live-today-availability:%s:%s', $start->toDateString(), hash('sha256', serialize([$settings, $code])));
    }
}
