<?php

declare(strict_types=1);

use App\Actions\Incidents\AcknowledgeIncident;
use App\Enums\NotificationDeliveryStatus;
use App\Enums\TeamRole;
use App\Models\Incident;
use App\Models\IncidentTimelineEvent;
use App\Models\Monitoring;
use App\Models\MonitoringNotification;
use App\Models\MonitoringNotificationPreference;
use App\Models\NotificationChannelDelivery;
use App\Models\Package;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Package::factory()->create();
});

it('acknowledges an open incident once and keeps the original actor', function (): void {
    $user = User::factory()->create();
    $monitoring = Monitoring::factory()->for($user)->create();
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
    $action = app(AcknowledgeIncident::class);

    expect($action->execute($incident, $user))->toBeTrue()
        ->and($action->execute($incident->fresh(), $user))->toBeFalse()
        ->and($incident->fresh()->acknowledged_by)->toBe($user->id)
        ->and($incident->fresh()->acknowledged_at)->not->toBeNull()
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->count())->toBe(1)
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->firstOrFail()->actor->is($user))->toBeTrue();
});

it('allows only team admins to acknowledge team incidents through the action', function (): void {
    $admin = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $team = Team::factory()->create(['created_by_user_id' => $admin->id]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $admin->id, 'role' => TeamRole::ADMIN]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => TeamRole::MEMBER]);
    $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
    $action = app(AcknowledgeIncident::class);

    expect(fn () => $action->execute($incident, $member))->toThrow(AuthorizationException::class)
        ->and(fn () => $action->execute($incident, $outsider))->toThrow(AuthorizationException::class)
        ->and($action->execute($incident, $admin))->toBeTrue()
        ->and($incident->fresh()->acknowledged_by)->toBe($admin->id);
});

it('does not acknowledge resolved incidents', function (): void {
    $user = User::factory()->create();
    $monitoring = Monitoring::factory()->for($user)->create();
    $incident = Incident::query()->create([
        'monitoring_id' => $monitoring->id,
        'down_at' => now()->subMinute(),
        'up_at' => now(),
    ]);

    expect(app(AcknowledgeIncident::class)->execute($incident, $user))->toBeFalse()
        ->and($incident->fresh()->acknowledged_at)->toBeNull()
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->count())->toBe(0);
});

it('unacknowledges an open incident once with an actor-attributed timeline event', function (): void {
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $team = Team::factory()->create(['created_by_user_id' => $owner->id]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $owner->id, 'role' => TeamRole::ADMIN]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $admin->id, 'role' => TeamRole::ADMIN]);
    $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
    $action = app(AcknowledgeIncident::class);

    expect($action->execute($incident, $owner))->toBeTrue()
        ->and($action->unacknowledge($incident->fresh(), $admin))->toBeTrue()
        ->and($action->unacknowledge($incident->fresh(), $admin))->toBeFalse()
        ->and($incident->fresh()->acknowledged_at)->toBeNull()
        ->and($incident->fresh()->acknowledged_by)->toBeNull()
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->orderBy('occurred_at')->get(['title', 'actor_user_id'])->toArray())
        ->toBe([
            ['title' => 'Incident acknowledged', 'actor_user_id' => $owner->id],
            ['title' => 'Incident unacknowledged', 'actor_user_id' => $admin->id],
        ]);
});

it('allows a private monitoring owner to unacknowledge an incident', function (): void {
    $owner = User::factory()->create();
    $monitoring = Monitoring::factory()->for($owner)->create();
    $incident = Incident::query()->create([
        'monitoring_id' => $monitoring->id,
        'down_at' => now(),
        'acknowledged_at' => now(),
    ]);

    expect(app(AcknowledgeIncident::class)->unacknowledge($incident, $owner))->toBeTrue()
        ->and($incident->fresh()->acknowledged_at)->toBeNull()
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->firstOrFail()->actor_user_id)->toBe($owner->id);
});

it('denies members and outsiders from unacknowledging a team incident', function (): void {
    $admin = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $team = Team::factory()->create(['created_by_user_id' => $admin->id]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $admin->id, 'role' => TeamRole::ADMIN]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => TeamRole::MEMBER]);
    $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id]);
    $incident = Incident::query()->create([
        'monitoring_id' => $monitoring->id,
        'down_at' => now(),
        'acknowledged_at' => now(),
        'acknowledged_by' => $admin->id,
    ]);
    $action = app(AcknowledgeIncident::class);

    expect(fn () => $action->unacknowledge($incident, $member))->toThrow(AuthorizationException::class)
        ->and(fn () => $action->unacknowledge($incident, $outsider))->toThrow(AuthorizationException::class)
        ->and($incident->fresh()->acknowledged_at)->not->toBeNull()
        ->and($incident->fresh()->acknowledged_by)->toBe($admin->id)
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->count())->toBe(0);
});

