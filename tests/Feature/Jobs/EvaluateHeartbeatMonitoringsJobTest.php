<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Enums\MonitoringLifecycleStatus;
use App\Jobs\EvaluateHeartbeatMonitoringsJob;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\ServerInstance;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class EvaluateHeartbeatMonitoringsJobTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_it_skips_heartbeat_monitorings_during_active_maintenance_windows(): void
    {
        Date::setTestNow('2026-04-18 12:00:00');

        $monitoring = $this->createHeartbeatMonitoring([
            'heartbeat_last_ping_at' => Date::now()->subHours(2),
            'maintenance_from' => Date::now()->subMinute(),
            'maintenance_until' => Date::now()->addMinute(),
        ]);

        (new EvaluateHeartbeatMonitoringsJob)->handle();

        $this->assertSame(0, MonitoringResponse::query()
            ->where('monitoring_id', $monitoring->id)
            ->whereJsonContains('vital_values->heartbeat_overdue', true)
            ->count());
    }

    public function test_it_skips_heartbeat_monitorings_with_invalid_intervals(): void
    {
        Date::setTestNow('2026-04-18 12:00:00');

        $monitoring = $this->createHeartbeatMonitoring([
            'heartbeat_interval_minutes' => 0,
            'heartbeat_last_ping_at' => Date::now()->subHours(2),
        ]);

        (new EvaluateHeartbeatMonitoringsJob)->handle();

        $this->assertSame(0, MonitoringResponse::query()
            ->where('monitoring_id', $monitoring->id)
            ->whereJsonContains('vital_values->heartbeat_overdue', true)
            ->count());
    }

    public function test_it_skips_heartbeat_monitorings_that_are_still_inside_the_grace_window(): void
    {
        Date::setTestNow('2026-04-18 12:00:00');

        $monitoring = $this->createHeartbeatMonitoring([
            'heartbeat_interval_minutes' => 30,
            'heartbeat_grace_minutes' => 5,
            'heartbeat_last_ping_at' => Date::now()->subMinutes(20),
        ]);

        (new EvaluateHeartbeatMonitoringsJob)->handle();

        $this->assertSame(0, MonitoringResponse::query()
            ->where('monitoring_id', $monitoring->id)
            ->whereJsonContains('vital_values->heartbeat_overdue', true)
            ->count());
    }

    public function test_it_suppresses_same_minute_duplicate_down_results_before_confirming_incident(): void
    {
        Date::setTestNow('2026-04-18 12:00:00');

        $package = Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $serverInstance = ServerInstance::query()->firstOrCreate(
            ['code' => 'de-1'],
            ['api_key_hash' => 'test-token-1234567890', 'is_active' => true]
        );
        $serverInstance->update([
            'api_key_hash' => 'test-token-1234567890',
            'is_active' => true,
        ]);

        $monitoring = Monitoring::factory()
            ->heartbeat()
            ->for($user)
            ->create([
                'preferred_location' => $serverInstance->code,
                'status' => MonitoringLifecycleStatus::ACTIVE,
                'heartbeat_token' => 'heartbeat-token',
                'target' => route('monitorings.heartbeat.ping', ['token' => 'heartbeat-token']),
                'heartbeat_interval_minutes' => 30,
                'heartbeat_grace_minutes' => 5,
                'heartbeat_last_ping_at' => Date::now()->subHours(2),
            ]);

        MonitoringResponse::query()->create([
            'monitoring_id' => $monitoring->id,
            'vital_values' => ['heartbeat_received' => true],
            'http_status_code' => 200,
            'response_time' => null,
            'created_at' => Date::now()->subHours(2),
            'updated_at' => Date::now()->subHours(2),
        ]);

        (new EvaluateHeartbeatMonitoringsJob)->handle();

        $this->assertSame(0, Incident::query()
            ->where('monitoring_id', $monitoring->id)
            ->count());

        Date::setTestNow('2026-04-18 12:01:00');
        (new EvaluateHeartbeatMonitoringsJob)->handle();
        (new EvaluateHeartbeatMonitoringsJob)->handle();

        $this->assertSame(1, MonitoringResponse::query()
            ->where('monitoring_id', $monitoring->id)
            ->whereJsonContains('vital_values->heartbeat_overdue', true)
            ->where('created_at', Date::now())
            ->count());
        $this->assertSame(2, MonitoringResponse::query()
            ->where('monitoring_id', $monitoring->id)
            ->whereJsonContains('vital_values->heartbeat_overdue', true)
            ->count());
        $this->assertSame(1, Incident::query()
            ->where('monitoring_id', $monitoring->id)
            ->count());

        Date::setTestNow(Date::now()->addMinute());
        (new EvaluateHeartbeatMonitoringsJob)->handle();

        $this->assertSame(2, MonitoringResponse::query()
            ->where('monitoring_id', $monitoring->id)
            ->whereJsonContains('vital_values->heartbeat_overdue', true)
            ->count());
        $this->assertSame(1, Incident::query()
            ->where('monitoring_id', $monitoring->id)
            ->count());
    }

    public function test_it_honors_custom_failure_confirmation_thresholds_for_missed_heartbeats(): void
    {
        Date::setTestNow('2026-04-18 12:00:00');

        $package = Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $serverInstance = ServerInstance::query()->firstOrCreate(
            ['code' => 'de-1'],
            ['api_key_hash' => 'test-token-1234567890', 'is_active' => true]
        );
        $serverInstance->update([
            'api_key_hash' => 'test-token-1234567890',
            'is_active' => true,
        ]);

        $monitoring = Monitoring::factory()
            ->heartbeat()
            ->for($user)
            ->create([
                'preferred_location' => $serverInstance->code,
                'status' => MonitoringLifecycleStatus::ACTIVE,
                'heartbeat_token' => 'custom-threshold-heartbeat-token',
                'target' => route('monitorings.heartbeat.ping', ['token' => 'custom-threshold-heartbeat-token']),
                'heartbeat_interval_minutes' => 30,
                'heartbeat_grace_minutes' => 5,
                'heartbeat_last_ping_at' => Date::now()->subHours(2),
                'failure_confirmation_threshold' => 3,
            ]);

        MonitoringResponse::query()->create([
            'monitoring_id' => $monitoring->id,
            'vital_values' => ['heartbeat_received' => true],
            'http_status_code' => 200,
            'response_time' => null,
            'created_at' => Date::now()->subHours(2),
            'updated_at' => Date::now()->subHours(2),
        ]);

        (new EvaluateHeartbeatMonitoringsJob)->handle();
        $this->assertSame(0, Incident::query()->where('monitoring_id', $monitoring->id)->count());

        Date::setTestNow('2026-04-18 12:01:00');
        (new EvaluateHeartbeatMonitoringsJob)->handle();
        $this->assertSame(0, Incident::query()->where('monitoring_id', $monitoring->id)->count());

        Date::setTestNow('2026-04-18 12:02:00');
        (new EvaluateHeartbeatMonitoringsJob)->handle();

        $this->assertSame(3, MonitoringResponse::query()
            ->where('monitoring_id', $monitoring->id)
            ->whereJsonContains('vital_values->heartbeat_overdue', true)
            ->count());
        $this->assertSame(1, Incident::query()
            ->where('monitoring_id', $monitoring->id)
            ->whereNull('up_at')
            ->count());

        Date::setTestNow(Date::now()->addMinute());
        (new EvaluateHeartbeatMonitoringsJob)->handle();
        $this->assertSame(3, MonitoringResponse::query()
            ->where('monitoring_id', $monitoring->id)
            ->whereJsonContains('vital_values->heartbeat_overdue', true)
            ->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createHeartbeatMonitoring(array $overrides = []): Monitoring
    {
        $package = Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $serverInstance = ServerInstance::query()->firstOrCreate(
            ['code' => 'de-1'],
            ['api_key_hash' => 'test-token-1234567890', 'is_active' => true]
        );
        $serverInstance->update([
            'api_key_hash' => 'test-token-1234567890',
            'is_active' => true,
        ]);

        $token = (string) fake()->unique()->uuid();

        return Monitoring::factory()
            ->heartbeat()
            ->for($user)
            ->create(array_merge([
                'preferred_location' => $serverInstance->code,
                'status' => MonitoringLifecycleStatus::ACTIVE,
                'heartbeat_token' => $token,
                'target' => route('monitorings.heartbeat.ping', ['token' => $token]),
                'heartbeat_interval_minutes' => 30,
                'heartbeat_grace_minutes' => 5,
            ], $overrides));
    }
}
