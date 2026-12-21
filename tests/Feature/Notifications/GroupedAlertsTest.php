<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Jobs\Notifications\FlushGroupedAlertsJob;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\User;
use App\Services\Notifications\GroupedAlertBuffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GroupedAlertsTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        Package::factory()->create();

        return User::factory()->create([
            'group_alerts' => true,
            'notification_channels' => ['slack' => ['enabled' => true, 'webhook_url' => 'https://hooks.slack.com/services/test']],
        ]);
    }

    public function test_it_buffers_down_alerts_and_schedules_a_single_flush(): void
    {
        Queue::fake();
        $user = $this->user();
        $buffer = resolve(GroupedAlertBuffer::class);

        foreach (Monitoring::factory()->count(2)->for($user)->create() as $monitoring) {
            $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
            $buffer->add($user, $monitoring, $incident, ['slack']);
        }

        Queue::assertPushed(FlushGroupedAlertsJob::class, 1);
    }

    public function test_flush_sends_one_grouped_notification_and_skips_recovered_incidents(): void
    {
        Http::fake(['https://hooks.slack.com/*' => Http::response(['ok' => true])]);
        $user = $this->user();
        $key = 'alert-group:'.$user->id.':personal';
        $entries = [];
        foreach (Monitoring::factory()->count(3)->for($user)->create() as $index => $monitoring) {
            $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now(), 'up_at' => $index === 2 ? now() : null]);
            $entries[] = ['monitoring_id' => $monitoring->id, 'incident_id' => $incident->id, 'channels' => ['slack']];
        }
        Cache::put($key, $entries, 300);

        dispatch_sync(new FlushGroupedAlertsJob($key));

        Http::assertSentCount(1);
        $this->assertDatabaseCount('notification_channel_deliveries', 1);
        self::assertStringContainsString('Grouped monitoring incidents (2)', (string) json_encode(\App\Models\NotificationChannelDelivery::query()->firstOrFail()->payload));
        self::assertNull(Cache::get($key));
    }

    public function test_flush_sends_nothing_when_every_incident_recovered(): void
    {
        Http::fake();
        $user = $this->user();
        $key = 'alert-group:'.$user->id.':personal';
        $monitoring = Monitoring::factory()->for($user)->create();
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now(), 'up_at' => now()]);
        Cache::put($key, [['monitoring_id' => $monitoring->id, 'incident_id' => $incident->id, 'channels' => null]], 300);

        dispatch_sync(new FlushGroupedAlertsJob($key));

        Http::assertNothingSent();
    }
}
