<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Monitoring;
use App\Models\MonitoringTag;
use App\Models\Package;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;

beforeEach(function (): void {
    Package::factory()->create();
});

it('allows owners to manage tags and forbids another user', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $tag = MonitoringTag::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)->patchJson('/api/monitoring-tags/' . $tag->id, ['name' => 'Important'])->assertOk();
    $this->actingAs($other)->deleteJson('/api/monitoring-tags/' . $tag->id)->assertForbidden();
});

it('returns per item results and continues after an unknown monitoring id', function (): void {
    $owner = User::factory()->create();
    $monitoring = Monitoring::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)->postJson('/api/monitorings/bulk', [
        'monitoring_ids' => [$monitoring->id, '01J00000000000000000000000'],
        'action' => 'pause',
    ])->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.success', true)->assertJsonPath('data.1.success', false);
});

it('forbids read only team members from bulk modifying team monitorings', function (): void {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $team = Team::factory()->create();
    TeamMembership::factory()->create(['team_id' => $team->id, 'user_id' => $owner->id, 'role' => TeamRole::ADMIN]);
    TeamMembership::factory()->create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => TeamRole::MEMBER]);
    $monitoring = Monitoring::factory()->create(['team_id' => $team->id, 'user_id' => null]);

    $this->actingAs($member)->postJson('/api/monitorings/bulk', ['monitoring_ids' => [$monitoring->id], 'action' => 'pause'])
        ->assertOk()->assertJsonPath('data.0.success', false);
});

it('keeps the submitted instant when scheduling maintenance in bulk', function (): void {
    $owner = User::factory()->create();
    $monitoring = Monitoring::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)->postJson('/api/monitorings/bulk', [
        'monitoring_ids' => [$monitoring->id],
        'action' => 'schedule_maintenance',
        'maintenance_from' => '2026-08-10T05:00:00-05:00',
        'maintenance_until' => '2026-08-10T06:00:00-05:00',
    ])->assertOk()->assertJsonPath('data.0.success', true);

    $monitoring->refresh();
    expect($monitoring->maintenance_from->equalTo('2026-08-10T10:00:00Z'))->toBeTrue()
        ->and($monitoring->maintenance_until->equalTo('2026-08-10T11:00:00Z'))->toBeTrue();
});
