<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Enums\RegionalConsensusStatus;
use App\Models\Monitoring;
use App\Services\MonitoringStatusPayloadService;
use App\Services\RegionalConsensusService;
use Tests\TestCase;

class MonitoringPayloadConsensusTest extends TestCase
{
    public function test_monitoring_status_payload_calculates_regional_consensus_once(): void
    {
        $monitoring = new Monitoring([
            'type' => MonitoringType::PING,
            'preferred_location' => 'de-1',
            'preferred_locations' => ['us-1'],
            'name' => 'Regional ping',
            'target' => 'example.com',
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
        $consensus = $this->mock(RegionalConsensusService::class);
        $consensus->shouldReceive('snapshot')->once()->with($monitoring, true)->andReturn($snapshot);

        $payload = resolve(MonitoringStatusPayloadService::class)->getPayload($monitoring)->toArray();

        $this->assertSame(MonitoringStatus::UP, $payload['status']);
        $this->assertSame('healthy', $payload['regional_consensus']['status']);
        $this->assertSame(2, $payload['regional_consensus']['reporting_locations']);
    }
}
