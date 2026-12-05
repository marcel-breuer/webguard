<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Incident;
use App\Models\IncidentTimelineEvent;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\IncidentAcknowledgementLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Package::factory()->create();
});

function incidentAcknowledgementLinkTestMakeIncident(User $owner, array $monitoringAttributes = []): Incident
{
    $monitoring = Monitoring::factory()->for($owner)->create(['name' => 'Private incident monitor', ...$monitoringAttributes]);

    return Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
}

it('shows a localized confirmation without changing the incident on GET', function (): void {
    $owner = User::factory()->create(['locale' => 'de']);
    $incident = incidentAcknowledgementLinkTestMakeIncident($owner);
    $url = app(IncidentAcknowledgementLink::class)->for($incident, $owner);

    $this->get($url)->assertOk()->assertSee('Vorfall bestätigen')->assertDontSee('Private incident monitor');

    expect($incident->fresh()->acknowledged_at)->toBeNull()
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->count())->toBe(0);
});

it('acknowledges through a signed POST for the personal monitoring owner', function (): void {
    $owner = User::factory()->create();
    $incident = incidentAcknowledgementLinkTestMakeIncident($owner);
    $url = app(IncidentAcknowledgementLink::class)->for($incident, $owner);

    $this->post($url)->assertRedirect();

    expect($incident->fresh()->acknowledged_at)->not->toBeNull()
        ->and($incident->fresh()->acknowledged_by)->toBe($owner->id)
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->count())->toBe(1);
});

it('rejects a team member acknowledgement link', function (): void {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $team = Team::factory()->create();
    TeamMembership::factory()->for($team)->for($owner)->admin()->create();
    TeamMembership::factory()->for($team)->for($member)->create(['role' => TeamRole::MEMBER]);
    $incident = incidentAcknowledgementLinkTestMakeIncident($owner, ['user_id' => null, 'team_id' => $team->id]);
    $url = Illuminate\Support\Facades\URL::temporarySignedRoute(
        'incidents.acknowledge.show',
        now()->addDays(7),
        ['incident' => $incident->getRouteKey(), 'recipient' => $member->getKey()]
    );

    $this->get($url)->assertForbidden();
    $this->post($url)->assertForbidden();

    expect($incident->fresh()->acknowledged_at)->toBeNull();
});

it('allows a current team admin to acknowledge through a recipient-scoped link', function (): void {
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $team = Team::factory()->create();
    TeamMembership::factory()->for($team)->for($owner)->admin()->create();
    TeamMembership::factory()->for($team)->for($admin)->admin()->create();
    $incident = incidentAcknowledgementLinkTestMakeIncident($owner, ['user_id' => null, 'team_id' => $team->id]);
    $url = app(IncidentAcknowledgementLink::class)->for($incident, $admin);

    $this->post($url)->assertRedirect();

    expect($incident->fresh()->acknowledged_by)->toBe($admin->id);
});

it('rejects tampered, expired and wrong-recipient signed links', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $incident = incidentAcknowledgementLinkTestMakeIncident($owner);
    $url = app(IncidentAcknowledgementLink::class)->for($incident, $owner);

    $this->get(str_replace('signature=', 'signature=bad', $url))->assertForbidden();
    $this->post(str_replace('/' . $owner->id . '?', '/' . $other->id . '?', $url))->assertForbidden();

    Carbon::setTestNow(now()->addDays(8));
    $this->get($url)->assertForbidden();
    Carbon::setTestNow();

    expect($incident->fresh()->acknowledged_at)->toBeNull();
});

it('rejects acknowledgement after team membership is removed', function (): void {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $team = Team::factory()->create();
    TeamMembership::factory()->for($team)->for($owner)->admin()->create();
    $membership = TeamMembership::factory()->for($team)->for($member)->create();
    $incident = incidentAcknowledgementLinkTestMakeIncident($owner, ['user_id' => null, 'team_id' => $team->id]);
    $url = app(IncidentAcknowledgementLink::class)->for($incident, $member);

    $membership->delete();

    $this->post($url)->assertForbidden();
    expect($incident->fresh()->acknowledged_at)->toBeNull();
});
