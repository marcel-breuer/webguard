<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\NotificationDeliveryStatus;
use App\Enums\NotificationEventType;
use App\Models\DeferredNotification;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\User;
use App\Services\Notifications\NotificationPayload;
use App\Services\Notifications\NotificationRouter;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QuietHoursDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private string $originalPhpTimezone;

    private string $originalAppTimezone;

    private ?CarbonInterface $originalCarbonTestNow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalPhpTimezone = date_default_timezone_get();
        $this->originalAppTimezone = config('app.timezone');
        $this->originalCarbonTestNow = Carbon::getTestNow();
        config(['app.timezone' => 'Europe/Berlin']);
        date_default_timezone_set('Europe/Berlin');
    }

    protected function tearDown(): void
    {
        try {
            Carbon::setTestNow($this->originalCarbonTestNow);
            config(['app.timezone' => $this->originalAppTimezone]);
            date_default_timezone_set($this->originalPhpTimezone);
        } finally {
            parent::tearDown();
        }
    }

    public function test_it_records_and_replays_a_deferred_channel_delivery(): void
    {
        Carbon::setTestNow('2026-12-21 23:30:00 Europe/Berlin');
        Package::factory()->create();
        $user = $this->user();
        Http::fake(['https://hooks.slack.com/*' => Http::response(['ok' => true])]);

        self::assertTrue(resolve(NotificationRouter::class)->dispatch($user, $this->payload(), ['slack']));
        $this->assertDatabaseHas('notification_channel_deliveries', ['user_id' => $user->id, 'channel' => 'slack', 'status' => NotificationDeliveryStatus::DEFERRED->value]);
        $deferred = DeferredNotification::query()->firstOrFail();
        $deferred->forceFill(['deliver_after' => now()->subMinute()])->save();

        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();

        self::assertNotNull($deferred->fresh()->delivered_at);
        $this->assertDatabaseHas('notification_channel_deliveries', ['user_id' => $user->id, 'channel' => 'slack', 'status' => NotificationDeliveryStatus::SENT->value]);
        Http::assertSentCount(1);
    }

    public function test_it_does_not_send_before_quiet_hours_end_in_winter_or_summer(): void
    {
        Package::factory()->create();
        Http::fake(['https://hooks.slack.com/*' => Http::response(['ok' => true])]);

        foreach (['2026-01-15', '2026-07-15'] as $date) {
            Carbon::setTestNow($date . ' 06:59:00 Europe/Berlin');
            $user = $this->user(['timezone' => 'Europe/Berlin']);
            resolve(NotificationRouter::class)->dispatch($user, $this->payload(), ['slack']);
            $deferred = DeferredNotification::query()->where('user_id', $user->id)->firstOrFail();

            self::assertSame($date . ' 07:00:00', $deferred->deliver_after->format('Y-m-d H:i:s'));
            $this->artisan('notifications:dispatch-deferred')->assertSuccessful();
            self::assertNull($deferred->fresh()->delivered_at);

            Carbon::setTestNow($date . ' 07:00:00 Europe/Berlin');
            $this->artisan('notifications:dispatch-deferred')->assertSuccessful();
            self::assertNotNull($deferred->fresh()->delivered_at);
        }

        Http::assertSentCount(2);
    }

    public function test_it_uses_the_users_quiet_hours_timezone_when_the_application_timezone_differs(): void
    {
        Package::factory()->create();
        Carbon::setTestNow('2026-01-15 21:59:00 Europe/Berlin');
        Http::fake(['https://hooks.slack.com/*' => Http::response(['ok' => true])]);
        $user = $this->user(['timezone' => 'Asia/Tokyo']);

        resolve(NotificationRouter::class)->dispatch($user, $this->payload(), ['slack']);
        $deferred = DeferredNotification::query()->firstOrFail();

        self::assertSame('2026-01-15 23:00:00', $deferred->deliver_after->format('Y-m-d H:i:s'));
        Carbon::setTestNow('2026-01-15 21:59:00 Europe/Berlin');
        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();
        self::assertNull($deferred->fresh()->delivered_at);
        Carbon::setTestNow('2026-01-15 23:00:00 Europe/Berlin');
        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();
        self::assertNotNull($deferred->fresh()->delivered_at);
    }

    public function test_it_closes_recovered_incidents_without_sending_them(): void
    {
        Package::factory()->create();
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create();
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now(), 'up_at' => now()]);
        Http::fake();
        $deferred = $this->defer($user, $this->payload($monitoring, $incident));

        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();

        Http::assertNothingSent();
        self::assertNotNull($deferred->fresh()->delivered_at);
    }

    public function test_an_open_incident_is_delivered_after_100_resolved_rows(): void
    {
        Package::factory()->create();
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create();
        $resolvedIncident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subHour(), 'up_at' => now()]);
        $resolved = [];
        for ($index = 0; $index < 100; $index++) {
            $resolved[] = $this->defer($user, $this->payload($monitoring, $resolvedIncident));
        }
        $openIncident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
        $open = $this->defer($user, $this->payload($monitoring, $openIncident));
        Http::fake(['https://hooks.slack.com/*' => Http::response(['ok' => true])]);

        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();

        Http::assertSentCount(1);
        self::assertNotNull($open->fresh()->delivered_at);
        foreach ($resolved as $deferred) {
            self::assertNotNull($deferred->fresh()->delivered_at);
        }
    }

    public function test_a_failing_group_does_not_block_another_users_channel(): void
    {
        Package::factory()->create();
        $failingUser = $this->user([], 'https://hooks.slack.com/services/failing');
        $successfulUser = $this->user([], 'https://hooks.slack.com/services/success');
        $failing = [];
        for ($index = 0; $index < 250; $index++) {
            $failing[] = $this->defer($failingUser, $this->payload());
        }
        $successful = $this->defer($successfulUser, $this->payload());
        Http::fake([
            'https://hooks.slack.com/services/failing' => Http::response([], 500),
            'https://hooks.slack.com/services/success' => Http::response(['ok' => true]),
        ]);

        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();

        self::assertNull($failing[0]->fresh()->delivered_at);
        self::assertNotNull($successful->fresh()->delivered_at);
        self::assertSame(250, DeferredNotification::query()->where('user_id', $failingUser->id)->whereNull('delivered_at')->count());
        self::assertSame(2, Http::recorded()->count());
    }

    public function test_resolved_rows_close_and_summary_counts_only_open_incidents_even_if_delivery_fails(): void
    {
        Package::factory()->create();
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create();
        $resolvedIncident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subHour(), 'up_at' => now()]);
        $openIncident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
        $resolved = $this->defer($user, $this->payload($monitoring, $resolvedIncident, 'Resolved incident.'));
        $open = $this->defer($user, $this->payload($monitoring, $openIncident, 'Open incident.'));
        Http::fake(['https://hooks.slack.com/*' => Http::response([], 500)]);

        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();

        Http::assertSent(fn ($request): bool => str_contains(json_encode($request->data()) ?: '', 'Quiet hours summary (1)')
            && str_contains(json_encode($request->data()) ?: '', 'Open incident.')
            && ! str_contains(json_encode($request->data()) ?: '', 'Resolved incident.'));
        self::assertNotNull($resolved->fresh()->delivered_at);
        self::assertNull($open->fresh()->delivered_at);
    }

    public function test_a_disabled_channel_is_closed_without_sending(): void
    {
        Package::factory()->create();
        $user = $this->user();
        $deferred = $this->defer($user, $this->payload());
        $user->forceFill(['notification_channels' => ['slack' => ['enabled' => false]]])->save();
        Http::fake();

        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();

        Http::assertNothingSent();
        self::assertNotNull($deferred->fresh()->delivered_at);
    }

    public function test_a_malformed_payload_is_closed_without_sending(): void
    {
        Package::factory()->create();
        $user = $this->user();
        $deferred = DeferredNotification::query()->create([
            'user_id' => $user->id,
            'channel' => 'slack',
            'payload' => ['unexpected' => 'shape'],
            'deliver_after' => now()->subMinute(),
        ]);
        Http::fake();

        $this->artisan('notifications:dispatch-deferred')->assertSuccessful();

        Http::assertNothingSent();
        self::assertNotNull($deferred->fresh()->delivered_at);
    }

    private function user(array $quietHours = [], string $webhookUrl = 'https://hooks.slack.com/services/test'): User
    {
        return User::factory()->create([
            'notification_channels' => ['slack' => ['enabled' => true, 'webhook_url' => $webhookUrl]],
            'quiet_hours' => array_merge(['enabled' => true, 'starts_at' => '22:00', 'ends_at' => '07:00', 'timezone' => 'UTC'], $quietHours),
        ]);
    }

    private function payload(?Monitoring $monitoring = null, ?Incident $incident = null, string $message = 'It failed.'): NotificationPayload
    {
        return new NotificationPayload(
            NotificationEventType::INCIDENT,
            'API down',
            $message,
            'warning',
            $monitoring?->id ?? '01TEST',
            $monitoring?->name ?? 'API',
            'https://example.test',
            now(),
            $incident === null ? [] : ['incident_id' => $incident->id],
        );
    }

    private function defer(User $user, NotificationPayload $payload): DeferredNotification
    {
        return DeferredNotification::query()->create([
            'user_id' => $user->id,
            'channel' => 'slack',
            'payload' => $payload->toArray(),
            'deliver_after' => now()->subMinute(),
        ]);
    }
}