it('does not unacknowledge resolved incidents', function (): void {
    $user = User::factory()->create();
    $monitoring = Monitoring::factory()->for($user)->create();
    $incident = Incident::query()->create([
        'monitoring_id' => $monitoring->id,
        'down_at' => now()->subMinute(),
        'up_at' => now(),
        'acknowledged_at' => now()->subSeconds(30),
        'acknowledged_by' => $user->id,
    ]);

    expect(app(AcknowledgeIncident::class)->unacknowledge($incident, $user))->toBeFalse()
        ->and($incident->fresh()->acknowledged_at)->not->toBeNull()
        ->and($incident->fresh()->acknowledged_by)->toBe($user->id)
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->count())->toBe(0);
});

it('keeps acknowledgement time if the acknowledging user is deleted', function (): void {
    $acknowledger = User::factory()->create();
    $team = Team::factory()->create(['created_by_user_id' => $acknowledger->id]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $acknowledger->id, 'role' => TeamRole::ADMIN]);
    $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);

    app(AcknowledgeIncident::class)->execute($incident, $acknowledger);
    $acknowledgedAt = $incident->fresh()->acknowledged_at;
    $acknowledger->delete();

    expect($incident->fresh()->acknowledged_by)->toBeNull()
        ->and($incident->fresh()->acknowledged_at->equalTo($acknowledgedAt))->toBeTrue()
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->firstOrFail()->actor_user_id)->toBeNull();
});

it('clears acknowledgement on recovery while preserving its timeline event', function (): void {
    $user = User::factory()->create();
    $monitoring = Monitoring::factory()->for($user)->create();
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);

    app(AcknowledgeIncident::class)->execute($incident, $user);
    $incident->update(['up_at' => now()]);

    expect($incident->fresh()->acknowledged_at)->toBeNull()
        ->and($incident->fresh()->acknowledged_by)->toBeNull()
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->count())->toBe(1)
        ->and(IncidentTimelineEvent::query()->where('incident_id', $incident->id)->firstOrFail()->actor_user_id)->toBe($user->id);

    $reopened = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);

    expect($reopened->acknowledged_at)->toBeNull()
        ->and(app(AcknowledgeIncident::class)->execute($reopened, $user))->toBeTrue()
        ->and(IncidentTimelineEvent::query()->where('incident_id', $reopened->id)->count())->toBe(1);
});

it('keeps repeat alerts disabled by default and creates no slots', function (): void {
    $user = User::factory()->create();
    $monitoring = Monitoring::factory()->for($user)->create();
    Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subHour()]);

    Artisan::call('notifications:dispatch-incident-repeats');

    expect(DB::table('incident_repeat_alerts')->count())->toBe(0)
        ->and(MonitoringNotification::query()->where('type', 'status_change')->count())->toBe(1);
});

it('claims due repeat slots once and stops at the global attempt limit', function (): void {
    $user = User::factory()->create();
    $monitoring = Monitoring::factory()->for($user)->create(['incident_repeat_interval_minutes' => 1]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(20)]);
    $initial = MonitoringNotification::query()->withoutGlobalScopes()->where('monitoring_id', $monitoring->id)->firstOrFail();
    $initial->update(['sent' => true]);
    NotificationChannelDelivery::query()->create([
        'user_id' => $user->id,
        'monitoring_notification_id' => $initial->id,
        'channel' => 'email',
        'event_type' => 'incident',
        'status' => NotificationDeliveryStatus::SENT,
        'payload' => [],
        'sent_at' => now(),
    ]);

    foreach (range(1, 7) as $_) {
        Artisan::call('notifications:dispatch-incident-repeats');
    }

    expect(DB::table('incident_repeat_alerts')->where('incident_id', $incident->id)->count())->toBe(5)
        ->and(MonitoringNotification::query()->where('monitoring_id', $monitoring->id)->count())->toBe(6);

    expect(DB::table('incident_repeat_alerts')->insertOrIgnore([
        'id' => (string) Illuminate\Support\Str::ulid(),
        'incident_id' => $incident->id,
        'attempt' => 1,
        'scheduled_for' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toBe(0)
        ->and(DB::table('incident_repeat_alerts')->where('incident_id', $incident->id)->count())->toBe(5);
});

it('resumes repeat alerts after an authorized unacknowledgement when attempts remain', function (): void {
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $team = Team::factory()->create(['created_by_user_id' => $owner->id]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $owner->id, 'role' => TeamRole::ADMIN]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $admin->id, 'role' => TeamRole::ADMIN]);
    $monitoring = Monitoring::factory()->create([
        'user_id' => null,
        'team_id' => $team->id,
        'incident_repeat_interval_minutes' => 1,
    ]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(20)]);
    $initial = MonitoringNotification::query()->withoutGlobalScopes()->where('monitoring_id', $monitoring->id)->firstOrFail();
    $initial->update(['sent' => true]);
    NotificationChannelDelivery::query()->create([
        'user_id' => $owner->id,
        'monitoring_notification_id' => $initial->id,
        'channel' => 'email',
        'event_type' => 'incident',
        'status' => NotificationDeliveryStatus::SENT,
        'payload' => [],
        'sent_at' => now(),
    ]);

    Artisan::call('notifications:dispatch-incident-repeats');
    app(AcknowledgeIncident::class)->execute($incident, $owner);
    Artisan::call('notifications:dispatch-incident-repeats');
    expect(DB::table('incident_repeat_alerts')->where('incident_id', $incident->id)->pluck('attempt')->all())->toBe([1]);

    expect(app(AcknowledgeIncident::class)->unacknowledge($incident->fresh(), $admin))->toBeTrue();
    Artisan::call('notifications:dispatch-incident-repeats');

    expect(DB::table('incident_repeat_alerts')->where('incident_id', $incident->id)->orderBy('attempt')->pluck('attempt')->all())->toBe([1, 2]);
});

