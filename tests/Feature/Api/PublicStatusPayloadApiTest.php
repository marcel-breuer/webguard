<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\IncidentUpdateStatus;
use App\Enums\MonitoringStatus;
use App\Mail\PublicStatusPageSubscriptionConfirmationMail;
use App\Models\Incident;
use App\Models\IncidentUpdate;
use App\Models\MaintenanceWindow;
use App\Models\Monitoring;
use App\Models\MonitoringDailyResult;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\StatusPage;
use App\Models\StatusPageAnnouncement;
use App\Models\StatusPageSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicStatusPayloadApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_status_page_payload_contains_only_public_status_data(): void
    {
        Date::setTestNow('2026-08-23 10:00:00');
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create([
            'name' => 'Checkout API',
            'target' => 'https://internal.example.test/private-path',
            'auth_username' => 'private-status-user',
            'auth_password' => 'private-status-password',
            'http_headers' => ['Authorization' => 'Bearer private-status-token'],
            'http_body' => 'private-status-request-body',
        ]);
        MonitoringResponse::query()->create([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP,
            'created_at' => Date::now()->subMinutes(2),
            'updated_at' => Date::now()->subMinutes(2),
        ]);
        $statusPage = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Acme Status',
            'slug' => 'acme-status',
            'description' => 'Customer-facing service health.',
            'is_public' => true,
        ]);
        $statusPage->components()->create(['name' => 'Core services', 'position' => 0])
            ->monitorings()
            ->attach($monitoring->id, ['position' => 0]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'consensus_snapshot' => [
                'status' => 'global',
                'affected_locations' => ['de-1'],
                'private_diagnostic' => 'private-consensus-diagnostic',
            ],
            'down_at' => Date::now()->subDay(),
            'up_at' => Date::now()->subHours(23),
        ]);

        $testResponse = $this->getJson(route('public.status.show', $statusPage));
        $testResponse
            ->assertOk()
            ->assertHeader('Cache-Control')
            ->assertJsonPath('data.kind', 'status_page')
            ->assertJsonPath('data.identifier', $statusPage->id)
            ->assertJsonPath('data.components.0.monitorings.0.name', 'Checkout API')
            ->assertJsonPath('data.incidents.0.monitoring_name', 'Checkout API')
            ->assertJsonMissing(['target' => 'https://internal.example.test/private-path']);

        $publicStatusPayload = (string) $testResponse->getContent();
        $this->assertStringNotContainsString('private-status-user', $publicStatusPayload);
        $this->assertStringNotContainsString('private-status-password', $publicStatusPayload);
        $this->assertStringNotContainsString('private-status-token', $publicStatusPayload);
        $this->assertStringNotContainsString('private-status-request-body', $publicStatusPayload);
        $this->assertStringNotContainsString('consensus_snapshot', $publicStatusPayload);
        $this->assertStringNotContainsString('private-consensus-diagnostic', $publicStatusPayload);
        $this->assertStringNotContainsString('http_status_code', $publicStatusPayload);
        $this->assertStringNotContainsString('response_time', $publicStatusPayload);
        $this->assertStringNotContainsString('location_code', $publicStatusPayload);

        $this->getJson(route('public.status.show', ['status' => 'acme-status']))
            ->assertOk()
            ->assertJsonPath('data.identifier', $statusPage->id);
    }

    public function test_public_status_page_calendar_includes_current_intraday_uptime(): void
    {
        Date::setTestNow('2026-08-23 12:00:00');
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create();

        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP,
            'http_status_code' => 200,
            'created_at' => Date::parse('2026-08-23 00:00:00'),
            'updated_at' => Date::parse('2026-08-23 00:00:00'),
        ]);
        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::DOWN,
            'http_status_code' => 503,
            'created_at' => Date::parse('2026-08-23 09:00:00'),
            'updated_at' => Date::parse('2026-08-23 09:00:00'),
        ]);

        $statusPage = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Acme Status',
            'is_public' => true,
        ]);
        $statusPage->components()->create(['name' => 'Core services', 'position' => 0])
            ->monitorings()
            ->attach($monitoring->id, ['position' => 0]);

        $this->getJson(route('public.status.show', $statusPage))
            ->assertOk()
            ->assertJsonPath('data.uptime_calendar.2026-08.days.22.uptime_percentage', 75);
    }

    public function test_public_status_page_batches_latest_location_and_calendar_reads(): void
    {
        Date::setTestNow('2026-08-23 12:00:00');
        $user = $this->user();
        $statusPage = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Batch status', 'is_public' => true]);
        $component = $statusPage->components()->create(['name' => 'Services', 'position' => 0]);
        $monitorings = Monitoring::factory()->count(8)->for($user)->create(['preferred_locations' => ['de-1', 'us-1']]);

        foreach ($monitorings as $position => $monitoring) {
            $component->monitorings()->attach($monitoring->id, ['position' => $position]);
            MaintenanceWindow::query()->create([
                'monitoring_id' => $monitoring->id,
                'starts_at' => '2026-08-23 11:00:00',
                'duration_minutes' => 120,
                'recurrence' => 'weekly',
                'timezone' => 'UTC',
                'enabled' => true,
            ]);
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

        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->getJson(route('public.status.show', $statusPage))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response
            ->assertJsonCount(8, 'data.components.0.monitorings')
            ->assertJsonPath('data.components.0.monitorings.0.maintenance_window.active', true)
            ->assertJsonPath('data.components.0.monitorings.0.maintenance_window.recurring', true);
        $this->assertLessThanOrEqual(6, collect($queries)->filter(static fn (array $query): bool => str_contains($query['query'], 'monitoring_response_results'))->count());
        $this->assertLessThanOrEqual(1, collect($queries)->filter(static fn (array $query): bool => str_contains($query['query'], 'maintenance_windows'))->count());
        $this->assertLessThanOrEqual(4, collect($queries)->filter(static fn (array $query): bool => str_contains($query['query'], 'monitoring_daily_results'))->count());
    }

    public function test_public_status_page_adds_weighted_summary_and_unique_service_history(): void
    {
        Date::setTestNow('2026-08-23 00:00:00');
        $user = $this->user();
        $statusPage = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Weighted status', 'is_public' => true]);
        $firstComponent = $statusPage->components()->create(['name' => 'Core', 'position' => 0]);
        $secondComponent = $statusPage->components()->create(['name' => 'Shared', 'position' => 1]);

        $available = Monitoring::factory()->for($user)->create(['name' => 'Available', 'created_at' => Date::now()->subDays(100)]);
        $mostlyDown = Monitoring::factory()->for($user)->create(['name' => 'Mostly down', 'created_at' => Date::now()->subDays(100)]);
        $firstComponent->monitorings()->attach($available->id, ['position' => 0]);
        $firstComponent->monitorings()->attach($mostlyDown->id, ['position' => 1]);
        $secondComponent->monitorings()->attach($available->id, ['position' => 0]);

        foreach ([[$available, MonitoringStatus::UP, 1440, 0], [$mostlyDown, MonitoringStatus::DOWN, 1, 9]] as [$monitoring, $status, $uptimeMinutes, $downtimeMinutes]) {
            MonitoringResponse::query()->forceCreate([
                'monitoring_id' => $monitoring->id,
                'status' => $status,
                'created_at' => Date::now()->subDays(100),
                'updated_at' => Date::now()->subDays(100),
            ]);
            MonitoringDailyResult::query()->create([
                'monitoring_id' => $monitoring->id,
                'date' => Date::now()->subDay()->toDateString(),
                'uptime_minutes' => $uptimeMinutes,
                'downtime_minutes' => $downtimeMinutes,
                'unknown_minutes' => 0,
                'uptime_total' => $uptimeMinutes > 0 ? 1 : 0,
                'downtime_total' => $downtimeMinutes > 0 ? 1 : 0,
                'unknown_total' => 0,
                'uptime_percentage' => $uptimeMinutes > 0 ? 100 : 0,
                'downtime_percentage' => $downtimeMinutes > 0 ? 100 : 0,
                'unknown_percentage' => 0,
                'incidents_count' => 0,
            ]);
        }
        Incident::query()->create([
            'monitoring_id' => $available->id,
            'down_at' => Date::now()->subDays(2),
            'up_at' => Date::now()->subDays(2)->addHour(),
        ]);

        $response = $this->getJson(route('public.status.show', $statusPage))->assertOk();
        $expectedWeightedUptime = (1440 + 1) / (1440 + 1 + 9) * 100;

        $response
            ->assertJsonPath('data.summary.operational_services', 1)
            ->assertJsonPath('data.summary.total_services', 2)
            ->assertJsonPath('data.summary.incidents_90_days', 1)
            ->assertJsonPath('data.components.0.monitorings.0.status_since', Date::now()->subDays(2)->addHour()->toIso8601String())
            ->assertJsonPath('data.components.0.monitorings.0.uptime.30', 100)
            ->assertJsonPath('data.components.0.monitorings.1.uptime.30', 10)
            ->assertJsonCount(90, 'data.components.0.monitorings.0.daily')
            ->assertJsonPath('data.components.0.monitorings.0.daily.0.uptime_percentage', null)
            ->assertJsonPath('data.components.0.monitorings.0.daily.88.uptime_percentage', 100)
            ->assertJsonPath('data.components.0.monitorings.0.daily.89.uptime_percentage', null);
        $this->assertEqualsWithDelta($expectedWeightedUptime, $response->json('data.summary.uptime_30_days'), 0.0001);
        $this->assertNotEqualsWithDelta(55, (float) $response->json('data.summary.uptime_30_days'), 0.0001);
        $this->assertSame($available->id, $response->json('data.components.1.monitorings.0.id'));
    }

    public function test_public_status_page_incident_summary_counts_more_than_the_list_limit(): void
    {
        Date::setTestNow('2026-08-23 12:00:00');
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create();
        $statusPage = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Incident count', 'is_public' => true]);
        $statusPage->components()->create(['name' => 'Services', 'position' => 0])->monitorings()->attach($monitoring->id);

        foreach (range(1, 12) as $day) {
            Incident::query()->create([
                'monitoring_id' => $monitoring->id,
                'down_at' => Date::now()->subDays($day),
                'up_at' => Date::now()->subDays($day)->addMinutes(15),
            ]);
        }

        $this->getJson(route('public.status.show', $statusPage))
            ->assertOk()
            ->assertJsonPath('data.summary.incidents_90_days', 12)
            ->assertJsonCount(10, 'data.incidents');
    }

    public function test_public_status_payload_shows_every_open_incident_on_both_page_types(): void
    {
        Date::setTestNow('2026-08-23 12:00:00');
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create(['public_label_enabled' => true]);
        $statusPage = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Open incidents', 'is_public' => true]);
        $statusPage->components()->create(['name' => 'Services', 'position' => 0])->monitorings()->attach($monitoring->id);

        foreach (range(1, 12) as $day) {
            $incident = Incident::query()->create([
                'monitoring_id' => $monitoring->id,
                'down_at' => Date::now()->subDays($day),
                'up_at' => null,
            ]);

            if ($day === 1) {
                IncidentUpdate::query()->create([
                    'incident_id' => $incident->id,
                    'status' => IncidentUpdateStatus::INVESTIGATING,
                    'message' => 'Investigating a public incident.',
                ]);
            }
        }

        $this->getJson(route('public.status.show', $statusPage))
            ->assertOk()
            ->assertJsonCount(12, 'data.incidents')
            ->assertJsonPath('data.incidents.0.updates.0.message', 'Investigating a public incident.');
        $this->getJson(route('public.status.show', $monitoring))
            ->assertOk()
            ->assertJsonCount(12, 'data.incidents')
            ->assertJsonPath('data.incidents.0.updates.0.message', 'Investigating a public incident.');
    }

    public function test_public_status_page_query_count_is_constant_for_one_or_many_monitorings(): void
    {
        Date::setTestNow('2026-08-23 12:00:00');
        $user = $this->user();
        $singlePage = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'One service', 'is_public' => true]);
        $singlePage->components()->create(['name' => 'Services', 'position' => 0])
            ->monitorings()->attach(Monitoring::factory()->for($user)->create()->id);
        $manyPage = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Many services', 'is_public' => true]);
        $manyComponent = $manyPage->components()->create(['name' => 'Services', 'position' => 0]);
        foreach (Monitoring::factory()->count(8)->for($user)->create() as $position => $monitoring) {
            $manyComponent->monitorings()->attach($monitoring->id, ['position' => $position]);
        }

        $queryCount = function (StatusPage $statusPage): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->getJson(route('public.status.show', $statusPage))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $this->assertSame($queryCount($singlePage), $queryCount($manyPage));
    }

    public function test_public_status_page_payload_includes_only_an_active_announcement(): void
    {
        $user = $this->user();
        $statusPage = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Acme Status',
            'is_public' => true,
        ]);
        $statusPageAnnouncement = StatusPageAnnouncement::query()->create([
            'status_page_id' => $statusPage->id,
            'title' => 'Scheduled account changes',
            'message' => 'Account changes will be unavailable for a short period.',
        ]);

        $this->getJson(route('public.status.show', $statusPage))
            ->assertOk()
            ->assertJsonPath('data.announcement.title', $statusPageAnnouncement->title)
            ->assertJsonPath('data.announcement.message', $statusPageAnnouncement->message)
            ->assertJsonMissing(['notify_subscribers' => false]);

        $statusPageAnnouncement->update(['dismissed_at' => Date::now()]);
        $this->getJson(route('public.status.show', $statusPage))
            ->assertOk()
            ->assertJsonPath('data.announcement', null);
    }

    public function test_public_status_payload_projects_open_ended_maintenance_windows_safely(): void
    {
        Date::setTestNow('2026-08-23 10:00:00');
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create([
            'maintenance_from' => Date::now()->subMinutes(30),
            'maintenance_until' => null,
            'public_label_enabled' => true,
        ]);
        $statusPage = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Acme Status',
            'is_public' => true,
        ]);
        $statusPage->components()->create(['name' => 'Core services', 'position' => 0])
            ->monitorings()
            ->attach($monitoring->id, ['position' => 0]);

        $expectedKeys = ['starts_at', 'ends_at', 'active', 'recurring'];
        $statusPageWindow = $this->getJson(route('public.status.show', $statusPage))
            ->assertOk()
            ->json('data.components.0.monitorings.0.maintenance_window');
        $monitoringWindow = $this->getJson(route('public.status.show', $monitoring))
            ->assertOk()
            ->json('data.monitoring.maintenance_window');

        foreach ([$statusPageWindow, $monitoringWindow] as $window) {
            $this->assertIsArray($window);
            $this->assertSame($expectedKeys, array_keys($window));
            $this->assertSame($monitoring->maintenance_from->toIso8601String(), $window['starts_at']);
            $this->assertNull($window['ends_at']);
            $this->assertTrue($window['active']);
            $this->assertFalse($window['recurring']);
        }
    }

    public function test_private_public_status_resources_are_not_exposed(): void
    {
        $user = $this->user();
        $statusPage = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Private status',
            'is_public' => false,
        ]);
        $monitoring = Monitoring::factory()->for($user)->create(['public_label_enabled' => false]);

        $this->getJson(route('public.status.show', $statusPage))->assertNotFound();
        $this->getJson(route('public.status.show', $monitoring))->assertNotFound();
    }

    public function test_public_monitoring_payload_keeps_label_details_and_hides_heartbeat_targets(): void
    {
        Date::setTestNow('2026-08-23 12:00:00');
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create([
            'name' => 'Public API',
            'public_label_enabled' => true,
            'target' => 'https://status.example.test/api',
        ]);
        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP,
            'created_at' => Date::today(),
            'updated_at' => Date::today(),
        ]);
        MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP,
            'created_at' => Date::now()->subMinutes(2),
            'updated_at' => Date::now()->subMinutes(2),
        ]);
        $heartbeat = Monitoring::factory()->heartbeat()->for($user)->create([
            'public_label_enabled' => true,
        ]);

        $this->getJson(route('public.status.show', $monitoring))
            ->assertOk()
            ->assertJsonPath('data.kind', 'monitoring')
            ->assertJsonPath('data.monitoring.target', 'https://status.example.test/api')
            ->assertJsonCount(90, 'data.monitoring.daily')
            ->assertJsonPath('data.monitoring.daily.89.uptime_percentage', 100);

        $this->getJson(route('public.status.show', $heartbeat))
            ->assertOk()
            ->assertJsonPath('data.monitoring.target', null)
            ->assertJsonCount(90, 'data.monitoring.daily');
    }

    public function test_public_status_page_subscription_endpoint_sends_confirmation_without_authentication(): void
    {
        Mail::fake();
        $user = $this->user();
        $statusPage = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Acme Status',
            'is_public' => true,
        ]);

        $this->postJson(route('public.status.subscribers.store', $statusPage), ['email' => 'Customer@Example.test'])->assertAccepted()
            ->assertJsonPath('data.message', 'Check your inbox to confirm your subscription.');

        $this->assertDatabaseHas('status_page_subscriptions', [
            'status_page_id' => $statusPage->id,
            'email' => 'customer@example.test',
        ]);
        Mail::assertSent(PublicStatusPageSubscriptionConfirmationMail::class);
    }

    public function test_public_monitoring_subscription_endpoint_sends_confirmation_without_authentication(): void
    {
        Mail::fake();
        $monitoring = Monitoring::factory()->for($this->user())->create(['public_label_enabled' => true]);

        $this->postJson(route('public.status.subscribers.store', $monitoring), ['email' => 'Customer@Example.test'])->assertAccepted()
            ->assertJsonPath('data.message', 'Check your inbox to confirm your subscription.');

        $this->assertDatabaseHas('status_page_subscriptions', [
            'status_page_id' => null,
            'monitoring_id' => $monitoring->id,
            'email' => 'customer@example.test',
        ]);
        Mail::assertSent(PublicStatusPageSubscriptionConfirmationMail::class);
    }

    public function test_public_status_page_confirmation_endpoint_verifies_a_pending_subscription(): void
    {
        $statusPage = StatusPage::query()->create([
            'user_id' => $this->user()->id,
            'name' => 'Acme Status',
            'is_public' => true,
        ]);
        $statusPageSubscription = StatusPageSubscription::query()->create([
            'status_page_id' => $statusPage->id,
            'email' => 'customer@example.test',
            'confirmation_token_hash' => StatusPageSubscription::hashToken('confirmation-token'),
            'unsubscribe_token' => 'unsubscribe-token',
        ]);

        $this->postJson(route('public.status.subscribers.confirm', [
            'status' => $statusPage,
            'token' => 'confirmation-token',
        ]))
            ->assertOk()
            ->assertJsonPath('data.is_public', true);

        $statusPageSubscription->refresh();
        $this->assertTrue($statusPageSubscription->isVerified());
        $this->assertNull($statusPageSubscription->confirmation_token_hash);
    }

    public function test_public_monitoring_confirmation_endpoint_verifies_a_pending_subscription(): void
    {
        $monitoring = Monitoring::factory()->for($this->user())->create(['public_label_enabled' => true]);
        $statusPageSubscriber = StatusPageSubscription::query()->create([
            'status_page_id' => null,
            'monitoring_id' => $monitoring->id,
            'email' => 'customer@example.test',
            'confirmation_token_hash' => StatusPageSubscription::hashToken('confirmation-token'),
            'unsubscribe_token' => 'unsubscribe-token',
        ]);

        $this->postJson(route('public.status.subscribers.confirm', [
            'status' => $monitoring,
            'token' => 'confirmation-token',
        ]))
            ->assertOk()
            ->assertJsonPath('data.is_public', true);

        $statusPageSubscriber->refresh();
        $this->assertTrue($statusPageSubscriber->isVerified());
        $this->assertNull($statusPageSubscriber->confirmation_token_hash);
    }

    public function test_public_confirmation_endpoint_does_not_expose_private_resources_or_accept_unknown_tokens(): void
    {
        $statusPage = StatusPage::query()->create([
            'user_id' => $this->user()->id,
            'name' => 'Private status',
            'is_public' => false,
        ]);
        $publicStatusPage = StatusPage::query()->create([
            'user_id' => $statusPage->user_id,
            'name' => 'Public status',
            'is_public' => true,
        ]);

        $this->postJson(route('public.status.subscribers.confirm', [
            'status' => $statusPage,
            'token' => 'confirmation-token',
        ]))->assertNotFound();

        $this->postJson(route('public.status.subscribers.confirm', [
            'status' => $publicStatusPage,
            'token' => 'confirmation-token',
        ]))->assertNotFound();
    }

    public function test_public_status_page_subscription_endpoint_removes_a_matching_subscription(): void
    {
        $statusPage = StatusPage::query()->create([
            'user_id' => $this->user()->id,
            'name' => 'Acme Status',
            'is_public' => true,
        ]);
        $statusPageSubscription = StatusPageSubscription::query()->create([
            'status_page_id' => $statusPage->id,
            'email' => 'customer@example.test',
            'unsubscribe_token' => 'unsubscribe-token',
            'verified_at' => Date::now(),
        ]);

        $this->deleteJson(route('public.status.subscribers.destroy', [
            'status' => $statusPage,
            'token' => $statusPageSubscription->unsubscribe_token,
        ]), ['email' => 'Customer@Example.test'])
            ->assertOk()
            ->assertJsonPath('data.is_public', true);

        $this->assertDatabaseMissing('status_page_subscriptions', ['id' => $statusPageSubscription->id]);
    }

    public function test_public_unsubscribe_endpoint_removes_a_subscription_after_the_resource_is_unpublished(): void
    {
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create(['public_label_enabled' => false]);
        $statusPageSubscriber = StatusPageSubscription::query()->create([
            'status_page_id' => null,
            'monitoring_id' => $monitoring->id,
            'email' => 'customer@example.test',
            'unsubscribe_token' => 'unsubscribe-token',
            'verified_at' => Date::now(),
        ]);

        $this->deleteJson(route('public.status.subscribers.destroy', [
            'status' => $monitoring,
            'token' => $statusPageSubscriber->unsubscribe_token,
        ]), ['email' => $statusPageSubscriber->email])
            ->assertOk()
            ->assertJsonPath('data.is_public', false);

        $this->assertDatabaseMissing('status_page_subscriptions', ['id' => $statusPageSubscriber->id]);
    }

    public function test_public_unsubscribe_endpoint_requires_the_email_bound_to_the_token(): void
    {
        $statusPage = StatusPage::query()->create([
            'user_id' => $this->user()->id,
            'name' => 'Acme Status',
            'is_public' => true,
        ]);
        $statusPageSubscription = StatusPageSubscription::query()->create([
            'status_page_id' => $statusPage->id,
            'email' => 'customer@example.test',
            'unsubscribe_token' => 'unsubscribe-token',
            'verified_at' => Date::now(),
        ]);

        $this->deleteJson(route('public.status.subscribers.destroy', [
            'status' => $statusPage,
            'token' => $statusPageSubscription->unsubscribe_token,
        ]), ['email' => 'other@example.test'])->assertNotFound();

        $this->assertDatabaseHas('status_page_subscriptions', ['id' => $statusPageSubscription->id]);
    }

    private function user(): User
    {
        return User::factory()->create(['package_id' => Package::factory()->create(['monitoring_limit' => 20])->id]);
    }
}
