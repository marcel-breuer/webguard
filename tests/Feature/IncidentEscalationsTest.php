<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\EscalationPolicy;
use App\Models\EscalationPolicyStep;
use App\Models\Incident;
use App\Models\IncidentTimelineEvent;
use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\MonitoringNotification;
use App\Models\NotificationChannelDelivery;
use App\Models\Package;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IncidentEscalationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Package::factory()->create();
    }

    public function test_it_waits_for_the_first_escalation_delay_and_dispatches_a_due_step_once(): void
    {
        $fixture = $this->createFixture();
        $this->travel(4)->minutes();
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(0, DB::table('incident_escalations')->where('incident_id', $fixture['incident']->id)->count());

        $this->travel(1)->minutes();
        Artisan::call('notifications:dispatch-incident-escalations');
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(1, DB::table('incident_escalations')->where('incident_id', $fixture['incident']->id)->count());
        $this->assertSame(1, IncidentTimelineEvent::query()->where('incident_id', $fixture['incident']->id)->where('title', 'Incident escalation scheduled')->count());
        $this->assertSame(1, $fixture['incident']->fresh()->escalation_step);
    }

    public function test_it_does_not_dispatch_after_acknowledgement_or_during_maintenance(): void
    {
        $fixture = $this->createFixture(0);
        $fixture['incident']->update(['acknowledged_at' => now()]);
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(0, DB::table('incident_escalations')->where('incident_id', $fixture['incident']->id)->count());

        $fixture['incident']->update(['acknowledged_at' => null]);
        $fixture['monitoring']->update(['maintenance_from' => now()->subMinute(), 'maintenance_until' => now()->addMinute()]);
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(0, DB::table('incident_escalations')->where('incident_id', $fixture['incident']->id)->count());
        $this->assertNotNull($fixture['incident']->fresh()->escalation_stopped_at);
    }

    public function test_acknowledgement_after_the_first_step_prevents_the_next_step(): void
    {
        $fixture = $this->createFixture(0);
        EscalationPolicyStep::query()->create([
            'escalation_policy_id' => $fixture['policy']->id,
            'position' => 2,
            'delay_minutes' => 0,
            'target_type' => 'team_admins',
        ]);
        Artisan::call('notifications:dispatch-incident-escalations');
        $fixture['incident']->update(['acknowledged_at' => now()]);
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(1, DB::table('incident_escalations')->where('incident_id', $fixture['incident']->id)->count());
    }

    public function test_acknowledgement_suppresses_a_queued_escalation_notification(): void
    {
        $fixture = $this->createFixture(0);
        Artisan::call('notifications:dispatch-incident-escalations');
        $notification = MonitoringNotification::query()->withoutGlobalScopes()
            ->whereJsonContains('metadata->incident_id', $fixture['incident']->id)
            ->whereNotNull('metadata->escalation_step')->firstOrFail();
        $fixture['incident']->update(['acknowledged_at' => now()]);
        Artisan::call('notifications:dispatch-status-changes');
        $this->assertTrue($notification->fresh()->sent);
        $this->assertSame(0, NotificationChannelDelivery::query()->where('monitoring_notification_id', $notification->id)->count());
        $this->assertNull(DB::table('incident_escalations')->where('monitoring_notification_id', $notification->id)->value('dispatched_at'));
    }

    public function test_it_stops_dispatch_when_its_assigned_policy_has_been_removed(): void
    {
        $fixture = $this->createFixture(0);
        $fixture['incident']->update(['escalation_policy_id' => $fixture['policy']->id]);
        $fixture['policy']->delete();
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(0, DB::table('incident_escalations')->where('incident_id', $fixture['incident']->id)->count());
        $this->assertNotNull($fixture['incident']->fresh()->escalation_stopped_at);
    }

    public function test_it_dispatches_ordered_steps_and_stops_after_recovery(): void
    {
        $fixture = $this->createFixture(5);
        $second = EscalationPolicyStep::query()->create([
            'escalation_policy_id' => $fixture['policy']->id,
            'position' => 2,
            'delay_minutes' => 5,
            'target_type' => 'team_admins',
        ]);
        $this->travel(5)->minutes();
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(1, $fixture['incident']->fresh()->escalation_step);
        $this->travel(5)->minutes();
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(2, $fixture['incident']->fresh()->escalation_step);
        $fixture['incident']->update(['up_at' => now()]);
        $this->travel(10)->minutes();
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(2, DB::table('incident_escalations')->where('incident_id', $fixture['incident']->id)->count());
        $this->assertSame(2, MonitoringNotification::query()->withoutGlobalScopes()->whereJsonContains('metadata->incident_id', $fixture['incident']->id)->whereNotNull('metadata->escalation_step')->count());
    }

    public function test_it_falls_back_to_team_admins_when_the_on_call_schedule_is_empty(): void
    {
        $fixture = $this->createFixture(0);
        $schedule = $fixture['team']->onCallSchedules()->create(['name' => 'Empty', 'timezone' => 'UTC']);
        $fixture['step']->update(['target_type' => 'on_call', 'target_schedule_id' => $schedule->id]);
        Artisan::call('notifications:dispatch-incident-escalations');
        $notification = MonitoringNotification::query()->withoutGlobalScopes()->whereJsonContains('metadata->incident_id', $fixture['incident']->id)->whereNotNull('metadata->escalation_step')->firstOrFail();
        $this->assertSame([$fixture['owner']->id], $notification->metadata['escalation_target_user_ids']);
        $this->assertDatabaseHas('incident_timeline_events', [
            'incident_id' => $fixture['incident']->id,
            'title' => 'Incident escalation fallback',
        ]);
    }

    public function test_it_stores_only_one_slot_for_repeated_scheduler_invocations(): void
    {
        $fixture = $this->createFixture(0);
        Artisan::call('notifications:dispatch-incident-escalations');
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame(1, DB::table('incident_escalations')->where('incident_id', $fixture['incident']->id)->count());
        $this->assertSame(1, MonitoringNotification::query()->withoutGlobalScopes()->whereJsonContains('metadata->incident_id', $fixture['incident']->id)->whereNotNull('metadata->escalation_step')->count());
    }

    public function test_repeat_count_runs_additional_complete_policy_cycles_with_frozen_time(): void
    {
        $fixture = $this->createFixture(5);
        $fixture['policy']->update(['repeat_count' => 1]);
        EscalationPolicyStep::query()->create([
            'escalation_policy_id' => $fixture['policy']->id,
            'position' => 2,
            'delay_minutes' => 5,
            'target_type' => 'team_admins',
        ]);
        foreach (range(1, 4) as $iteration) {
            $this->travel(5)->minutes();
            Artisan::call('notifications:dispatch-incident-escalations');
        }
        $slots = DB::table('incident_escalations')->where('incident_id', $fixture['incident']->id)
            ->orderBy('repeat_iteration')->orderBy('scheduled_for')->get();
        $this->assertCount(4, $slots);
        $this->assertSame([0, 0, 1, 1], $slots->pluck('repeat_iteration')->map(static fn ($value): int => (int) $value)->all());
        $this->assertCount(4, $slots->pluck('monitoring_notification_id')->unique());
        $this->assertSame(1, (int) $fixture['incident']->fresh()->escalation_iteration);
        $this->assertSame(2, (int) $fixture['incident']->fresh()->escalation_step);
    }

    public function test_dispatch_query_count_scales_with_open_incident_count(): void
    {
        Package::factory()->create();
        $owner = User::factory()->create();
        $monitoring = Monitoring::factory()->for($owner)->create();
        foreach (range(1, 25) as $index) {
            Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        Artisan::call('notifications:dispatch-incident-escalations');
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThan(400, $queryCount);
    }

    public function test_private_group_policy_requires_the_owner_to_belong_to_the_policy_team(): void
    {
        $fixture = $this->createFixture(30);
        $privateOwner = User::factory()->create();
        $fixture['team']->memberships()->create(['user_id' => $privateOwner->id, 'role' => 'member']);
        $privateMonitoring = Monitoring::factory()->for($privateOwner)->create();
        $group = MonitoringGroup::factory()->for($privateOwner)->create(['escalation_policy_id' => $fixture['policy']->id]);
        $group->monitorings()->attach($privateMonitoring);
        $privateIncident = Incident::query()->create(['monitoring_id' => $privateMonitoring->id, 'down_at' => now()]);

        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertSame($fixture['policy']->id, $privateIncident->fresh()->escalation_policy_id);

        $outsider = User::factory()->create();
        $otherMonitoring = Monitoring::factory()->for($outsider)->create();
        $otherGroup = MonitoringGroup::factory()->for($outsider)->create(['escalation_policy_id' => $fixture['policy']->id]);
        $otherGroup->monitorings()->attach($otherMonitoring);
        $otherIncident = Incident::query()->create(['monitoring_id' => $otherMonitoring->id, 'down_at' => now()]);
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertNull($otherIncident->fresh()->escalation_policy_id);
        $this->assertNotNull($otherIncident->fresh()->escalation_stopped_at);
    }

    /** @return array{owner: User, team: Team, policy: EscalationPolicy, step: EscalationPolicyStep, monitoring: Monitoring, incident: Incident} */
    private function createFixture(int $delayMinutes = 5): array
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['created_by_user_id' => $owner->id]);
        $team->memberships()->create(['user_id' => $owner->id, 'role' => 'admin']);
        $policy = EscalationPolicy::query()->create(['team_id' => $team->id, 'name' => 'Primary']);
        $step = EscalationPolicyStep::query()->create([
            'escalation_policy_id' => $policy->id,
            'position' => 1,
            'delay_minutes' => $delayMinutes,
            'target_type' => 'team_admins',
        ]);
        $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id, 'escalation_policy_id' => $policy->id]);
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);

        return compact('owner', 'team', 'policy', 'step', 'monitoring', 'incident');
    }
}