it('waits for the configured interval and does not create repeats after acknowledgement', function (): void {
    $user = User::factory()->create();
    $monitoring = Monitoring::factory()->for($user)->create(['incident_repeat_interval_minutes' => 5]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(4)]);
    $initial = MonitoringNotification::query()->withoutGlobalScopes()->where('monitoring_id', $monitoring->id)->firstOrFail();
    $initial->update(['sent' => true]);
    NotificationChannelDelivery::query()->create([
        'user_id' => $user->id,
        'monitoring_notification_id' => $initial->id,
        'channel' => 'email',
        'event_type' => 'incident',
        'status' => NotificationDeliveryStatus::SENT,
        'payload' => [],
        'sent_at' => now(),
    ]);

    Artisan::call('notifications:dispatch-incident-repeats');
    expect(DB::table('incident_repeat_alerts')->count())->toBe(0);

    app(AcknowledgeIncident::class)->execute($incident, $user);
    Artisan::call('notifications:dispatch-incident-repeats');
    expect(DB::table('incident_repeat_alerts')->count())->toBe(0);
});

it('does not queue repeats after recovery', function (): void {
    $user = User::factory()->create();
    $monitoring = Monitoring::factory()->for($user)->create(['incident_repeat_interval_minutes' => 1]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(20)]);
    $initial = MonitoringNotification::query()->withoutGlobalScopes()->where('monitoring_id', $monitoring->id)->firstOrFail();
    $initial->update(['sent' => true]);
    NotificationChannelDelivery::query()->create([
        'user_id' => $user->id,
        'monitoring_notification_id' => $initial->id,
        'channel' => 'email',
        'event_type' => 'incident',
        'status' => NotificationDeliveryStatus::SENT,
        'payload' => [],
        'sent_at' => now(),
    ]);
    $incident->update(['up_at' => now()]);

    Artisan::call('notifications:dispatch-incident-repeats');

    expect(DB::table('incident_repeat_alerts')->where('incident_id', $incident->id)->count())->toBe(0);
});

