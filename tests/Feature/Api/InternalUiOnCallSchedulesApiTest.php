<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\ApiKeyAbility;
use App\Enums\TeamRole;
use App\Models\OnCallSchedule;
use App\Models\Package;
use App\Models\Team;
use App\Models\User;
use App\Services\ApiKeyService;
use App\Services\Teams\OnCallScheduleResolver;
use App\Services\Teams\TeamMembershipService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class InternalUiOnCallSchedulesApiTest extends TestCase
{
    private string $originalTimezone;

    private string $originalPhpTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalTimezone = (string) config('app.timezone');
        $this->originalPhpTimezone = date_default_timezone_get();
        Package::factory()->create();
    }

    protected function tearDown(): void
    {
        config(['app.timezone' => $this->originalTimezone]);
        date_default_timezone_set($this->originalPhpTimezone);

        parent::tearDown();
    }

    public function test_submitted_override_times_preserve_instants_and_resolve_takeover_boundaries(): void
    {
        config(['app.timezone' => 'Europe/Berlin']);
        date_default_timezone_set('Europe/Berlin');
        $admin = User::factory()->create();
        $takeover = User::factory()->create();
        $team = $this->teamWithMembers($admin, $takeover);
        $schedule = $team->onCallSchedules()->create(['name' => 'Berlin', 'timezone' => 'Europe/Berlin']);
        $layer = $schedule->layers()->create([
            'name' => 'Primary', 'position' => 1, 'rotation_type' => 'daily', 'handoff_time' => '00:00', 'start_date' => '2026-01-01',
        ]);
        $layer->participants()->create(['user_id' => $admin->id, 'position' => 1]);
        $resolver = resolve(OnCallScheduleResolver::class);

        foreach ([
            ['start' => '2026-01-15T17:00:00Z', 'end' => '2026-01-15T19:00:00Z'],
            ['start' => '2026-07-15T17:00:00Z', 'end' => '2026-07-15T19:00:00Z'],
        ] as $dates) {
            $response = $this->actingAs($admin)->postJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}/overrides", [
                'user_id' => $takeover->id,
                'starts_at' => $dates['start'],
                'ends_at' => $dates['end'],
            ])->assertCreated();
            $override = $schedule->overrides()->findOrFail($response->json('data.id'))->fresh();
            $this->assertSame(strtotime($dates['start']), $override->starts_at->getTimestamp());
            $this->assertSame(strtotime($dates['end']), $override->ends_at->getTimestamp());

            $start = strtotime($dates['start']);
            $end = strtotime($dates['end']);
            $this->assertSame($admin->id, $resolver->whoIsOnCall($schedule->fresh(), CarbonImmutable::createFromTimestampUTC($start - 1))?->id);
            $this->assertSame($takeover->id, $resolver->whoIsOnCall($schedule->fresh(), CarbonImmutable::createFromTimestampUTC($start + 1))?->id);
            $this->assertSame($admin->id, $resolver->whoIsOnCall($schedule->fresh(), CarbonImmutable::createFromTimestampUTC($end + 1))?->id);
        }
    }

    public function test_schedule_write_is_admin_only_and_members_can_read(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $team = $this->teamWithMembers($admin, $member);
        $payload = $this->schedulePayload([$admin->id]);
        $this->actingAs($member)->postJson("/api/teams/{$team->id}/on-call-schedules", $payload)->assertForbidden();
        $this->actingAs($outsider)->getJson("/api/teams/{$team->id}/on-call-schedules")->assertNotFound();
        $this->actingAs($admin)->postJson("/api/teams/{$team->id}/on-call-schedules", $payload)->assertCreated();

        $schedule = OnCallSchedule::query()->firstOrFail();
        $this->actingAs($admin)->getJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}")
            ->assertOk()->assertJsonPath('data.coverage_warning', true);
        $this->actingAs($member)->getJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}")
            ->assertOk()->assertJsonPath('data.layers.0.participants.0.id', $admin->id);
        $this->actingAs($member)->patchJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}", $payload)->assertForbidden();
        $this->actingAs($admin)->patchJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}", $payload)->assertOk();

        $overrideResponse = $this->actingAs($admin)->postJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}/overrides", [
            'user_id' => $member->id,
            'starts_at' => '2026-03-30T06:00:00Z',
            'ends_at' => '2026-03-30T10:00:00Z',
        ])->assertCreated();
        $overrideId = $overrideResponse->json('data.id');
        $this->actingAs($member)->deleteJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}/overrides/{$overrideId}")->assertForbidden();
        $this->actingAs($admin)->deleteJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}/overrides/{$overrideId}")->assertNoContent();
        $this->actingAs($admin)->deleteJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}")->assertNoContent();
    }

    public function test_participant_must_be_a_member_of_the_schedule_team(): void
    {
        $admin = User::factory()->create();
        $outsider = User::factory()->create();
        $team = $this->teamWithMembers($admin);

        $this->actingAs($admin)->postJson("/api/teams/{$team->id}/on-call-schedules", $this->schedulePayload([$outsider->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('layers.0.participants.0');
    }

    public function test_on_call_and_escalation_routes_are_available_to_scoped_api_keys_but_calendar_links_are_not(): void
    {
        $admin = User::factory()->create();
        $team = $this->teamWithMembers($admin);
        $schedule = $team->onCallSchedules()->create(['name' => 'Primary', 'timezone' => 'UTC']);
        $schedule->layers()->create([
            'name' => 'Primary layer', 'position' => 1, 'rotation_type' => 'daily', 'handoff_time' => '09:00',
            'start_date' => '2026-01-01',
        ])->participants()->create(['user_id' => $admin->id, 'position' => 1]);
        $token = $admin->createToken(
            ApiKeyService::storedName('on-call-scope-test'),
            [ApiKeyAbility::MANAGEMENT_READ->value, ApiKeyAbility::MANAGEMENT_WRITE->value],
        )->plainTextToken;

        $scheduleList = $this->withToken($token)->getJson("/api/teams/{$team->id}/on-call-schedules");
        $scheduleList->assertOk();
        $scheduleList->assertJsonPath('data.0.id', $schedule->id);
        $this->withToken($token)->getJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}/current")->assertOk();
        $this->withToken($token)->getJson("/api/teams/{$team->id}/escalation-policies")->assertOk();
        $this->withToken($token)->postJson("/api/teams/{$team->id}/on-call-calendar-link")->assertUnauthorized();
    }

    public function test_resolver_applies_layer_order_rotation_override_and_membership(): void
    {
        $admin = User::factory()->create(['name' => 'Admin']);
        $member = User::factory()->create(['name' => 'Member']);
        $team = $this->teamWithMembers($admin, $member);
        $schedule = $team->onCallSchedules()->create(['name' => 'Primary', 'timezone' => 'Europe/Berlin']);
        $inactive = $schedule->layers()->create([
            'name' => 'Weekday layer', 'position' => 0, 'rotation_type' => 'daily', 'handoff_time' => '09:00',
            'start_date' => '2026-03-27', 'weekdays' => [2],
        ]);
        $inactive->participants()->create(['user_id' => $member->id, 'position' => 0]);
        $rotation = $schedule->layers()->create([
            'name' => 'Fallback', 'position' => 1, 'rotation_type' => 'daily', 'handoff_time' => '09:00',
            'start_date' => '2026-03-28',
        ]);
        $rotation->participants()->create(['user_id' => $admin->id, 'position' => 0]);
        $rotation->participants()->create(['user_id' => $member->id, 'position' => 1]);

        $resolver = resolve(OnCallScheduleResolver::class);
        $this->assertSame($admin->id, $resolver->whoIsOnCall($schedule, new CarbonImmutable('2026-03-30 09:00:00', 'Europe/Berlin'))?->id);

        $override = $schedule->overrides()->create([
            'user_id' => $member->id,
            'starts_at' => '2026-03-30 06:00:00',
            'ends_at' => '2026-03-30 10:00:00',
        ]);
        $this->assertSame($member->id, $resolver->whoIsOnCall($schedule, new CarbonImmutable('2026-03-30 09:00:00', 'Europe/Berlin'))?->id);
        $override->delete();

        app(TeamMembershipService::class)->remove($team->memberships()->where('user_id', $member->id)->firstOrFail());
        $this->assertTrue($schedule->fresh()->needs_review);
        $this->assertSame($admin->id, $resolver->whoIsOnCall($schedule, new CarbonImmutable('2026-03-30 09:00:00', 'Europe/Berlin'))?->id);
    }

    public function test_empty_layers_resolve_to_no_on_call_person(): void
    {
        $admin = User::factory()->create();
        $team = $this->teamWithMembers($admin);
        $schedule = $team->onCallSchedules()->create(['name' => 'No coverage', 'timezone' => 'UTC']);
        $layer = $schedule->layers()->create([
            'name' => 'Weekend only', 'position' => 0, 'rotation_type' => 'daily', 'handoff_time' => '09:00',
            'start_date' => '2026-01-01', 'weekdays' => [6, 7],
        ]);
        $layer->participants()->create(['user_id' => $admin->id, 'position' => 0]);

        $this->assertNull(resolve(OnCallScheduleResolver::class)->whoIsOnCall($schedule, new CarbonImmutable('2026-01-05 12:00:00', 'UTC')));
    }

    public function test_next_shifts_returns_fifty_weeks_for_a_weekly_rotation(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $team = $this->teamWithMembers($admin, $member);
        $schedule = $team->onCallSchedules()->create(['name' => 'Weekly', 'timezone' => 'UTC']);
        $layer = $schedule->layers()->create([
            'name' => 'Weekly layer', 'position' => 0, 'rotation_type' => 'weekly', 'handoff_time' => '00:00',
            'start_date' => '2026-01-05',
        ]);
        $layer->participants()->create(['user_id' => $admin->id, 'position' => 0]);
        $layer->participants()->create(['user_id' => $member->id, 'position' => 1]);

        $shifts = resolve(OnCallScheduleResolver::class)->nextShifts($schedule, new CarbonImmutable('2026-03-30 10:00:00', 'UTC'), 50);

        $this->assertCount(50, $shifts);
    }

    public function test_admin_warning_includes_a_future_gap_when_coverage_is_currently_active(): void
    {
        Carbon::setTestNow(new CarbonImmutable('2026-03-30 10:00:00', 'UTC'));
        try {
            $admin = User::factory()->create();
            $team = $this->teamWithMembers($admin);
            $schedule = $team->onCallSchedules()->create(['name' => 'Weekday coverage', 'timezone' => 'UTC']);
            $layer = $schedule->layers()->create([
                'name' => 'Business hours', 'position' => 0, 'rotation_type' => 'daily', 'handoff_time' => '09:00',
                'start_date' => '2026-03-30', 'weekdays' => [1, 2, 3, 4, 5], 'starts_at' => '08:00', 'ends_at' => '18:00',
            ]);
            $layer->participants()->create(['user_id' => $admin->id, 'position' => 0]);

            $this->actingAs($admin)->getJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}/current")
                ->assertOk()->assertJsonPath('data.user.id', $admin->id);
            $this->actingAs($admin)->getJson("/api/teams/{$team->id}/on-call-schedules/{$schedule->id}")
                ->assertOk()->assertJsonPath('data.coverage_warning', true)
                ->assertJsonPath('data.coverage_gaps.0.starts_at', '2026-03-30T18:00:00+00:00');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_overnight_weekday_windows_and_daily_rotations_are_local_across_both_dst_transitions(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $team = $this->teamWithMembers($admin, $member);
        $resolver = resolve(OnCallScheduleResolver::class);

        foreach ([
            ['Europe/Berlin', '2026-03-28', '2026-03-30 09:00:00'],
            ['America/New_York', '2026-03-07', '2026-03-09 09:00:00'],
        ] as [$timezone, $startDate, $afterDst]) {
            $schedule = $team->onCallSchedules()->create(['name' => $timezone, 'timezone' => $timezone]);
            $overnight = $schedule->layers()->create([
                'name' => 'Friday night', 'position' => 0, 'rotation_type' => 'daily', 'handoff_time' => '09:00',
                'start_date' => '2026-03-01', 'weekdays' => [5], 'starts_at' => '22:00', 'ends_at' => '02:00',
            ]);
            $overnight->participants()->create(['user_id' => $member->id, 'position' => 0]);
            $rotation = $schedule->layers()->create([
                'name' => 'Daily', 'position' => 1, 'rotation_type' => 'daily', 'handoff_time' => '09:00',
                'start_date' => $startDate,
            ]);
            $rotation->participants()->create(['user_id' => $admin->id, 'position' => 0]);
            $rotation->participants()->create(['user_id' => $member->id, 'position' => 1]);

            $fridayLate = new CarbonImmutable('2026-03-06 23:00:00', $timezone);
            $saturdayEarly = $fridayLate->addHours(2);
            $saturdayAfterWindow = new CarbonImmutable('2026-03-07 02:00:00', $timezone);
            $this->assertSame($member->id, $resolver->whoIsOnCall($schedule, $fridayLate)?->id);
            $this->assertSame($member->id, $resolver->whoIsOnCall($schedule, $saturdayEarly)?->id);
            $this->assertNull($resolver->whoIsOnCall($schedule, $saturdayAfterWindow));
            $this->assertSame($admin->id, $resolver->whoIsOnCall($schedule, new CarbonImmutable($afterDst, $timezone))?->id);
        }
    }

    public function test_member_gets_a_signed_calendar_link_and_only_their_calendar_is_exposed(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $team = $this->teamWithMembers($admin, $member);
        $schedule = $team->onCallSchedules()->create(['name' => 'Primary & backup', 'timezone' => 'UTC']);
        $layer = $schedule->layers()->create([
            'name' => 'Weekday', 'position' => 0, 'rotation_type' => 'daily', 'handoff_time' => '09:00',
            'start_date' => now()->toDateString(),
        ]);
        $layer->participants()->create(['user_id' => $member->id, 'position' => 0]);
        $calendarLink = $this->actingAs($member)->postJson("/api/teams/{$team->id}/on-call-calendar-link")
            ->assertOk()->json('data.url');

        $this->get($calendarLink)
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertSee('BEGIN:VCALENDAR')
            ->assertSee('SUMMARY:Primary & backup', false);
        $this->get($calendarLink . '&tampered=true')->assertForbidden();
    }

    /** @return array<string, mixed> */
    private function schedulePayload(array $participants): array
    {
        return [
            'name' => 'Primary',
            'timezone' => 'Europe/Berlin',
            'layers' => [[
                'name' => 'Primary layer',
                'rotation_type' => 'custom',
                'rotation_days' => 3,
                'handoff_time' => '09:00',
                'start_date' => '2026-03-28',
                'weekdays' => [1, 2, 3, 4, 5],
                'starts_at' => '08:00',
                'ends_at' => '18:00',
                'participants' => $participants,
            ]],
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
