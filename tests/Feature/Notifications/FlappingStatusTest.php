<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\NotificationType;
use App\Models\Monitoring;
use App\Models\MonitoringNotification;
use App\Models\Package;
use App\Services\Notifications\FlappingStatusService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlappingStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_collapses_the_threshold_transition_into_a_flapping_notification(): void
    {
        Carbon::setTestNow('2026-12-21 12:10:00 UTC');
        Package::factory()->create();
        $monitoring = Monitoring::factory()->create();
        foreach ([-9, -6, -3] as $minutes) {
            MonitoringNotification::query()->create([
                'monitoring_id' => $monitoring->id,
                'type' => NotificationType::STATUS_CHANGE,
                'message' => $minutes % 2 === 0 ? 'UP' : 'DOWN',
                'metadata' => [],
                'read' => false,
                'sent' => false,
                'created_at' => now()->addMinutes($minutes),
            ]);
        }
        $notification = MonitoringNotification::query()->create([
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::STATUS_CHANGE,
            'message' => 'UP',
            'metadata' => [],
            'read' => false,
            'sent' => false,
        ]);

        self::assertSame('flapping', resolve(FlappingStatusService::class)->process($monitoring, $notification, 'up'));
        self::assertSame('FLAPPING', $notification->fresh()->message);
        self::assertTrue($monitoring->fresh()->is_flapping);
        Carbon::setTestNow();
    }

    public function test_transitions_are_suppressed_until_the_monitoring_is_stable(): void
    {
        Carbon::setTestNow('2026-12-21 12:10:00 UTC');
        Package::factory()->create();
        $monitoring = Monitoring::factory()->create([
            'is_flapping' => true,
            'flapping_stable_since' => now()->subMinutes(2),
            'flapping_stable_status' => 'up',
        ]);
        $notification = MonitoringNotification::query()->create([
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::STATUS_CHANGE,
            'message' => 'DOWN',
            'metadata' => [],
            'read' => false,
            'sent' => false,
        ]);

        self::assertSame('suppressed', resolve(FlappingStatusService::class)->process($monitoring, $notification, 'down'));
        self::assertTrue($monitoring->fresh()->flapping_stable_since->equalTo(now()));
        self::assertSame('down', $monitoring->fresh()->flapping_stable_status);
        self::assertTrue($notification->fresh()->sent);

        Carbon::setTestNow();
    }

    public function test_it_queues_one_recovery_after_the_stability_interval(): void
    {
        Carbon::setTestNow('2026-12-21 12:10:00 UTC');
        Package::factory()->create();
        $monitoring = Monitoring::factory()->create([
            'is_flapping' => true,
            'flapping_stable_since' => now()->subMinutes(6),
        ]);

        $this->artisan('notifications:dispatch-status-changes')->assertSuccessful();

        self::assertFalse($monitoring->fresh()->is_flapping);
        $this->assertDatabaseHas('monitoring_notifications', [
            'monitoring_id' => $monitoring->id,
            'message' => 'UP',
            'metadata->flapping_recovery' => true,
        ]);
        Carbon::setTestNow();
    }

    public function test_a_stable_down_state_queues_one_down_alert_after_flapping(): void
    {
        Carbon::setTestNow('2026-12-21 12:10:00 UTC');
        Package::factory()->create();
        $monitoring = Monitoring::factory()->create([
            'is_flapping' => true,
            'flapping_stable_since' => now()->subMinutes(6),
            'flapping_stable_status' => 'down',
        ]);

        $this->artisan('notifications:dispatch-status-changes')->assertSuccessful();

        self::assertFalse($monitoring->fresh()->is_flapping);
        self::assertSame(1, MonitoringNotification::query()->where('monitoring_id', $monitoring->id)->where('message', 'DOWN')->count());
        Carbon::setTestNow();
    }

    public function test_escalation_notifications_bypass_flapping_suppression(): void
    {
        Package::factory()->create();
        $monitoring = Monitoring::factory()->create(['is_flapping' => true]);
        $notification = MonitoringNotification::query()->create([
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::STATUS_CHANGE,
            'message' => 'DOWN',
            'metadata' => ['escalation_target_user_ids' => ['01USER']],
            'read' => false,
            'sent' => false,
        ]);

        self::assertSame('normal', resolve(FlappingStatusService::class)->process($monitoring, $notification, 'down'));
        self::assertFalse($notification->fresh()->sent);
    }

    public function test_maintenance_notifications_bypass_flapping_suppression(): void
    {
        Carbon::setTestNow('2026-12-21 12:10:00 UTC');
        Package::factory()->create();
        $monitoring = Monitoring::factory()->create([
            'is_flapping' => true,
            'maintenance_from' => now()->subMinute(),
            'maintenance_until' => now()->addMinute(),
        ]);
        $notification = MonitoringNotification::query()->create([
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::STATUS_CHANGE,
            'message' => 'DOWN',
            'metadata' => [],
            'read' => false,
            'sent' => false,
        ]);

        self::assertSame('normal', resolve(FlappingStatusService::class)->process($monitoring, $notification, 'down'));
        self::assertFalse($notification->fresh()->sent);
        Carbon::setTestNow();
    }
}