it('repeats only the original recipients channels and records each delivery', function (): void {
    Mail::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);
    $admin = User::factory()->create(['notification_channels' => ['email' => ['enabled' => true]]]);
    $member = User::factory()->create(['notification_channels' => ['telegram' => [
        'enabled' => true,
        'bot_token' => 'test-token',
        'chat_id' => '42',
    ]]]);
    $other = User::factory()->create(['notification_channels' => ['email' => ['enabled' => true]]]);
    $team = Team::factory()->create(['created_by_user_id' => $admin->id]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $admin->id, 'role' => TeamRole::ADMIN]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => TeamRole::MEMBER]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $other->id, 'role' => TeamRole::MEMBER]);
    $monitoring = Monitoring::factory()->create([
        'user_id' => null,
        'team_id' => $team->id,
        'incident_repeat_interval_minutes' => 1,
    ]);
    foreach ([[$admin, ['email']], [$member, ['telegram']], [$other, ['email']]] as [$recipient, $channels]) {
        MonitoringNotificationPreference::query()->create([
            'monitoring_id' => $monitoring->id,
            'user_id' => $recipient->id,
            'notification_on_failure' => true,
            'notification_channels' => $channels,
        ]);
    }
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(20)]);
    $initial = MonitoringNotification::query()->withoutGlobalScopes()->where('monitoring_id', $monitoring->id)->firstOrFail();
    $initial->update(['sent' => true]);
    foreach ([[$admin, 'email'], [$member, 'telegram']] as [$recipient, $channel]) {
        NotificationChannelDelivery::query()->create([
            'user_id' => $recipient->id,
            'monitoring_notification_id' => $initial->id,
            'channel' => $channel,
            'event_type' => 'incident',
            'status' => NotificationDeliveryStatus::SENT,
            'payload' => [],
            'sent_at' => now(),
        ]);
    }

    Artisan::call('notifications:dispatch-incident-repeats');
    $repeat = MonitoringNotification::query()->withoutGlobalScopes()
        ->where('monitoring_id', $monitoring->id)
        ->where('id', '!=', $initial->id)
        ->firstOrFail();
    Artisan::call('notifications:dispatch-status-changes');

    $repeatDeliveries = NotificationChannelDelivery::query()
        ->where('monitoring_notification_id', $repeat->id)
        ->get(['user_id', 'channel', 'status'])
        ->mapWithKeys(fn (NotificationChannelDelivery $delivery): array => [$delivery->user_id => [$delivery->channel, $delivery->status->value]])
        ->all();
    ksort($repeatDeliveries);
    expect($repeatDeliveries)->toHaveCount(2)
        ->and($repeatDeliveries[$admin->id] ?? null)->toBe(['email', NotificationDeliveryStatus::SENT->value])
        ->and($repeatDeliveries[$member->id] ?? null)->toBe(['telegram', NotificationDeliveryStatus::SENT->value])
        ->and($repeat->fresh()->sent)->toBeTrue()
        ->and(NotificationChannelDelivery::query()->where('monitoring_notification_id', $repeat->id)->where('user_id', $other->id)->exists())->toBeFalse();
});

it('consumes a queued repeat after acknowledgement without sending it', function (): void {
    Mail::fake();
    $user = User::factory()->create(['notification_channels' => ['email' => ['enabled' => true]]]);
    $monitoring = Monitoring::factory()->for($user)->create(['incident_repeat_interval_minutes' => 1]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(20)]);
    $initial = MonitoringNotification::query()->withoutGlobalScopes()->where('monitoring_id', $monitoring->id)->firstOrFail();
    $initial->update(['sent' => true]);
    NotificationChannelDelivery::query()->create([
        'user_id' => $user->id,
        'monitoring_notification_id' => $initial->id,
        'channel' => 'email',
        'event_type' => 'incident',
        'status' => NotificationDeliveryStatus::SENT,
        'payload' => [],
        'sent_at' => now(),
    ]);

    Artisan::call('notifications:dispatch-incident-repeats');
    $repeat = MonitoringNotification::query()->withoutGlobalScopes()->where('id', '!=', $initial->id)->firstOrFail();
    app(AcknowledgeIncident::class)->execute($incident, $user);
    Artisan::call('notifications:dispatch-status-changes');

    expect($repeat->fresh()->sent)->toBeTrue()
        ->and(NotificationChannelDelivery::query()->where('monitoring_notification_id', $repeat->id)->exists())->toBeFalse();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('consumes a queued repeat after recovery without sending it', function (): void {
    Mail::fake();
    $user = User::factory()->create(['notification_channels' => ['email' => ['enabled' => true]]]);
    $monitoring = Monitoring::factory()->for($user)->create(['incident_repeat_interval_minutes' => 1]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(20)]);
    $initial = MonitoringNotification::query()->withoutGlobalScopes()->where('monitoring_id', $monitoring->id)->firstOrFail();
    $initial->update(['sent' => true]);
    NotificationChannelDelivery::query()->create([
        'user_id' => $user->id,
        'monitoring_notification_id' => $initial->id,
        'channel' => 'email',
        'event_type' => 'incident',
        'status' => NotificationDeliveryStatus::SENT,
        'payload' => [],
        'sent_at' => now(),
    ]);

    Artisan::call('notifications:dispatch-incident-repeats');
    $repeat = MonitoringNotification::query()->withoutGlobalScopes()->where('id', '!=', $initial->id)->firstOrFail();
    $incident->update(['up_at' => now()]);
    MonitoringNotification::query()->withoutGlobalScopes()
        ->where('monitoring_id', $monitoring->id)
        ->where('id', '!=', $repeat->id)
        ->update(['sent' => true]);
    Artisan::call('notifications:dispatch-status-changes');

    expect($repeat->fresh()->sent)->toBeTrue()
        ->and(NotificationChannelDelivery::query()->where('monitoring_notification_id', $repeat->id)->exists())->toBeFalse();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});
