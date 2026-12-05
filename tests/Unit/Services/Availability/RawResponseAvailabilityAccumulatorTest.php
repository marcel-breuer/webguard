<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Availability;

use App\Enums\MonitoringType;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\MonitoringResponseArchived;
use App\Models\Package;
use App\Models\User;
use App\Services\Availability\AvailabilityTrackingStart;
use App\Services\Availability\RawResponseAvailabilityAccumulator;
use App\Services\MonitoringHealthEvaluator;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RawResponseAvailabilityAccumulatorTest extends TestCase
{
    public function test_memoized_accumulator_matches_per_row_evaluation_for_mixed_monitoring_types(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $monitorings = collect();
        $responses = [];

        $cases = [
            [MonitoringType::HTTP, [
                ['up', 200, null, ['transport_succeeded' => true, 'duration_ms' => 17]],
                ['up', 503, null, ['transport_succeeded' => true, 'duration_ms' => 23]],
                ['up', 200, null, ['transport_succeeded' => false, 'duration_ms' => 31]],
            ]],
            [MonitoringType::KEYWORD, [
                ['up', 200, null, ['transport_succeeded' => true, 'duration_ms' => 17]],
                ['up', 503, null, ['transport_succeeded' => true, 'duration_ms' => 23]],
                ['up', 200, null, ['transport_succeeded' => false, 'duration_ms' => 31]],
            ]],
            [MonitoringType::PING, [
                ['up', null, null, ['connection_succeeded' => true, 'duration_ms' => 17]],
                ['up', null, null, ['connection_succeeded' => false, 'duration_ms' => 23]],
                ['up', null, null, ['connection_succeeded' => true, 'duration_ms' => 31]],
            ]],
            [MonitoringType::PORT, [
                ['up', null, null, ['connection_succeeded' => true, 'duration_ms' => 17]],
                ['up', null, null, ['connection_succeeded' => false, 'duration_ms' => 23]],
                ['up', null, null, ['connection_succeeded' => true, 'duration_ms' => 31]],
            ]],
            [MonitoringType::DNS_RECORD, [
                ['up', null, null, ['observed_values' => [' A '], 'duration_ms' => 17]],
                ['up', null, null, ['observed_values' => ['b'], 'duration_ms' => 23]],
                ['up', null, null, ['observed_values' => ['a'], 'duration_ms' => 31]],
            ]],
            [MonitoringType::HEARTBEAT, [
                ['unknown', null, null, ['heartbeat_received' => true, 'duration_ms' => 17]],
                ['unknown', null, null, ['heartbeat_overdue' => true, 'duration_ms' => 23]],
                ['unknown', null, null, ['duration_ms' => 31]],
            ]],
            [MonitoringType::SERVER_HEALTH, [
                ['up', null, ['cpu_usage_percent' => 20], ['duration_ms' => 17]],
                ['up', null, ['cpu_usage_percent' => 95], ['duration_ms' => 23]],
                ['up', null, ['cpu_usage_percent' => 10], ['duration_ms' => 31]],
            ]],
            [MonitoringType::DOMAIN_EXPIRATION, [
                ['up', null, null, ['duration_ms' => 17]],
                ['down', null, null, ['duration_ms' => 23]],
                [null, null, null, ['duration_ms' => 31]],
            ]],
        ];

        foreach ($cases as [$type, $rows]) {
            $monitoring = Monitoring::factory()->for($user)->create([
                'type' => $type,
                'expected_http_statuses' => '200-299',
                'dns_expected_values' => $type === MonitoringType::DNS_RECORD ? ['a'] : null,
                'server_health_cpu_threshold_percent' => 90,
            ]);
            $monitorings->put($monitoring->id, $monitoring);

            foreach ($rows as $index => [$status, $httpStatusCode, $metrics, $vitals]) {
                $responses[] = $this->row(
                    $monitoring,
                    sprintf('10:%02d:00', $index + 1),
                    $status,
                    $httpStatusCode,
                    $metrics,
                    $vitals,
                );
            }
        }

        usort($responses, static fn (object $left, object $right): int => [$left->monitoring_id, $left->created_at] <=> [$right->monitoring_id, $right->created_at]);

        $start = Date::parse('2026-12-05 10:00:00');
        $end = $start->copy()->addMinutes(4);
        $evaluator = resolve(MonitoringHealthEvaluator::class);

        $this->assertSame(
            $this->accumulateWithPerRowEvaluation($responses, $monitorings, $start->getTimestamp(), $end->getTimestamp(), $evaluator),
            resolve(RawResponseAvailabilityAccumulator::class)->accumulate(
                $responses,
                $monitorings,
                $start->getTimestamp(),
                $end->getTimestamp(),
                attributeBeforeFirstResponse: true,
            ),
        );
    }

    public function test_it_accumulates_mixed_statuses_in_order_and_keeps_per_segment_minute_rounding(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $http = Monitoring::factory()->for($user)->create([
            'type' => MonitoringType::HTTP,
            'expected_http_statuses' => '200-299',
        ]);
        $server = Monitoring::factory()->for($user)->create([
            'type' => MonitoringType::SERVER_HEALTH,
            'server_health_cpu_threshold_percent' => 90,
        ]);
        $start = Date::parse('2026-12-05 10:00:00');
        $responses = [
            $this->row($http, '10:01:00', 'up', 200),
            $this->row($http, '10:01:00', 'up', 503),
            $this->row($http, '10:02:59', 'up', 200, vitalValues: ['transport_succeeded' => false]),
            $this->row($http, '10:03:00', null, null),
            $this->row($server, '10:01:00', 'up', null, serverHealthMetrics: ['cpu_usage_percent' => 95]),
            $this->row($server, '10:02:00', 'up', null, serverHealthMetrics: ['cpu_usage_percent' => 20]),
        ];
        $responseAtStart = $this->row($http, '10:00:00', 'up', null);

        $totals = resolve(RawResponseAvailabilityAccumulator::class)->accumulate(
            $responses,
            collect([$http->id => $http, $server->id => $server]),
            $start->getTimestamp(),
            $start->copy()->addMinutes(4)->getTimestamp(),
            [$http->id => $responseAtStart],
        );

        $this->assertSame([
            'uptime_minutes' => 3,
            'downtime_minutes' => 2,
            'unknown_minutes' => 1,
            'uptime_total' => 2,
            'downtime_total' => 3,
            'unknown_total' => 1,
        ], $totals);
    }

    public function test_empty_raw_history_is_unknown_only_when_the_caller_requests_full_window_coverage(): void
    {
        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory()->create())->create();
        $start = Date::parse('2026-12-05 10:00:00');
        $monitorings = collect([$monitoring->id => $monitoring]);
        $accumulator = resolve(RawResponseAvailabilityAccumulator::class);

        $this->assertSame([
            'uptime_minutes' => 0,
            'downtime_minutes' => 0,
            'unknown_minutes' => 0,
            'uptime_total' => 0,
            'downtime_total' => 0,
            'unknown_total' => 0,
        ], $accumulator->accumulate([], $monitorings, $start->getTimestamp(), $start->copy()->addMinutes(5)->getTimestamp()));
        $this->assertSame(5, $accumulator->accumulate(
            [],
            $monitorings,
            $start->getTimestamp(),
            $start->copy()->addMinutes(5)->getTimestamp(),
            includeEmptyMonitorings: true,
            attributeBeforeFirstResponse: true,
        )['unknown_minutes']);
    }

    public function test_tracking_start_uses_unconstrained_min_queries_on_both_response_tables(): void
    {
        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory()->create())->create();
        MonitoringResponseArchived::query()->forceCreate([
            'id' => (string) Str::ulid(),
            'monitoring_id' => $monitoring->id,
            'status' => 'up',
            'created_at' => '2026-12-01 10:00:00',
            'updated_at' => '2026-12-01 10:00:00',
        ]);
        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoring->id,
            'status' => 'up',
            'created_at' => '2026-12-02 10:00:00',
            'updated_at' => '2026-12-02 10:00:00',
        ]);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $trackingStartedAt = resolve(AvailabilityTrackingStart::class)->fromResponses($monitoring);

        $queries = collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => str_contains(mb_strtolower($query['query']), 'min('));
        $this->assertSame('2026-12-01 10:00:00', $trackingStartedAt?->toDateTimeString());
        $this->assertCount(2, $queries);
        $this->assertTrue($queries->every(fn (array $query): bool => ! str_contains(mb_strtolower($query['query']), 'monitoring_id" is not null')));
        DB::disableQueryLog();
    }

    private function row(
        Monitoring $monitoring,
        string $time,
        ?string $status,
        ?int $httpStatusCode,
        ?array $serverHealthMetrics = null,
        ?array $vitalValues = null,
    ): object {
        return (object) [
            'monitoring_id' => $monitoring->id,
            'status' => $status,
            'http_status_code' => $httpStatusCode,
            'server_health_metrics' => $serverHealthMetrics === null ? null : json_encode($serverHealthMetrics),
            'vital_values' => $vitalValues === null ? null : json_encode($vitalValues),
            'created_at' => '2026-12-05 ' . $time,
        ];
    }

    /**
     * @param  list<object{monitoring_id:string,created_at:string,status:string|null,http_status_code:int|null,server_health_metrics:string|null,vital_values:string|null}>  $responses
     * @param  \Illuminate\Support\Collection<string, Monitoring>  $monitoringsById
     * @return array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int,uptime_total:int,downtime_total:int,unknown_total:int}
     */
    private function accumulateWithPerRowEvaluation(
        array $responses,
        \Illuminate\Support\Collection $monitoringsById,
        int $startTimestamp,
        int $endTimestamp,
        MonitoringHealthEvaluator $evaluator,
    ): array {
        $totals = ['uptime_minutes' => 0, 'downtime_minutes' => 0, 'unknown_minutes' => 0, 'uptime_total' => 0, 'downtime_total' => 0, 'unknown_total' => 0];
        $currentMonitoringId = null;
        $cursor = null;
        $status = null;

        foreach ($responses as $response) {
            if ($currentMonitoringId !== $response->monitoring_id) {
                if ($cursor !== null) {
                    $this->addReferenceSegment($status, $cursor, $endTimestamp, $totals);
                }

                $currentMonitoringId = $response->monitoring_id;
                $cursor = $startTimestamp;
                $status = null;
            }

            $responseTimestamp = (new DateTimeImmutable($response->created_at, new DateTimeZone((string) config('app.timezone'))))->getTimestamp();
            $this->addReferenceSegment($status, $cursor, $responseTimestamp, $totals);
            $cursor = $responseTimestamp;
            $monitoring = $monitoringsById->get($response->monitoring_id);
            $status = $evaluator->availabilityFromValues(
                $monitoring,
                \App\Enums\MonitoringStatus::tryFrom((string) $response->status),
                $response->http_status_code,
                $response->server_health_metrics === null ? null : json_decode($response->server_health_metrics, true),
                $response->vital_values === null ? null : json_decode($response->vital_values, true),
            );
            $this->addReferenceTotal($status, $totals);
        }

        if ($cursor !== null) {
            $this->addReferenceSegment($status, $cursor, $endTimestamp, $totals);
        }

        return $totals;
    }

    /** @param array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int,uptime_total:int,downtime_total:int,unknown_total:int} $totals */
    private function addReferenceSegment(?\App\Enums\MonitoringStatus $status, int $from, int $to, array &$totals): void
    {
        $minutes = intdiv(max(0, $to - $from), 60);
        if ($minutes === 0) {
            return;
        }

        match ($status) {
            \App\Enums\MonitoringStatus::UP => $totals['uptime_minutes'] += $minutes,
            \App\Enums\MonitoringStatus::DOWN => $totals['downtime_minutes'] += $minutes,
            default => $totals['unknown_minutes'] += $minutes,
        };
    }

    /** @param array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int,uptime_total:int,downtime_total:int,unknown_total:int} $totals */
    private function addReferenceTotal(?\App\Enums\MonitoringStatus $status, array &$totals): void
    {
        match ($status) {
            \App\Enums\MonitoringStatus::UP => $totals['uptime_total']++,
            \App\Enums\MonitoringStatus::DOWN => $totals['downtime_total']++,
            default => $totals['unknown_total']++,
        };
    }
}
