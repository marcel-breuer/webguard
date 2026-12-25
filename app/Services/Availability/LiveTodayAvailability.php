<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Services\MonitoringHealthEvaluator;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Today's availability minutes, resumed from a cached checkpoint so each call only reads new responses.
 *
 * Responses are stamped on insert and, apart from a results reset, never change during their day. A
 * checkpoint therefore stays exact as long as it only covers rows old enough to have been committed.
 *
 * @phpstan-type Row array{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}
 * @phpstan-type State array{until:string,uptime_minutes:int,downtime_minutes:int,unknown_minutes:int,last:array<string, Row>}
 */
final class LiveTodayAvailability
{
    private const GENERATION_KEY = 'live-today-availability:generation';

    private const COMMIT_LAG_SECONDS = 60;

    public function __construct(private readonly RawResponseAvailabilityAccumulator $rawResponseAvailabilityAccumulator) {}

    /** Call after responses were deleted, so that no checkpoint keeps counting them. */
    public static function forgetCheckpoints(): void
    {
        rescue(static fn () => Cache::forget(self::GENERATION_KEY));
    }

    /**
     * @param  EloquentCollection<int, Monitoring>  $monitorings
     * @return array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int}
     */
    public function minutes(EloquentCollection $monitorings, Carbon $start, Carbon $now): array
    {
        $monitoringsById = $monitorings->toBase()->keyBy('id');
        $state = ['until' => $start->toDateTimeString(), 'uptime_minutes' => 0, 'downtime_minutes' => 0, 'unknown_minutes' => 0, 'last' => []];
        $cut = $now->copy()->subSeconds(self::COMMIT_LAG_SECONDS);
        // Wall clock time repeats or skips on offset change days, so rows cannot be split by it then.
        $key = $cut->gt($start) && $start->getOffset() === $now->getOffset() ? $this->key($monitorings, $start) : null;

        $split = null;

        if ($key !== null) {
            $state = rescue(static fn () => Cache::get($key)) ?? $state;
            $split = max($state['until'], $cut->toDateTimeString());
        }

        /** @var iterable<object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}> $rows */
        $rows = DB::table((new MonitoringResponse())->getTable())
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
        $tracked = (static function () use ($rows, &$last) {
            foreach ($rows as $row) {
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

        return $state;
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
     * Covers the monitoring set and every setting that changes how a stored response is evaluated.
     *
     * @param  EloquentCollection<int, Monitoring>  $monitorings
     */
    private function key(EloquentCollection $monitorings, Carbon $start): ?string
    {
        $generation = rescue(static fn () => Cache::rememberForever(self::GENERATION_KEY, static fn (): string => (string) Str::ulid()));

        if ($generation === null) {
            return null;
        }

        $settings = $monitorings->sortBy('id')->map(static fn (Monitoring $monitoring): array => array_map(
            static fn (string $attribute): mixed => $monitoring->getAttributes()[$attribute] ?? null,
            MonitoringHealthEvaluator::EVALUATED_ATTRIBUTES,
        ))->values()->all();

        return sprintf('live-today-availability:%s:%s:%s', $generation, $start->toDateString(), hash('sha256', serialize($settings)));
    }
}
