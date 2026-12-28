<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\NotificationType;
use App\Models\Monitoring;
use App\Models\MonitoringNotification;
use App\Models\Package;
use App\Models\User;
use App\Services\NotificationBoardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class NotificationBoardLocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_board_renders_known_alerts_in_the_users_language_and_keeps_legacy_text(): void
    {
        Package::factory()->create();
        $user = User::factory()->create(['locale' => 'de']);
        $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Checkout API']);
        $knownAlert = MonitoringNotification::query()->create([
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::STATUS_CHANGE,
            'message' => 'DOWN',
            'read' => false,
            'sent' => true,
        ]);
        $legacyAlert = MonitoringNotification::query()->create([
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::STATUS_CHANGE,
            'message' => 'Legacy incident detail',
            'read' => false,
            'sent' => true,
        ]);

        $messages = resolve(NotificationBoardService::class)
            ->mobileEntries($user, null, 10, null, false)
            ->pluck('message')
            ->all();

        $this->assertContains('Status der Überwachung Checkout API wurde auf NICHT VERFÜGBAR geändert', $messages);
        $this->assertContains('Legacy incident detail', $messages);
        $this->assertSame('DOWN', $knownAlert->message);
        $this->assertSame('Legacy incident detail', $legacyAlert->message);
    }
}
