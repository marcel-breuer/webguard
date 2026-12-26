<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\MonitoringLifecycleStatus;
use App\Enums\MonitoringPerformanceStatus;
use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Enums\TeamRole;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringDailyResult;
use App\Models\MonitoringDomainResult;
use App\Models\MonitoringPerformanceState;
use App\Models\MonitoringResponse;
use App\Models\MonitoringSslResult;
use App\Models\Package;
use App\Models\Team;
use App\Models\User;
use App\Services\DashboardAttentionService;
use App\Services\OperationsOverviewCache;
use App\Services\OperationsOverviewPayloadService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssertsApiContracts;
use Tests\TestCase;

class InternalUiDashboardApiTest extends TestCase
{
    use AssertsApiContracts;

    public function test_guest_cannot_read_the_internal_ui_dashboard(): void
    {
        $this->getJson(route('app.dashboard'))
            ->assertUnauthorized();
    }

    public function test_verified_user_can_read_a_scoped_dashboard_projection(): void
    {
        Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create();
        $visibleMonitoring = Monitoring::factory()->for($user)->create(['name' => 'Visible API']);
        Monitoring::factory()->create(['name' => 'Hidden API']);

        $testResponse = $this->actingAs($user)->getJson(route('app.dashboard'));

        $testResponse
            ->assertOk()
            ->assertJsonPath('data.summary.total', 1)
            ->assertJsonPath('data.services.0.id', $visibleMonitoring->id)
            ->assertJsonPath('data.services.0.name', 'Visible API')
            ->assertJsonMissing(['name' => 'Hidden API'])
            ->assertHeader('X-Request-Id')
            ->assertHeader('X-Query-Count')
            ->assertHeader('X-Response-Bytes')
            ->assertHeader('Server-Timing')
            ->assertJsonStructure([
                'meta' => ['as_of', 'service_pagination'],
            ]);

        $this->assertInternalUiTelemetry($testResponse, 30, 131072);
    }

