<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Data\MonitoringBadgePayload;
use App\Enums\MonitoringLifecycleStatus;
use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Enums\RegionalConsensusStatus;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringDailyResult;
use App\Models\MonitoringDomainResult;
use App\Models\MonitoringResponse;
use App\Models\MonitoringSslResult;
use App\Models\Package;
use App\Models\User;
use App\Services\MonitoringBadgePayloadService;
use App\Services\RegionalConsensusService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonitoringBadgePayloadServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_badge_payload_contains_public_status_metadata_and_uptime_ranges(): void
    {
        Date::setTestNow('2026-04-12 12:00:00');

        $monitoring = $this->createMonitoring([
            'name' => 'Primary API',
            'type' => MonitoringType::HTTP,
            'status' => MonitoringLifecycleStatus::ACTIVE,
            'public_label_enabled' => true,
            'created_at' => Date::now()->subDays(10),
        ]);

        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP,
            'http_status_code' => 200,
            'response_time' => 123.4,
            'created_at' => Date::now()->subMinutes(5),
            'updated_at' => Date::now()->subMinutes(5),
        ]);

        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => Date::now()->subDays(20),
            'up_at' => Date::now()->subDays(20)->addMinutes(12),
        ]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => Date::now()->subDays(80),
            'up_at' => Date::now()->subDays(80)->addMinutes(12),
        ]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => Date::now()->subDays(200),
            'up_at' => Date::now()->subDays(200)->addMinutes(12),
        ]);
        MonitoringSslResult::query()->create([
            'monitoring_id' => $monitoring->id,
            'is_valid' => true,
            'issuer' => 'Example CA',
            'issued_at' => Date::now()->subDays(30),
            'expires_at' => Date::parse('2026-08-01 00:00:00'),
        ]);
        MonitoringDomainResult::query()->create([
            'monitoring_id' => $monitoring->id,
            'is_valid' => true,
            'registrar' => 'Example Registrar',
            'checked_at' => Date::now(),
            'expires_at' => Date::parse('2027-02-01 00:00:00'),
        ]);
        $this->createDailyResult($monitoring, Date::now()->subDays(2)->toDateString());

        DB::flushQueryLog();
        DB::enableQueryLog();

        $monitoringBadgePayload = resolve(MonitoringBadgePayloadService::class)->getPayload($monitoring->fresh());
        $payload = $monitoringBadgePayload->toArray();

        $this->assertInstanceOf(MonitoringBadgePayload::class, $monitoringBadgePayload);
        $this->assertSame('Primary API', $payload['name']);
        $this->assertSame(MonitoringStatus::UP->value, $payload['status']);
        $this->assertSame('UP', $payload['status_label']);
        $this->assertSame(200, $payload['status_code']);
        $this->assertSame('status.success', $payload['status_identifier']);
        $this->assertSame(Date::now()->subMinutes(5)->locale(app()->getLocale())->isoFormat('L LT'), $payload['checked_at_human']);
        $this->assertSame(route('public-status-pages.show', $monitoring), $payload['public_url']);
        $this->assertEquals(100.0, $payload['uptime']['7_days']);
        $this->assertEquals(100.0, $payload['uptime']['30_days']);
        $this->assertEquals(100.0, $payload['uptime']['90_days']);
        $this->assertEquals(100.0, $payload['uptime']['365_days']);
        $this->assertSame(1, $payload['incidents']['30_days']);
        $this->assertSame(2, $payload['incidents']['90_days']);
        $this->assertSame(3, $payload['incidents']['365_days']);
        $this->assertTrue($payload['ssl']['valid']);
        $this->assertSame(Date::parse('2026-08-01 00:00:00')->toIso8601String(), $payload['ssl']['expires_at']);
        $this->assertTrue($payload['domain']['valid']);
        $this->assertSame(Date::parse('2027-02-01 00:00:00')->toIso8601String(), $payload['domain']['expires_at']);
        $this->assertFalse($payload['maintenance']['active']);

        $incidentCountQuery = collect(DB::getQueryLog())->first(
            static fn (array $entry): bool => str_contains($entry['query'], 'incidents_30_days')
        );

        $this->assertNotNull($incidentCountQuery);
        $this->assertStringContainsString('SUM(CASE WHEN down_at >= ?', $incidentCountQuery['query']);
    }

    public function test_badge_payload_returns_unknown_without_results(): void
    {
        Date::setTestNow('2026-04-12 12:00:00');

        $monitoring = $this->createMonitoring([
            'name' => 'Fresh API',
            'public_label_enabled' => true,
            'created_at' => Date::now()->subMinutes(30),
        ]);

        $monitoringBadgePayload = resolve(MonitoringBadgePayloadService::class)->getPayload($monitoring);
        $payload = $monitoringBadgePayload->toArray();

        $this->assertInstanceOf(MonitoringBadgePayload::class, $monitoringBadgePayload);
        $this->assertSame('Fresh API', $payload['name']);
        $this->assertSame(MonitoringStatus::UNKNOWN->value, $payload['status']);
        $this->assertSame('UNKNOWN', $payload['status_label']);
        $this->assertNull($payload['checked_at']);
        $this->assertNull($payload['checked_at_human']);
        $this->assertNull($payload['uptime']['7_days']);
    }

    public function test_badge_payload_uses_string_status_for_multi_location_monitoring_without_incident(): void
    {
        $monitoring = $this->createMonitoring([
            'preferred_location' => 'de-1',
            'preferred_locations' => ['us-1'],
        ]);
        $snapshot = [
            'status' => RegionalConsensusStatus::HEALTHY,
            'total_locations' => 2,
            'reporting_locations' => 2,
            'required_failures' => 2,
            'affected_locations' => [],
            'locations' => [
                ['code' => 'de-1', 'status' => 'up', 'checked_at' => null, 'availability' => 'missing'],
                ['code' => 'us-1', 'status' => 'up', 'checked_at' => null, 'availability' => 'missing'],
            ],
        ];
        $this->mock(RegionalConsensusService::class)
            ->shouldReceive('snapshot')
            ->andReturn($snapshot);

        $payload = resolve(MonitoringBadgePayloadService::class)->getPayload($monitoring)->toArray();

        $this->assertSame('up', $payload['status']);
        $this->assertSame('UP', $payload['status_label']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createMonitoring(array $attributes = []): Monitoring
    {
        Package::factory()->create();
        $user = User::factory()->create();

        return Monitoring::factory()->for($user)->create($attributes);
    }

    private function createDailyResult(Monitoring $monitoring, string $date): void
    {
        MonitoringDailyResult::query()->create([
            'monitoring_id' => $monitoring->id,
            'date' => $date,
            'uptime_total' => 1,
            'downtime_total' => 0,
            'unknown_total' => 0,
            'uptime_percentage' => 100,
            'downtime_percentage' => 0,
            'unknown_percentage' => 0,
            'uptime_minutes' => 24 * 60,
            'downtime_minutes' => 0,
            'unknown_minutes' => 0,
            'avg_response_time' => 123.4,
            'min_response_time' => 123.4,
            'max_response_time' => 123.4,
            'incidents_count' => 0,
        ]);
    }
}
