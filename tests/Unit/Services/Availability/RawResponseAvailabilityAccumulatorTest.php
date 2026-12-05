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
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RawResponseAvailabilityAccumulatorTest extends TestCase
{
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
}
