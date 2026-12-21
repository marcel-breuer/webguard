<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\NotificationDeliveryStatus;
use App\Enums\NotificationEventType;
use App\Models\Package;
use App\Models\User;
use App\Services\Notifications\NotificationPayload;
use App\Services\Notifications\NotificationRouter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QuietHoursDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_records_and_replays_a_deferred_channel_delivery(): void
    {
        Carbon::setTestNow('2026-12-21 23:30:00 UTC');
        Package::factory()->create();
        $user = User::factory()->create([
            'notification_channels' => ['slack' => ['enabled' => true, 'webhook_url' => 'https://hooks.slack.com/services/test']],
            'quiet_hours' => ['enabled' => true, 'starts_at' => '22:00', 'ends_at' => '07:00', 'timezone' => 'UTC'],
        ]);
        Http::fake(['https://hooks.slack.com/*' => Http::response(['ok' => true])]);
        $payload = new NotificationPayload(NotificationEventType::INCIDENT, 'API down', 'It failed.', 'warning', '01TEST', 'API', 'https://example.test', now());

        self::assertTrue(resolve(NotificationRouter::class)->dispatch($user, $payload, ['slack']));
        $this->assertDatabaseHas('notification_channel_deliveries', ['user_id' => $user->id, 'channel' => 'slack', 'status' => NotificationDeliveryStatus::DEFERRED->value]);
        $deferred = \App\Models\DeferredNotification::query()->firstOrFail();
        $deferred->forceFill(['deliver_after' => now()->subMinute()])->save();

        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();

        self::assertNotNull($deferred->fresh()->delivered_at);
        $this->assertDatabaseHas('notification_channel_deliveries', ['user_id' => $user->id, 'channel' => 'slack', 'status' => NotificationDeliveryStatus::SENT->value]);
        Http::assertSentCount(1);
        Carbon::setTestNow();
    }

    public function test_replay_skips_deferred_down_alerts_for_recovered_incidents(): void
    {
        Carbon::setTestNow('2026-12-21 23:30:00 UTC');
        Package::factory()->create();
        $user = User::factory()->create([
            'notification_channels' => ['slack' => ['enabled' => true, 'webhook_url' => 'https://hooks.slack.com/services/test']],
            'quiet_hours' => ['enabled' => true, 'starts_at' => '22:00', 'ends_at' => '07:00', 'timezone' => 'UTC'],
        ]);
        $monitoring = \App\Models\Monitoring::factory()->for($user)->create();
        $incident = \App\Models\Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now(), 'up_at' => now()]);
        Http::fake();
        $payload = new NotificationPayload(NotificationEventType::INCIDENT, 'API down', 'It failed.', 'warning', $monitoring->id, 'API', 'https://example.test', now(), ['incident_id' => $incident->id]);
        resolve(NotificationRouter::class)->dispatch($user, $payload, ['slack']);
        \App\Models\DeferredNotification::query()->firstOrFail()->forceFill(['deliver_after' => now()->subMinute()])->save();

        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();

        Http::assertNothingSent();
        Carbon::setTestNow();
    }
}
