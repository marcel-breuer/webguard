<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MonitoringPerformanceStatus;
use App\Enums\MonitoringStatus;
use App\Enums\NotificationType;
use App\Models\Monitoring;
use App\Models\MonitoringNotification;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\ServerInstance;
use App\Models\User;
use App\Services\MonitoringAvailabilityService;
use App\Services\MonitoringCheckHistoryService;
use App\Services\MonitoringHealthEvaluator;
use App\Services\MonitoringHeatmapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class MonitoringDerivedHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_instance_accepts_raw_http_evidence_without_persisting_a_status(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance();
        $monitoring = Monitoring::factory()->for($user)->create([
            'type' => 'http',
            'preferred_location' => $serverInstance->code,
            'expected_http_statuses' => '200-299',
        ]);

        $this->withHeaders([
            'X-INSTANCE-CODE' => $serverInstance->code,
            'X-API-KEY' => 'test-token-1234567890',
        ])->postJson(route('instances.monitoring-responses.store'), [
            'monitoring_id' => $monitoring->id,
            'http_status_code' => 204,
            'response_time' => 120.5,
            'vital_values' => ['transport_succeeded' => true],
        ])->assertOk();

        $monitoringResponse = MonitoringResponse::query()->sole();

        $this->assertNull($monitoringResponse->status);
        $this->assertSame(MonitoringStatus::UP, resolve(MonitoringHealthEvaluator::class)->availabilityFor($monitoring, $monitoringResponse));
    }

    public function test_raw_transport_failure_opens_an_availability_incident(): void
    {
        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory())->create([
            'type' => 'http',
            'failure_confirmation_threshold' => 1,
        ]);

        MonitoringResponse::query()->create([
            'monitoring_id' => $monitoring->id,
            'vital_values' => [
                'transport_succeeded' => false,
                'failure_reason' => 'connection timeout',
            ],
        ]);

        $this->assertDatabaseHas('incidents', ['monitoring_id' => $monitoring->id, 'up_at' => null]);
    }

    public function test_missing_keyword_payload_opens_an_incident_and_counts_as_down_in_history_and_availability(): void
    {
        Date::setTestNow('2026-12-26 12:00:00 UTC');
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance();
        $monitoring = Monitoring::factory()->for($user)->create([
            'type' => 'keyword',
            'keyword' => 'ready',
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
            'failure_confirmation_threshold' => 1,
        ]);

        $this->withHeaders([
            'X-INSTANCE-CODE' => $serverInstance->code,
            'X-API-KEY' => 'test-token-1234567890',
        ])->postJson(route('instances.monitoring-responses.store'), [
            'monitoring_id' => $monitoring->id,
            'status' => 'down',
            'http_status_code' => 200,
            'vital_values' => ['transport_succeeded' => true, 'failure_reason' => 'keyword not found'],
            'observation' => ['keyword_matched' => false],
        ])->assertOk();
        Date::setTestNow('2026-12-26 12:05:00 UTC');

        $response = MonitoringResponse::query()->sole();
        $this->assertSame(['transport_succeeded' => true, 'failure_reason' => 'keyword not found', 'keyword_matched' => false], $response->vital_values);
        $this->assertDatabaseHas('incidents', ['monitoring_id' => $monitoring->id, 'up_at' => null]);

        $history = resolve(MonitoringCheckHistoryService::class)->getHistory($monitoring, null, Date::now(), 10, 0);
        $this->assertSame('down', $history['data'][0]['status']);
        $availability = resolve(MonitoringAvailabilityService::class)->getUptimeDowntime(
            $monitoring,
            Date::now()->subMinutes(20),
            Date::now(),
        )->toArray();
        $this->assertGreaterThan(0, $availability['downtime']['total']);
        $this->assertSame(0, $availability['uptime']['total']);
        $heatmap = resolve(MonitoringHeatmapService::class)->getHeatmap($monitoring, Date::now()->subDay(), Date::now());
        $this->assertGreaterThan(0, $heatmap->firstWhere('date', Date::now()->startOfHour())['downtime'] ?? 0);
    }

    public function test_missing_keyword_payload_opens_an_incident_through_regional_consensus(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $instances = [
            $this->serverInstance('keyword-region-one'),
            $this->serverInstance('keyword-region-two'),
            $this->serverInstance('keyword-region-three'),
        ];
        $monitoring = Monitoring::factory()->for($user)->create([
            'type' => 'keyword',
            'keyword' => 'ready',
            'preferred_location' => $instances[0]->code,
            'preferred_locations' => array_map(static fn (ServerInstance $instance): string => $instance->code, $instances),
        ]);

        foreach (array_slice($instances, 0, 2) as $serverInstance) {
            $this->withHeaders([
                'X-INSTANCE-CODE' => $serverInstance->code,
                'X-API-KEY' => 'test-token-1234567890',
            ])->postJson(route('instances.monitoring-responses.store'), [
                'monitoring_id' => $monitoring->id,
                'status' => 'down',
                'http_status_code' => 200,
                'vital_values' => ['transport_succeeded' => true],
                'observation' => ['keyword_matched' => false],
            ])->assertOk();
        }

        $this->assertDatabaseHas('incidents', ['monitoring_id' => $monitoring->id, 'up_at' => null]);
        $this->assertSame(2, count($monitoring->fresh()->latestIncident->affected_locations));
    }

    public function test_http_monitoring_keeps_expected_status_code_behaviour_when_reported_down(): void
    {
        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory())->create([
            'type' => 'http',
            'expected_http_statuses' => '200-299',
        ]);

        $response = MonitoringResponse::query()->create([
            'monitoring_id' => $monitoring->id,
            'status' => 'down',
            'http_status_code' => 200,
            'vital_values' => ['transport_succeeded' => true],
        ]);

        $this->assertSame('up', resolve(MonitoringHealthEvaluator::class)->availabilityFor($monitoring, $response)->value);
    }

    public function test_slow_successful_responses_create_one_degraded_event_and_a_recovery_event(): void
    {
        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory())->create([
            'type' => 'http',
            'response_time_threshold_ms' => 250,
            'response_time_confirmation_threshold' => 2,
        ]);

        $this->storeHttpResponse($monitoring, 300.0);
        $this->assertDatabaseHas('monitoring_performance_states', [
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringPerformanceStatus::NORMAL->value,
            'consecutive_breaches' => 1,
        ]);
        $this->assertDatabaseCount('monitoring_notifications', 0);

        $this->storeHttpResponse($monitoring, 300.0);
        $this->assertDatabaseHas('monitoring_performance_states', [
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringPerformanceStatus::DEGRADED->value,
            'consecutive_breaches' => 2,
        ]);
        $this->assertDatabaseHas('monitoring_notifications', [
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::PERFORMANCE->value,
            'message' => 'DEGRADED',
        ]);

        $this->storeHttpResponse($monitoring, 200.0);

        $this->assertDatabaseHas('monitoring_performance_states', [
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringPerformanceStatus::NORMAL->value,
            'consecutive_breaches' => 0,
        ]);
        $this->assertDatabaseHas('monitoring_notifications', [
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::PERFORMANCE->value,
            'message' => 'RECOVERED',
        ]);
        $this->assertSame(2, MonitoringNotification::query()->performance()->count());
        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_slow_server_health_service_checks_use_the_existing_degraded_performance_state(): void
    {
        Package::factory()->create();
        $monitoring = Monitoring::factory()->serverHealth()->for(User::factory())->create([
            'server_health_service_response_time_threshold_ms' => 250,
            'response_time_confirmation_threshold' => 2,
        ]);

        $this->storeServerHealthResponse($monitoring, 300.0);
        $this->storeServerHealthResponse($monitoring, 300.0);

        $this->assertDatabaseHas('monitoring_performance_states', [
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringPerformanceStatus::DEGRADED->value,
            'consecutive_breaches' => 2,
        ]);
        $this->assertDatabaseHas('monitoring_notifications', [
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::PERFORMANCE->value,
            'message' => 'DEGRADED',
        ]);

        $this->storeServerHealthResponse($monitoring, 100.0);

        $this->assertDatabaseHas('monitoring_performance_states', [
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringPerformanceStatus::NORMAL->value,
            'consecutive_breaches' => 0,
        ]);
        $this->assertDatabaseHas('monitoring_notifications', [
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::PERFORMANCE->value,
            'message' => 'RECOVERED',
        ]);
    }

    private function storeHttpResponse(Monitoring $monitoring, float $responseTime): void
    {
        MonitoringResponse::query()->create([
            'monitoring_id' => $monitoring->id,
            'http_status_code' => 200,
            'response_time' => $responseTime,
            'vital_values' => ['transport_succeeded' => true],
        ]);
    }

    private function storeServerHealthResponse(Monitoring $monitoring, float $responseTime): void
    {
        MonitoringResponse::query()->create([
            'monitoring_id' => $monitoring->id,
            'server_health_metrics' => [
                'cpu_usage_percent' => 10,
                'service_checks' => [[
                    'id' => 'app-health',
                    'success' => true,
                    'response_time_ms' => $responseTime,
                ]],
            ],
        ]);
    }

    private function serverInstance(string $code = 'raw-evidence-de-1'): ServerInstance
    {
        return ServerInstance::query()->create([
            'code' => $code,
            'ip_address' => '192.0.2.10',
            'api_key_hash' => 'test-token-1234567890',
            'is_active' => true,
        ]);
    }
}
