<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\MonitoringStatus;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\User;
use App\Queries\MonitoringOverviewQuery;
use App\Services\MaintenanceWindowService;
use App\Services\MonitoringOverviewService;
use App\Services\MonitoringStateResolver;
use App\Services\OperationsOverviewCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class MobileOverviewApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_read_the_operations_overview(): void
    {
        Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create();
        $healthy = Monitoring::factory()->for($user)->create(['name' => 'Healthy API']);
        $down = Monitoring::factory()->for($user)->create(['name' => 'Down API']);
        Monitoring::factory()->for($user)->create(['name' => 'Unknown API']);

        MonitoringResponse::query()->create([
            'monitoring_id' => $healthy->id,
            'status' => MonitoringStatus::UP,
            'response_time' => 120,
        ]);
        MonitoringResponse::query()->create([
            'monitoring_id' => $down->id,
            'status' => MonitoringStatus::DOWN,
            'response_time' => 900,
        ]);
        $incident = Incident::query()->create([
            'monitoring_id' => $down->id,
            'down_at' => Date::now()->subMinutes(5),
        ]);
        Sanctum::actingAs($user);

        $testResponse = $this->getJson('/api/mobile/overview');

        $testResponse
            ->assertOk()
            ->assertJsonPath('data.overall_state', 'degraded')
            ->assertJsonPath('data.summary.total', 3)
            ->assertJsonPath('data.summary.healthy', 1)
            ->assertJsonPath('data.summary.down', 1)
            ->assertJsonPath('data.summary.unknown', 1)
            ->assertJsonPath('data.services.0.name', 'Down API')
            ->assertJsonPath('data.services.0.open_incident', true)
            ->assertJsonPath('data.attention.0.type', 'incident')
            ->assertJsonPath('data.attention.0.monitoring_id', $down->id)
            ->assertJsonPath('data.recent_incidents.0.id', $incident->id)
            ->assertJsonMissingPath('data.attention_details')
            ->assertJsonPath('meta.service_pagination.total', 3);
    }

    public function test_overview_only_contains_monitorings_visible_to_the_authenticated_user(): void
    {
        Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create();
        Monitoring::factory()->for($user)->create(['name' => 'Visible API']);
        Monitoring::factory()->create(['name' => 'Hidden API']);
        Sanctum::actingAs($user);

        $testResponse = $this->getJson('/api/mobile/overview');

        $testResponse->assertOk()
            ->assertJsonPath('data.summary.total', 1)
            ->assertJsonPath('data.services.0.name', 'Visible API')
            ->assertJsonMissing(['name' => 'Hidden API']);
    }

    public function test_overview_supports_bounded_service_pagination(): void
    {
        Cache::flush();
        Package::factory()->create(['monitoring_limit' => 20]);
        $user = User::factory()->create();

        foreach (range(1, 12) as $index) {
            Monitoring::factory()->for($user)->create(['name' => sprintf('API %02d', $index)]);
        }

        Sanctum::actingAs($user);
        $overviewService = Mockery::mock(MonitoringOverviewService::class, [
            resolve(MonitoringOverviewQuery::class),
            resolve(MonitoringStateResolver::class),
            resolve(OperationsOverviewCache::class),
            resolve(MaintenanceWindowService::class),
        ])->makePartial();
        $overviewService->shouldReceive('overview')->once()->passthru();
        $this->app->instance(MonitoringOverviewService::class, $overviewService);

        $this->getJson('/api/mobile/overview?service_page=1')
            ->assertOk()
            ->assertJsonPath('data.services.0.name', 'API 01')
            ->assertJsonPath('meta.service_pagination.total', 12);

        $this->getJson('/api/mobile/overview?service_page=2')
            ->assertOk()
            ->assertJsonPath('data.services.0.name', 'API 11')
            ->assertJsonCount(2, 'data.services');

        $this->getJson('/api/mobile/overview?service_page=3')
            ->assertOk()
            ->assertJsonPath('data.summary.total', 12)
            ->assertJsonPath('meta.service_pagination.current_page', 3)
            ->assertJsonPath('meta.service_pagination.last_page', 2)
            ->assertJsonPath('meta.service_pagination.total', 12)
            ->assertJsonPath('meta.service_pagination.from', null)
            ->assertJsonPath('meta.service_pagination.to', null)
            ->assertJsonCount(0, 'data.services');
    }
}