    public function test_dashboard_includes_visible_on_call_and_the_viewers_next_shift(): void
    {
        Date::setTestNow('2026-03-30 11:00:00');
        Package::factory()->create();
        $admin = User::factory()->create(['name' => 'Primary']);
        $member = User::factory()->create(['name' => 'Backup']);
        $team = Team::factory()->create(['name' => 'Operations', 'created_by_user_id' => $admin->id]);
        $team->memberships()->create(['user_id' => $admin->id, 'role' => TeamRole::ADMIN]);
        $team->memberships()->create(['user_id' => $member->id, 'role' => TeamRole::MEMBER]);
        $schedule = $team->onCallSchedules()->create(['name' => 'Primary rotation', 'timezone' => 'UTC']);
        $layer = $schedule->layers()->create([
            'name' => 'Daily', 'position' => 0, 'rotation_type' => 'daily', 'handoff_time' => '09:00', 'start_date' => '2026-03-30',
        ]);
        $layer->participants()->create(['user_id' => $admin->id, 'position' => 0]);
        $layer->participants()->create(['user_id' => $member->id, 'position' => 1]);

        $this->actingAs($member)->getJson(route('app.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.on_call.on_call_now.0.user_id', $admin->id)
            ->assertJsonPath('data.on_call.on_call_now.0.team_name', 'Operations')
            ->assertJsonPath('data.on_call.my_next_shift.schedule_name', 'Primary rotation')
            ->assertJsonPath('data.on_call.my_next_shift.starts_at', '2026-03-31T09:00:00+00:00');
    }

    public function test_dashboard_attention_includes_action_items_and_only_visible_monitorings(): void
    {
        Date::setTestNow('2026-12-26 12:00:00');
        Cache::flush();
        Package::factory()->create(['monitoring_limit' => 20]);
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $incidentMonitoring = Monitoring::factory()->for($user)->create(['name' => 'Open incident service']);
        $incident = Incident::query()->create(['monitoring_id' => $incidentMonitoring->id, 'down_at' => Date::now()->subHours(3)]);
        $certificateMonitoring = Monitoring::factory()->for($user)->create(['name' => 'Certificate service', 'ssl_expiry_warning_days' => 14]);
        MonitoringSslResult::query()->create([
            'monitoring_id' => $certificateMonitoring->id,
            'expires_at' => Date::now()->addDays(6),
            'is_valid' => true,
        ]);
        $domainMonitoring = Monitoring::factory()->for($user)->create(['name' => 'Expired domain']);
        MonitoringDomainResult::query()->create([
            'monitoring_id' => $domainMonitoring->id,
            'expires_at' => Date::now()->subDays(2),
            'is_valid' => true,
            'checked_at' => Date::now()->subDays(3),
        ]);
        $soonDomain = Monitoring::factory()->for($user)->create(['name' => 'Domain within default window']);
        MonitoringDomainResult::query()->create([
            'monitoring_id' => $soonDomain->id,
            'expires_at' => Date::now()->addDays(6),
            'is_valid' => true,
            'checked_at' => Date::now(),
        ]);
        $untrusted = Monitoring::factory()->for($user)->create(['name' => 'Untrusted certificate']);
        MonitoringSslResult::query()->create([
            'monitoring_id' => $untrusted->id,
            'expires_at' => Date::now()->addDays(90),
            'is_valid' => false,
        ]);
        $paused = Monitoring::factory()->for($user)->create(['name' => 'Paused service', 'status' => MonitoringLifecycleStatus::PAUSED]);
        MonitoringSslResult::query()->create([
            'monitoring_id' => $paused->id,
            'expires_at' => Date::now()->addDays(2),
            'is_valid' => true,
        ]);
        $slow = Monitoring::factory()->for($user)->create(['name' => 'Slow service']);
        MonitoringPerformanceState::query()->create([
            'monitoring_id' => $slow->id,
            'status' => MonitoringPerformanceStatus::DEGRADED,
            'consecutive_breaches' => 3,
            'degraded_at' => Date::now()->subMinutes(20),
        ]);
        $hidden = Monitoring::factory()->for($otherUser)->create(['name' => 'Private other service', 'ssl_expiry_warning_days' => 14]);
        MonitoringSslResult::query()->create([
            'monitoring_id' => $hidden->id,
            'expires_at' => Date::now()->addDays(2),
            'is_valid' => true,
        ]);
        foreach (range(1, 7) as $number) {
            $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Incident service ' . $number]);
            Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => Date::now()->subMinutes($number)]);
        }

        $response = $this->actingAs($user)->getJson(route('app.dashboard'));

