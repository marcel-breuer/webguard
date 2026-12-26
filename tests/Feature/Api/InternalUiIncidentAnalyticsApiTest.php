<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\IncidentCustomerImpact;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentType;
use App\Enums\MaintenanceWindowRecurrence;
use App\Enums\MonitoringStatus;
use App\Models\Incident;
use App\Models\MaintenanceWindow;
use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\StatusPage;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssertsApiContracts;
use Tests\TestCase;

class InternalUiIncidentAnalyticsApiTest extends TestCase
{
    use AssertsApiContracts;

    public function test_guest_cannot_read_incident_analytics(): void
    {
        $this->getJson(route('app.incidents.analytics'))
            ->assertUnauthorized();
    }

    public function test_verified_user_receives_a_scoped_incident_analytics_projection(): void
    {
        $package = Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $otherUser = User::factory()->create(['package_id' => $package->id]);
        $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Checkout API']);
        $otherMonitoring = Monitoring::factory()->for($otherUser)->create(['name' => 'Internal API']);
        $group = MonitoringGroup::factory()->for($user)->create(['name' => 'Customer services']);
        $group->monitorings()->attach($monitoring);
        $statusPage = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Customer status',
            'slug' => 'customer-status',
        ]);
        $statusPage->components()->create(['name' => 'Checkout', 'position' => 0])
            ->monitorings()->attach($monitoring, ['position' => 0]);

        $visibleIncident = $this->incidentFor($monitoring, [
            'affected_service' => 'Checkout',
            'incident_type' => IncidentType::AVAILABILITY,
            'severity' => IncidentSeverity::HIGH,
            'customer_impact' => IncidentCustomerImpact::OUTAGE,
            'up_at' => now()->subMinutes(10),
        ]);
        $this->incidentFor($otherMonitoring, ['affected_service' => 'Internal API']);

        $testResponse = $this->actingAs($user)->getJson(route('app.incidents.analytics'));

        $testResponse
            ->assertOk()
            ->assertJsonPath('data.groups.0.id', $group->id)
            ->assertJsonPath('data.status_pages.0.id', $statusPage->id)
            ->assertJsonPath('data.incidents.0.id', $visibleIncident->id)
            ->assertJsonPath('data.incidents.0.monitoring_name', 'Checkout API')
            ->assertJsonPath('data.incidents.0.status', 'resolved')
            ->assertJsonPath('data.distributions.by_type.0.key', IncidentType::AVAILABILITY->value)
            ->assertJsonMissing(['monitoring_name' => 'Internal API'])
            ->assertJsonStructure([
                'data' => [
                    'overview' => ['overall_state', 'summary'],
                    'filters',
                    'filter_options' => ['incident_types', 'severities', 'customer_impacts'],
                    'metrics' => ['total', 'resolved', 'open', 'mttr_minutes'],
                    'trend' => ['points', 'max'],
                    'distributions' => ['by_type', 'by_severity', 'by_impact'],
                ],
                'meta' => ['as_of', 'incident_pagination'],
            ])
            ->assertHeader('Cache-Control')
            ->assertHeader('ETag');

        $this->assertInternalUiTelemetry($testResponse, 60, 131072);
    }

    public function test_incident_analytics_filters_and_paginates_results(): void
    {
        $package = Package::factory()->create(['monitoring_limit' => 20]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $monitoring = Monitoring::factory()->for($user)->create();

        foreach (range(1, 11) as $index) {
            $this->incidentFor($monitoring, [
                'affected_service' => 'Checkout API',
                'incident_type' => $index === 11 ? IncidentType::PERFORMANCE : IncidentType::AVAILABILITY,
                'down_at' => now()->subMinutes($index),
            ]);
        }

        $this->actingAs($user)->getJson(route('app.incidents.analytics', [
            'incident_type' => IncidentType::AVAILABILITY->value,
            'affected_service' => 'Checkout',
            'page' => 2,
        ]))
            ->assertOk()
            ->assertJsonPath('data.filters.incident_type', IncidentType::AVAILABILITY->value)
            ->assertJsonPath('data.metrics.total', 10)
            ->assertJsonPath('meta.incident_pagination.current_page', 2)
            ->assertJsonPath('meta.incident_pagination.total', 10)
            ->assertJsonCount(0, 'data.incidents');
    }

    public function test_open_incidents_are_listed_even_when_the_history_page_has_none(): void
    {
        $package = Package::factory()->create(['monitoring_limit' => 20]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $monitoring = Monitoring::factory()->for($user)->create();
        $openIncident = $this->incidentFor($monitoring, ['down_at' => now()->subDays(5)]);

        foreach (range(1, 10) as $index) {
            $this->incidentFor($monitoring, ['down_at' => now()->subHours($index), 'up_at' => now()]);
        }

        $this->actingAs($user)->getJson(route('app.incidents.analytics'))
            ->assertOk()
            ->assertJsonPath('data.metrics.open', 1)
            ->assertJsonCount(1, 'data.open_incidents')
            ->assertJsonPath('data.open_incidents.0.id', $openIncident->id)
            ->assertJsonCount(10, 'data.incidents');
    }

    public function test_incident_analytics_batches_consensus_and_maintenance_queries(): void
    {
        Date::setTestNow('2026-08-23 12:00:00');
        $package = Package::factory()->create(['monitoring_limit' => 20]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $group = MonitoringGroup::factory()->for($user)->create();
        $statusPage = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Services']);
        $component = $statusPage->components()->create(['name' => 'Group', 'position' => 0]);
        $component->update(['source_type' => 'monitoring_group', 'monitoring_group_id' => $group->id]);
        $monitorings = Monitoring::factory()->count(8)->for($user)->create(['preferred_locations' => ['de-1', 'us-1']]);

        foreach ($monitorings as $monitoring) {
            $group->monitorings()->attach($monitoring->id);
            foreach (['de-1', 'us-1'] as $location) {
                MonitoringResponse::query()->create([
                    'monitoring_id' => $monitoring->id,
                    'location_code' => $location,
                    'status' => MonitoringStatus::UP,
                    'created_at' => Date::now()->subMinutes(2),
                    'updated_at' => Date::now()->subMinutes(2),
                ]);
            }
        }

        MaintenanceWindow::query()->create([
            'monitoring_group_id' => $group->id,
            'starts_at' => '2026-08-23 11:00:00',
            'duration_minutes' => 120,
            'recurrence' => MaintenanceWindowRecurrence::WEEKLY,
            'timezone' => 'UTC',
            'enabled' => true,
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->actingAs($user)->getJson(route('app.incidents.analytics'))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertJsonPath('data.groups.0.total', 8)
            ->assertJsonPath('data.status_pages.0.total', 8);
        $this->assertLessThanOrEqual(6, collect($queries)->filter(static fn (array $query): bool => str_contains($query['query'], 'monitoring_response_results'))->count());
        $this->assertLessThanOrEqual(3, collect($queries)->filter(static fn (array $query): bool => str_contains($query['query'], 'maintenance_windows'))->count());
    }

    public function test_incident_analytics_sorts_the_incident_table(): void
    {
        $package = Package::factory()->create(['monitoring_limit' => 20]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $monitoring = Monitoring::factory()->for($user)->create();
        $this->incidentFor($monitoring, ['affected_service' => 'Zulu service', 'down_at' => now()->subMinutes(10)]);
        $this->incidentFor($monitoring, ['affected_service' => 'Alpha service', 'down_at' => now()->subMinutes(20)]);

        $this->actingAs($user)->getJson(route('app.incidents.analytics', [
            'sort' => 'affected_service',
            'direction' => 'asc',
        ]))
            ->assertOk()
            ->assertJsonPath('data.filters.sort', 'affected_service')
            ->assertJsonPath('data.filters.direction', 'asc')
            ->assertJsonPath('data.incidents.0.affected_service', 'Alpha service');
    }

    public function test_incident_analytics_validates_filters_and_supports_conditional_requests(): void
    {
        $package = Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $monitoring = Monitoring::factory()->for($user)->create();
        $this->incidentFor($monitoring);

        $this->actingAs($user)->getJson(route('app.incidents.analytics', ['days' => 7, 'page' => 0]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['days', 'page']);

        $testResponse = $this->actingAs($user)->getJson(route('app.incidents.analytics'));
        $etag = (string) $testResponse->headers->get('ETag');

        $this->assertStringContainsString('private', (string) $testResponse->headers->get('Cache-Control'));
        $this->assertNotSame('', $etag);

        $this->actingAs($user)
            ->withHeader('If-None-Match', $etag)
            ->getJson(route('app.incidents.analytics'))
            ->assertNotModified()
            ->assertHeader('ETag', $etag);
    }

    public function test_incident_analytics_reads_current_state_without_building_the_dashboard_trend(): void
    {
        $package = Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $this->incidentFor(Monitoring::factory()->for($user)->create(), ['up_at' => null]);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->actingAs($user)->getJson(route('app.incidents.analytics'))
            ->assertOk()
            ->assertJsonPath('data.overview.overall_state', 'degraded')
            ->assertJsonPath('data.overview.summary.down', 1);

        $this->assertEmpty(array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'monitoring_daily_results')));
    }

    public function test_incident_analytics_trend_counts_incidents_on_both_edges_of_a_bucket(): void
    {
        Date::setTestNow('2026-08-23 12:00:00');
        $package = Package::factory()->create(['monitoring_limit' => 10]);
        $user = User::factory()->create(['package_id' => $package->id]);
        $monitoring = Monitoring::factory()->for($user)->create();

        // 30 days in five-day buckets, starting on 2026-07-25.
        foreach (['2026-07-25 00:00:00', '2026-07-29 23:59:59', '2026-07-30 00:00:00', '2026-08-23 12:00:00'] as $downAt) {
            $this->incidentFor($monitoring, ['down_at' => $downAt]);
        }

        $points = $this->actingAs($user)->getJson(route('app.incidents.analytics', ['days' => 30]))
            ->assertOk()
            ->json('data.trend.points');

        $this->assertSame([2, 1, 0, 0, 0, 1], array_column($points, 'count'));
        $this->assertStringStartsWith('2026-07-25', $points[0]['date']);
    }

    public function test_unverified_user_cannot_read_incident_analytics(): void
    {
        $package = Package::factory()->create();
        $user = User::factory()->unverified()->create(['package_id' => $package->id]);

        $this->actingAs($user)->getJson(route('app.incidents.analytics'))
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function incidentFor(Monitoring $monitoring, array $attributes = []): Incident
    {
        return Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => now()->subHour(),
            ...$attributes,
        ]);
    }
}
