<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\ApiKeyAbility;
use App\Enums\TeamRole;
use App\Models\EscalationPolicy;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringNotification;
use App\Models\Package;
use App\Models\Team;
use App\Models\User;
use App\Services\ApiKeyService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InternalUiEscalationPoliciesApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Package::factory()->create();
    }

    public function test_policy_management_is_team_scoped_and_admin_only(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $team = $this->teamWithMembers($admin, $member);
        $payload = $this->policyPayload($member->id);

        $this->actingAs($member)->postJson("/api/teams/{$team->id}/escalation-policies", $payload)->assertForbidden();
        $this->actingAs($outsider)->getJson("/api/teams/{$team->id}/escalation-policies")->assertNotFound();
        $this->actingAs($admin)->postJson("/api/teams/{$team->id}/escalation-policies", $payload)
            ->assertCreated()->assertJsonPath('data.steps.0.target_user.id', $member->id);

        $policy = EscalationPolicy::query()->firstOrFail();
        $this->actingAs($member)->getJson("/api/teams/{$team->id}/escalation-policies/{$policy->id}")
            ->assertOk()->assertJsonPath('data.name', 'Primary');
        $this->actingAs($member)->patchJson("/api/teams/{$team->id}/escalation-policies/{$policy->id}", $payload)->assertForbidden();
        $this->actingAs($admin)->patchJson("/api/teams/{$team->id}/escalation-policies/{$policy->id}", [...$payload, 'name' => 'Updated'])
            ->assertOk()->assertJsonPath('data.name', 'Updated');

        $this->actingAs($admin)->deleteJson("/api/teams/{$team->id}/escalation-policies/{$policy->id}")->assertNoContent();

        $token = $admin->createToken(ApiKeyService::storedName('escalation-policy-scope-test'), [
            ApiKeyAbility::MANAGEMENT_READ->value,
            ApiKeyAbility::MANAGEMENT_WRITE->value,
        ])->plainTextToken;
        auth()->guard('web')->logout();
        $this->withToken($token)->getJson("/api/teams/{$team->id}/escalation-policies")
            ->assertOk()->assertJsonPath('data', []);
    }

    public function test_policy_targets_cannot_reference_another_teams_members_or_schedules(): void
    {
        $admin = User::factory()->create();
        $team = $this->teamWithMembers($admin);
        $otherAdmin = User::factory()->create();
        $otherTeam = $this->teamWithMembers($otherAdmin);
        $schedule = $otherTeam->onCallSchedules()->create(['name' => 'Other team', 'timezone' => 'UTC']);
        $payload = $this->policyPayload($otherAdmin->id);

        $this->actingAs($admin)->postJson("/api/teams/{$team->id}/escalation-policies", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('steps.0.target_user_id');
        $payload['steps'][0] = ['delay_minutes' => 5, 'target_type' => 'on_call', 'target_schedule_id' => $schedule->id];
        $this->actingAs($admin)->postJson("/api/teams/{$team->id}/escalation-policies", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('steps.0.target_schedule_id');
    }

    public function test_preview_at_minute_uses_the_same_on_call_target_as_the_dispatcher(): void
    {
        $start = new CarbonImmutable('2026-03-30 08:00:00', 'UTC');
        Carbon::setTestNow($start);
        try {
            $admin = User::factory()->create(['name' => 'Admin']);
            $member = User::factory()->create(['name' => 'Member']);
            $team = $this->teamWithMembers($admin, $member);
            $schedule = $team->onCallSchedules()->create(['name' => 'Primary', 'timezone' => 'UTC']);
            $layer = $schedule->layers()->create([
                'name' => 'Daily',
                'position' => 0,
                'rotation_type' => 'daily',
                'handoff_time' => '00:00',
                'start_date' => '2026-03-30',
            ]);
            $layer->participants()->create(['user_id' => $admin->id, 'position' => 0]);
            $layer->participants()->create(['user_id' => $member->id, 'position' => 1]);
            $payload = [
                'name' => 'Primary',
                'repeat_count' => 1,
                'steps' => [
                    ['delay_minutes' => 5, 'target_type' => 'on_call', 'target_schedule_id' => $schedule->id],
                    ['delay_minutes' => 10, 'target_type' => 'team_admins'],
                ],
            ];

            $policyId = $this->actingAs($admin)->postJson("/api/teams/{$team->id}/escalation-policies", $payload)
                ->assertCreated()->json('data.id');
            $preview = $this->actingAs($admin)->postJson("/api/teams/{$team->id}/escalation-policies/{$policyId}/preview", ['minute' => 20])
                ->assertOk()->assertJsonPath('data.pages.0.minute', 5)->assertJsonPath('data.pages.0.users.0.id', $admin->id)
                ->assertJsonPath('data.pages.1.minute', 15)->assertJsonPath('data.pages.2.minute', 20);

            $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id, 'escalation_policy_id' => $policyId]);
            $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => $start]);
            Carbon::setTestNow($start->addMinutes(5));
            Artisan::call('notifications:dispatch-incident-escalations');
            $notification = MonitoringNotification::query()->withoutGlobalScopes()
                ->whereJsonContains('metadata->incident_id', $incident->id)->whereNotNull('metadata->escalation_step')->firstOrFail();

            $this->assertSame($preview->json('data.pages.0.users.0.id'), $notification->metadata['escalation_target_user_ids'][0]);
            $this->assertFalse($preview->json('data.pages.0.fallback'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_policy_with_escalation_history_cannot_be_edited_or_deleted(): void
    {
        $admin = User::factory()->create();
        $team = $this->teamWithMembers($admin);
        $payload = $this->policyPayload($admin->id);
        $policyId = $this->actingAs($admin)->postJson("/api/teams/{$team->id}/escalation-policies", $payload)
            ->assertCreated()->json('data.id');
        $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id, 'escalation_policy_id' => $policyId]);
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);

        $this->travel(5)->minutes();
        Artisan::call('notifications:dispatch-incident-escalations');
        $this->assertDatabaseHas('incident_escalations', ['incident_id' => $incident->id]);

        $this->actingAs($admin)->patchJson("/api/teams/{$team->id}/escalation-policies/{$policyId}", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->actingAs($admin)->deleteJson("/api/teams/{$team->id}/escalation-policies/{$policyId}")
            ->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->assertDatabaseHas('incident_escalations', ['incident_id' => $incident->id]);
        $this->assertTrue(DB::table('escalation_policies')->where('id', $policyId)->exists());
    }

    /** @return array{name: string, repeat_count: int, steps: array<int, array<string, mixed>>} */
    private function policyPayload(string $targetUserId): array
    {
        return [
            'name' => 'Primary',
            'repeat_count' => 1,
            'steps' => [
                ['delay_minutes' => 5, 'target_type' => 'user', 'target_user_id' => $targetUserId],
                ['delay_minutes' => 10, 'target_type' => 'team_admins'],
            ],
        ];
    }

    private function teamWithMembers(User $admin, User ...$members): Team
    {
        $team = Team::factory()->create(['created_by_user_id' => $admin->id]);
        $team->memberships()->create(['user_id' => $admin->id, 'role' => TeamRole::ADMIN]);
        foreach ($members as $member) {
            $team->memberships()->create(['user_id' => $member->id, 'role' => TeamRole::MEMBER]);
        }

        return $team;
    }
}