        $response->assertOk()
            ->assertJsonFragment(['type' => 'incident', 'incident_id' => $incident->id, 'monitoring_name' => 'Open incident service'])
            ->assertJsonFragment(['type' => 'certificate', 'monitoring_name' => 'Certificate service', 'days_left' => 6])
            ->assertJsonFragment(['type' => 'domain', 'monitoring_name' => 'Expired domain', 'reason' => 'Expired'])
            ->assertJsonFragment(['type' => 'certificate', 'monitoring_name' => 'Untrusted certificate', 'reason' => 'Invalid', 'days_left' => 90])
            ->assertJsonFragment(['type' => 'domain', 'monitoring_name' => 'Domain within default window', 'days_left' => 6])
            ->assertJsonFragment(['type' => 'performance', 'monitoring_name' => 'Slow service'])
            ->assertJsonMissing(['monitoring_name' => 'Paused service'])
            ->assertJsonMissing(['monitoring_name' => 'Private other service']);
        $this->assertSame(8, count(array_filter($response->json('data.attention_details'), static fn (array $item): bool => $item['type'] === 'incident')));
    }

    public function test_dashboard_attention_query_count_does_not_grow_with_monitoring_count(): void
    {
        Cache::flush();
        Package::factory()->create(['monitoring_limit' => 200]);
        $user = User::factory()->create();
        Monitoring::factory()->for($user)->create();
        $service = resolve(DashboardAttentionService::class);

        $queryCounts = [];
        DB::listen(function () use (&$queryCounts): void {
            $queryCounts[count($queryCounts)] = 1;
        });
        $before = count($queryCounts);
        $service->for($user);
        $singleMonitoringQueries = count($queryCounts) - $before;

        Monitoring::factory()->count(99)->for($user)->create();
        $before = count($queryCounts);
        $service->for($user);
        $hundredMonitoringQueries = count($queryCounts) - $before;

        $this->assertSame($singleMonitoringQueries, $hundredMonitoringQueries);
    }

    public function test_large_dashboard_keeps_pagination_and_custom_check_intervals(): void
    {
        Date::setTestNow('2026-08-31 12:00:00');
        Package::factory()->create(['monitoring_limit' => 200]);
        $user = User::factory()->create();
        $monitorings = Monitoring::factory()->count(100)->for($user)->create([
            'type' => MonitoringType::HTTP,
            'check_interval_minutes' => 60,
        ]);
        foreach ($monitorings as $monitoring) {
            MonitoringResponse::withoutEvents(fn () => MonitoringResponse::query()->forceCreate([
                'monitoring_id' => $monitoring->id,
                'status' => MonitoringStatus::UP,
                'created_at' => Date::now()->subMinutes(100),
                'updated_at' => Date::now()->subMinutes(100),
            ]));
        }

        $response = $this->actingAs($user)->getJson(route('app.dashboard', ['service_page' => 10]));

        $response->assertOk()
            ->assertJsonPath('data.summary.total', 100)
            ->assertJsonPath('data.summary.healthy', 100)
            ->assertJsonCount(10, 'data.services')
            ->assertJsonPath('meta.service_pagination.from', 91)
            ->assertJsonPath('meta.service_pagination.to', 100);
        $this->assertInternalUiTelemetry($response, 30, 131072);
    }

    public function test_dashboard_projection_preserves_a_gateway_request_identifier(): void
    {
        Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create();
        $requestId = str_repeat('a', 32);

        $this->actingAs($user)
            ->withHeader('X-Request-Id', $requestId)
            ->getJson(route('app.dashboard'))
            ->assertOk()
            ->assertHeader('X-Request-Id', $requestId);
    }

    public function test_unverified_user_cannot_read_the_internal_ui_dashboard(): void
    {
        Package::factory()->create();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->getJson(route('app.dashboard'))
            ->assertForbidden();
    }

    public function test_dashboard_projection_supports_private_conditional_get_requests(): void
    {
        Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create();
        Monitoring::factory()->for($user)->create(['name' => 'Visible API']);

        $testResponse = $this->actingAs($user)->getJson(route('app.dashboard'));
        $etag = (string) $testResponse->headers->get('ETag');

        $testResponse
            ->assertOk();
        $this->assertNotSame('', $etag);
        $this->assertStringContainsString('private', (string) $testResponse->headers->get('Cache-Control'));

        $this->actingAs($user)
            ->withHeader('If-None-Match', $etag)
            ->getJson(route('app.dashboard'))
            ->assertNotModified()
            ->assertHeader('ETag', $etag);
    }

    public function test_dashboard_projection_rejects_an_invalid_page_and_changes_its_etag_after_a_monitoring_result(): void
    {
        Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Cache contract API']);

        $this->actingAs($user)
            ->getJson(route('app.dashboard', ['service_page' => 0]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('service_page');

        $testResponse = $this->actingAs($user)->getJson(route('app.dashboard'));
        $firstEtag = (string) $testResponse->headers->get('ETag');

        MonitoringResponse::query()->create([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP,
            'response_time' => 120,
        ]);

        $secondResponse = $this->actingAs($user)->getJson(route('app.dashboard'));

        $secondResponse
            ->assertOk()
            ->assertJsonPath('data.services.0.status', 'up');
        $this->assertNotSame($firstEtag, (string) $secondResponse->headers->get('ETag'));
    }

    public function test_dashboard_projection_includes_live_uptime_for_today_before_daily_aggregation(): void
    {
        Date::setTestNow('2026-08-31 12:00:00');

        Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Live uptime API']);
        $responseAt = Date::now()->subHours(2);

        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP,
            'response_time' => 120,
            'created_at' => $responseAt,
            'updated_at' => $responseAt,
        ]);
        $downResponseAt = Date::now()->subHour();
        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::DOWN,
            'response_time' => 120,
            'created_at' => $downResponseAt,
            'updated_at' => $downResponseAt,
        ]);

        $this->actingAs($user)
            ->getJson(route('app.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.trend.6.date', '2026-08-31')
            ->assertJsonPath('data.trend.6.has_data', true)
            ->assertJsonPath('data.trend.6.uptime_percentage', 50);
    }

    public function test_live_trend_raw_rows_are_walked_once_across_overview_rebuilds(): void
    {
        Date::setTestNow('2026-08-31 12:00:00');
        Cache::flush();
        Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create();
        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP,
            'response_time' => 120,
            'created_at' => Date::now()->subHour(),
            'updated_at' => Date::now()->subHour(),
        ]);

        $rawTrendQueries = 0;
        DB::listen(function ($query) use (&$rawTrendQueries): void {
            if (str_contains($query->sql, 'monitoring_response_results')
                && str_contains($query->sql, 'server_health_metrics')
                && str_contains($query->sql, 'vital_values')
                && ! str_contains($query->sql, 'join')) {
                $rawTrendQueries++;
            }
        });

        $payloadService = resolve(OperationsOverviewPayloadService::class);
        $payloadService->for($user);
        resolve(OperationsOverviewCache::class)->flushForMonitoring($monitoring);
        $payloadService->for($user);

        $this->assertSame(1, $rawTrendQueries);
    }

    public function test_dashboard_skips_raw_today_responses_when_daily_aggregation_exists(): void
    {
        Date::setTestNow('2026-08-31 12:00:00');

        Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Aggregated trend API']);
        MonitoringDailyResult::query()->create([
            'monitoring_id' => $monitoring->id,
            'date' => Date::yesterday()->toDateString(),
            'uptime_total' => 1440,
            'downtime_total' => 0,
            'unknown_total' => 0,
            'uptime_percentage' => 100,
            'downtime_percentage' => 0,
            'unknown_percentage' => 0,
            'uptime_minutes' => 1440,
            'downtime_minutes' => 0,
            'unknown_minutes' => 0,
            'incidents_count' => 0,
        ]);
        MonitoringDailyResult::query()->create([
            'monitoring_id' => $monitoring->id,
            'date' => Date::today()->toDateString(),
            'uptime_total' => 360,
            'downtime_total' => 0,
            'unknown_total' => 0,
            'uptime_percentage' => 100,
            'downtime_percentage' => 0,
            'unknown_percentage' => 0,
            'uptime_minutes' => 360,
            'downtime_minutes' => 0,
            'unknown_minutes' => 0,
            'incidents_count' => 0,
        ]);
        $this->assertSame(
            1,
            MonitoringDailyResult::query()
                ->where('monitoring_id', $monitoring->id)
                ->whereDate('date', Date::today())
                ->count(),
        );
        $rawTrendQueries = 0;
        DB::listen(function ($query) use (&$rawTrendQueries): void {
            if (str_contains($query->sql, 'monitoring_response_results')
                && str_contains($query->sql, 'server_health_metrics')
                && str_contains($query->sql, 'vital_values')
                && ! str_contains($query->sql, 'join')) {
                $rawTrendQueries++;
            }
        });

        $this->actingAs($user)
            ->getJson(route('app.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.trend.5.date', '2026-08-30')
            ->assertJsonPath('data.trend.5.uptime_percentage', 100);

        $this->assertSame(0, $rawTrendQueries);
    }
}
