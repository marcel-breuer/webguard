<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Enums\UserRole;
use App\Http\Middleware\BlockDemoWrites;
use App\Http\Middleware\ThrottleDemoSandbox;
use App\Models\Incident;
use App\Models\IncidentTimelineEvent;
use App\Models\MaintenanceWindow;
use App\Models\MobileMaintenanceOperation;
use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\Package;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class DemoSandboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Package::factory()->create(['monitoring_limit' => 100]);
    }

    public function test_demo_can_schedule_and_acknowledge_only_in_the_ui_without_external_effects(): void
    {
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Bus::fake();
        Http::fake();

        $demo = User::factory()->create(['role' => UserRole::DEMO]);
        $monitoring = Monitoring::factory()->for($demo)->create(['team_id' => null]);
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(10)]);
        $this->actingAs($demo);

        $this->withHeader('Idempotency-Key', 'demo-maintenance-01')
            ->postJson(route('app.maintenance.store'), [
                'mode' => 'one_off',
                'scope' => 'monitoring',
                'monitoring_id' => $monitoring->id,
                'maintenance_from' => now()->addDay()->toIso8601String(),
                'maintenance_until' => now()->addDay()->addHour()->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonMissingPath('data._demo_reset_monitoring_ids')
            ->assertJsonMissingPath('data._demo_previous_maintenance');

        $this->postJson(route('app.incidents.acknowledge', ['incident' => $incident->id]))
            ->assertOk()
            ->assertJsonPath('data.acknowledged_at', fn ($value) => is_string($value));

        $this->assertSame($demo->id, $incident->fresh()->acknowledged_by);
        $this->assertDatabaseCount('status_page_maintenance_deliveries', 0);
        $this->assertDatabaseCount('notification_channel_deliveries', 0);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
    }

    public function test_demo_mobile_capabilities_remain_read_only_while_ui_capabilities_are_enabled(): void
    {
        $demo = User::factory()->create(['role' => UserRole::DEMO]);
        $monitoring = Monitoring::factory()->for($demo)->create(['team_id' => null]);
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(5)]);
        $this->actingAs($demo);

        $this->getJson(route('app.maintenance.capabilities'))->assertOk()->assertJsonPath('data.can_schedule', true);
        $this->getJson(route('app.dashboard'))->assertOk()->assertJsonPath('data.capabilities.can_manage_maintenance', true);
        $this->getJson(route('app.monitorings.detail-data', $monitoring))
            ->assertOk()->assertJsonPath('data.incidents.0.acknowledgement.can_acknowledge', true);
        $this->getJson(route('app.incidents.workspace.show', $incident))
            ->assertOk()->assertJsonPath('data.acknowledgement.can_acknowledge', true);
        $this->getJson('/api/mobile/maintenance/capabilities')->assertOk()->assertJsonPath('data.can_schedule', false);
    }

    public function test_demo_mobile_and_external_mutations_remain_blocked(): void
    {
        $demo = User::factory()->create(['role' => UserRole::DEMO]);
        $monitoring = Monitoring::factory()->for($demo)->create(['team_id' => null]);
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(5)]);
        $this->actingAs($demo);

        $this->withHeader('Idempotency-Key', 'external-demo-maintenance')
            ->postJson('/api/mobile/maintenance', [
                'mode' => 'one_off', 'scope' => 'monitoring', 'monitoring_id' => $monitoring->id,
                'maintenance_from' => now()->addDay()->toIso8601String(),
                'maintenance_until' => now()->addDay()->addHour()->toIso8601String(),
            ])->assertForbidden();
        $this->withHeader('Idempotency-Key', 'external-demo-ack')
            ->postJson('/api/mobile/incidents/' . $incident->id . '/acknowledge')->assertForbidden();
        $this->patchJson('/api/mobile/maintenance/recurring/01J00000000000000000000000', ['enabled' => false])->assertForbidden();
        $this->deleteJson('/api/mobile/maintenance/one-off/' . $monitoring->id)->assertForbidden();
        $this->postJson('/api/mobile/push-devices', [])->assertForbidden();
    }

    public function test_demo_api_tokens_cannot_use_the_sandbox_actions(): void
    {
        $demo = User::factory()->create(['role' => UserRole::DEMO]);
        $monitoring = Monitoring::factory()->for($demo)->create(['team_id' => null]);
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(5)]);
        $this->withToken($demo->createToken('demo')->plainTextToken);

        $this->postJson(route('app.incidents.acknowledge', ['incident' => $incident->id]))->assertForbidden();
        $this->postJson(route('app.maintenance.store'), [])->assertForbidden();
        $this->assertNull($incident->fresh()->acknowledged_at);
    }

    public function test_demo_visitors_can_still_sign_out(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::DEMO]), 'web');

        $this->postJson(route('app.session.destroy'))->assertSuccessful();
        $this->assertGuest('web');
    }

    public function test_demo_scheduling_rejects_team_and_mixed_group_targets_and_enforces_limits(): void
    {
        $demo = User::factory()->create(['role' => UserRole::DEMO]);
        $private = Monitoring::factory()->for($demo)->create(['team_id' => null]);
        $other = User::factory()->create();
        $foreign = Monitoring::factory()->for($other)->create(['team_id' => null]);
        $team = Team::factory()->create(['created_by_user_id' => $demo->id]);
        $team->memberships()->create(['user_id' => $demo->id, 'role' => TeamRole::ADMIN]);
        $teamMonitoring = Monitoring::factory()->for($team)->create(['user_id' => null]);
        $group = MonitoringGroup::factory()->for($demo)->create();
        $group->monitorings()->attach([$private->id, $foreign->id]);
        $this->assertDatabaseCount('monitoring_group_monitoring', 2);
        $this->assertSame(2, Monitoring::query()->whereHas('groups', fn ($query) => $query->whereKey($group->id))->count());
        $this->assertSame(1, Monitoring::query()->manageableBy($demo)->where('user_id', $demo->id)->whereNull('team_id')->whereHas('groups', fn ($query) => $query->whereKey($group->id))->count());
        $this->actingAs($demo);

        $payload = [
            'mode' => 'one_off',
            'scope' => 'group',
            'monitoring_group_id' => $group->id,
            'maintenance_from' => now()->addDay()->toIso8601String(),
            'maintenance_until' => now()->addDay()->addHour()->toIso8601String(),
        ];
        $mixedResponse = $this->withHeader('Idempotency-Key', 'demo-mixed-group')->postJson(route('app.maintenance.store'), $payload);
        $this->assertSame(422, $mixedResponse->getStatusCode(), json_encode($mixedResponse->json()));
        $this->withHeader('Idempotency-Key', 'demo-team-target')->postJson(route('app.maintenance.store'), [
            ...$payload, 'scope' => 'monitoring', 'monitoring_id' => $teamMonitoring->id,
        ])->assertUnprocessable();
        $this->withHeader('Idempotency-Key', 'demo-mixed-recurring')->postJson(route('app.maintenance.store'), [
            'mode' => 'recurring', 'scope' => 'group', 'monitoring_group_id' => $group->id,
            'recurring_starts_at' => now()->addDay()->toIso8601String(),
            'recurring_duration_minutes' => 60, 'recurrence' => 'weekly', 'recurring_timezone' => 'Europe/Berlin',
        ])->assertUnprocessable();
        $this->withHeader('Idempotency-Key', 'demo-missing-end')->postJson(route('app.maintenance.store'), [
            ...$payload,
            'scope' => 'monitoring',
            'monitoring_id' => $private->id,
            'maintenance_until' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors(['maintenance_until']);
        $this->withHeader('Idempotency-Key', 'demo-too-far')->postJson(route('app.maintenance.store'), [
            ...$payload,
            'scope' => 'monitoring',
            'monitoring_id' => $private->id,
            'maintenance_from' => now()->addDays(91)->toIso8601String(),
        ])->assertUnprocessable();
        $this->withHeader('Idempotency-Key', 'demo-too-long')->postJson(route('app.maintenance.store'), [
            ...$payload, 'scope' => 'monitoring', 'monitoring_id' => str_repeat('x', 27),
        ])->assertUnprocessable();
        $this->withHeader('Idempotency-Key', 'demo-too-long-end')->postJson(route('app.maintenance.store'), [
            ...$payload, 'scope' => 'monitoring', 'monitoring_id' => $private->id,
            'maintenance_until' => now()->addDays(32)->toIso8601String(),
        ])->assertUnprocessable();
        $this->withHeader('Idempotency-Key', 'demo-too-far-recurring')->postJson(route('app.maintenance.store'), [
            'mode' => 'recurring', 'scope' => 'monitoring', 'monitoring_id' => $private->id,
            'recurring_starts_at' => now()->addDays(91)->toIso8601String(),
            'recurring_duration_minutes' => 60, 'recurrence' => 'weekly', 'recurring_timezone' => 'Europe/Berlin',
        ])->assertUnprocessable();

        for ($index = 0; $index < 20; $index++) {
            $this->withHeader('Idempotency-Key', 'demo-window-' . $index)->postJson(route('app.maintenance.store'), [
                ...$payload,
                'scope' => 'monitoring',
                'monitoring_id' => $private->id,
            ])->assertCreated();
        }

        $this->withHeader('Idempotency-Key', 'demo-window-over-limit')
            ->postJson(route('app.maintenance.store'), [...$payload, 'scope' => 'monitoring', 'monitoring_id' => $private->id])
            ->assertUnprocessable();
        $this->assertSame(20, MobileMaintenanceOperation::query()->where('user_id', $demo->id)->where('operation', 'schedule')->count());
    }

    public function test_demo_reset_reverts_visitor_changes_and_preserves_curated_maintenance(): void
    {
        $demo = User::factory()->create(['role' => UserRole::DEMO]);
        $curatedFrom = Carbon::parse('2026-12-27 10:00:00', config('app.timezone'));
        $curatedUntil = Carbon::parse('2026-12-27 11:00:00', config('app.timezone'));
        $monitoring = Monitoring::factory()->for($demo)->create([
            'team_id' => null,
            'maintenance_from' => $curatedFrom,
            'maintenance_until' => $curatedUntil,
        ]);
        $otherUser = User::factory()->create();
        $otherMonitoring = Monitoring::factory()->for($otherUser)->create([
            'team_id' => null,
            'maintenance_from' => $curatedFrom,
            'maintenance_until' => $curatedUntil,
        ]);
        $nextEscalationAt = now()->addMinutes(10);
        $incident = Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => now()->subMinutes(5),
            'next_escalation_at' => $nextEscalationAt,
        ]);
        $foreignIncident = Incident::query()->create([
            'monitoring_id' => $otherMonitoring->id,
            'down_at' => now()->subMinutes(5),
            'acknowledged_at' => now()->subMinute(),
            'acknowledged_by' => $demo->id,
            'escalation_stopped_at' => now()->subMinute(),
        ]);
        $this->actingAs($demo);
        $this->withHeader('Idempotency-Key', 'demo-reset-window')->postJson(route('app.maintenance.store'), [
            'mode' => 'one_off',
            'scope' => 'monitoring',
            'monitoring_id' => $monitoring->id,
            'maintenance_from' => now()->addDays(2)->toIso8601String(),
            'maintenance_until' => now()->addDays(2)->addHour()->toIso8601String(),
        ])->assertCreated();
        $this->postJson(route('app.incidents.acknowledge', ['incident' => $incident->id]))->assertOk();
        $acknowledgementOperation = MobileMaintenanceOperation::query()->where('user_id', $demo->id)->where('operation', 'acknowledge')->firstOrFail();
        self::assertNotNull($acknowledgementOperation->result['next_escalation_at']);
        $this->withHeader('Idempotency-Key', 'demo-reset-recurring')->postJson(route('app.maintenance.store'), [
            'mode' => 'recurring',
            'scope' => 'monitoring',
            'monitoring_id' => $monitoring->id,
            'recurring_starts_at' => now()->addDays(3)->toIso8601String(),
            'recurring_duration_minutes' => 60,
            'recurrence' => 'weekly',
            'recurring_timezone' => 'Europe/Berlin',
        ])->assertCreated();
        $createdWindowId = MobileMaintenanceOperation::query()->where('user_id', $demo->id)->whereNotNull('maintenance_window_id')->value('maintenance_window_id');
        self::assertNotNull($createdWindowId);
        self::assertDatabaseHas('incident_timeline_events', ['incident_id' => $incident->id, 'source_type' => 'acknowledgement', 'actor_user_id' => $demo->id]);
        $curatedEvent = IncidentTimelineEvent::query()->create([
            'incident_id' => $foreignIncident->id,
            'actor_user_id' => $demo->id,
            'title' => 'Unrelated acknowledgement',
            'occurred_at' => now(),
            'source_type' => 'acknowledgement',
        ]);
        MobileMaintenanceOperation::query()->create([
            'user_id' => $demo->id,
            'idempotency_key' => 'foreign-maintenance-reset-target',
            'fingerprint' => hash('sha256', 'foreign-maintenance-reset-target'),
            'operation' => 'schedule',
            'result' => [
                'kind' => 'one_off',
                '_demo_reset_monitoring_ids' => [$otherMonitoring->id],
                '_demo_previous_maintenance' => [$otherMonitoring->id => ['maintenance_from' => null, 'maintenance_until' => null]],
                '_demo_planned_maintenance' => ['maintenance_from' => $curatedFrom->toIso8601String(), 'maintenance_until' => $curatedUntil->toIso8601String()],
            ],
        ]);
        MobileMaintenanceOperation::query()->create([
            'user_id' => $demo->id,
            'idempotency_key' => 'foreign-incident-reset-target',
            'fingerprint' => hash('sha256', 'foreign-incident-reset-target'),
            'operation' => 'acknowledge',
            'result' => ['incident_id' => $foreignIncident->id],
        ]);
        MobileMaintenanceOperation::query()->create([
            'user_id' => $otherUser->id,
            'idempotency_key' => 'other-user-operation',
            'fingerprint' => hash('sha256', 'other-user-operation'),
            'operation' => 'schedule',
            'result' => ['kind' => 'one_off'],
        ]);

        $this->artisan('demo:reset')->assertSuccessful();
        $this->assertTrue($monitoring->fresh()->maintenance_from->equalTo($curatedFrom), (string) $monitoring->fresh()->maintenance_from);
        $this->assertTrue($monitoring->fresh()->maintenance_until->equalTo($curatedUntil));
        $this->assertDatabaseMissing('mobile_maintenance_operations', ['user_id' => $demo->id]);
        $this->assertDatabaseHas('mobile_maintenance_operations', ['user_id' => $otherUser->id, 'idempotency_key' => 'other-user-operation']);
        $this->assertDatabaseMissing('maintenance_windows', ['id' => $createdWindowId]);
        self::assertNull($incident->fresh()->acknowledged_at);
        self::assertNull($incident->fresh()->acknowledged_by);
        self::assertNull($incident->fresh()->escalation_stopped_at);
        self::assertSame($nextEscalationAt->format('Y-m-d H:i:s'), $incident->fresh()->next_escalation_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseMissing('incident_timeline_events', ['incident_id' => $incident->id, 'actor_user_id' => $demo->id, 'source_type' => 'acknowledgement']);
        self::assertNotNull($foreignIncident->fresh()->acknowledged_at);
        $this->assertDatabaseHas('incident_timeline_events', ['id' => $curatedEvent->id]);
        $this->assertTrue($otherMonitoring->fresh()->maintenance_from->equalTo($curatedFrom));
        $this->artisan('demo:reset')->assertSuccessful();
        $this->assertTrue($monitoring->fresh()->maintenance_from->equalTo($curatedFrom));
    }

    public function test_demo_write_guard_blocks_every_write_route_that_is_not_listed(): void
    {
        $demo = User::factory()->create(['role' => UserRole::DEMO]);
        Monitoring::factory()->for($demo)->create(['team_id' => null]);
        $guard = app(BlockDemoWrites::class);
        $allowed = [
            'app.maintenance.store' => 'demo visitors may schedule bounded private maintenance',
            'app.incidents.acknowledge' => 'demo visitors may acknowledge their own incidents',
            'app.session.destroy' => 'signing out',
            'app.appearance.update' => 'display preference',
            'app.locale.update' => 'display preference',
            'app.notifications.read-all' => 'read marker only',
            'app.notifications.read' => 'read marker only',
            'app.config.plan' => 'dry run without changes',
            'mobile.logout' => 'signing out',
            'mobile.notification-board.read-all' => 'read marker only',
            'mobile.notification-board.read' => 'read marker only',
        ];
        foreach (Route::getRoutes() as $route) {
            if (! (str_starts_with((string) $route->getName(), 'app.')
                || str_starts_with((string) $route->getName(), 'mobile.')
                || str_starts_with((string) $route->getName(), 'api-keys.'))
                || ! array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
                continue;
            }

            // Login has no authenticated user yet.
            if ($route->getName() === 'mobile.login') {
                continue;
            }

            self::assertContains(BlockDemoWrites::class, $route->gatherMiddleware(), (string) $route->getName());
            $isAllowed = isset($allowed[$route->getName()]);
            foreach (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) as $method) {
                $request = Request::create('/' . $route->uri(), $method);
                $request->setRouteResolver(static fn () => $route);
                $request->setUserResolver(static fn () => $demo);
                try {
                    $response = $guard->handle($request, static fn () => response()->noContent());
                    $statusCode = $response->getStatusCode();
                } catch (HttpExceptionInterface $exception) {
                    $statusCode = $exception->getStatusCode();
                }
                self::assertSame($isAllowed ? 204 : 403, $statusCode, (string) $route->getName() . ' ' . $method);
            }
        }
        foreach (array_keys($allowed) as $name) {
            self::assertTrue(Route::has($name), $name);
        }
    }

    public function test_demo_sandbox_throttle_is_user_scoped_and_does_not_limit_regular_users(): void
    {
        $demo = User::factory()->create(['role' => UserRole::DEMO]);
        $regular = User::factory()->create();
        $middleware = app(ThrottleDemoSandbox::class);

        foreach ([$demo, $regular] as $user) {
            $request = Request::create('/api/maintenance', 'POST');
            $request->setUserResolver(static fn () => $user);

            for ($attempt = 1; $attempt <= 31; $attempt++) {
                $response = $middleware->handle($request, static fn () => response()->noContent());
                self::assertSame($user->isDemo() && $attempt === 31 ? 429 : 204, $response->getStatusCode());
            }
        }
    }

    public function test_demo_reset_is_scheduled_hourly_without_overlap(): void
    {
        $event = collect(Schedule::events())->first(fn ($event): bool => str_contains($event->command, 'demo:reset'));

        self::assertNotNull($event);
        self::assertSame('0 * * * *', $event->expression);
        self::assertTrue($event->withoutOverlapping);
    }
}
