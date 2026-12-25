<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Internal;

use App\Enums\MaintenanceWindowRecurrence;
use App\Enums\MonitoringLifecycleStatus;
use App\Models\MaintenanceWindow;
use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\ServerInstance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonitoringListPollTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reports_latest_response_per_location_and_maintenance_state_without_per_monitoring_queries(): void
    {
        $this->travelTo(Date::parse('2026-06-15 12:00:00'));
        $package = Package::factory()->create(['monitoring_limit' => 20]);
        $user = User::factory()->create(['package_id' => $package->id]);
        ServerInstance::query()->firstOrCreate(['code' => 'de-1'], ['api_key_hash' => 'x', 'is_active' => true])
            ->update(['api_key_hash' => 'test-token-1234567890', 'is_active' => true]);

        $make = fn (array $attributes = []): Monitoring => Monitoring::factory()->for($user)->create($attributes + [
            'type' => 'http',
            'preferred_location' => 'de-1',
            'status' => MonitoringLifecycleStatus::ACTIVE,
        ]);
        $window = fn (array $target, array $attributes = []) => MaintenanceWindow::query()->create($target + $attributes + [
            'starts_at' => now()->subWeek()->subMinutes(5),
            'duration_minutes' => 60,
            'recurrence' => MaintenanceWindowRecurrence::WEEKLY,
            'timezone' => 'UTC',
            'enabled' => true,
        ]);

        $multiLocation = $make(['preferred_locations' => ['us-1']]);
        $secondaryLocation = $make(['preferred_location' => 'us-1', 'preferred_locations' => ['de-1']]);
        $direct = $make();
        $grouped = $make();
        $disabled = $make();
        $directAndGroup = $make();
        $oneOff = $make(['maintenance_from' => now()->subHour()]);

        foreach ([['de-1', 30], ['de-1', 10], ['us-1', 1]] as [$location, $minutesAgo]) {
            MonitoringResponse::query()->forceCreate([
                'monitoring_id' => $multiLocation->id,
                'location_code' => $location,
                'status' => 'up',
                'created_at' => now()->subMinutes($minutesAgo),
            ]);
        }
        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $secondaryLocation->id,
            'location_code' => 'us-1',
            'status' => 'up',
            'created_at' => now(),
        ]);

        $group = MonitoringGroup::query()->create(['user_id' => $user->id, 'name' => 'Group']);
        $group->monitorings()->attach([$grouped->id, $directAndGroup->id]);
        $window(['monitoring_id' => $directAndGroup->id], ['starts_at' => now()->addDay()]);
        $window(['monitoring_id' => $direct->id]);
        $window(['monitoring_group_id' => $group->id]);
        $window(['monitoring_id' => $disabled->id], ['enabled' => false]);

        DB::enableQueryLog();
        $response = $this->withHeaders(['X-INSTANCE-CODE' => 'de-1', 'X-API-KEY' => 'test-token-1234567890'])
            ->getJson(route('instances.monitorings.list', ['location' => 'de-1']))
            ->assertOk();

        $this->assertLessThan(12, count(DB::getQueryLog()));

        $rows = collect($response->json())->keyBy('id');
        $this->assertSame(now()->subMinutes(10)->toIso8601String(), $rows[$multiLocation->id]['last_response_at']);
        $this->assertNull($rows[$secondaryLocation->id]['last_response_at']);
        $this->assertNull($rows[$direct->id]['last_response_at']);
        $this->assertTrue($rows[$direct->id]['maintenance_active']);
        $this->assertTrue($rows[$grouped->id]['maintenance_active']);
        $this->assertTrue($rows[$directAndGroup->id]['maintenance_active']);
        $this->assertTrue($rows[$oneOff->id]['maintenance_active']);
        $this->assertFalse($rows[$disabled->id]['maintenance_active']);
        $this->assertFalse($rows[$multiLocation->id]['maintenance_active']);
    }
}
