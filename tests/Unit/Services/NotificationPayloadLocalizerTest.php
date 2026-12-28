<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\NotificationEventType;
use App\Enums\NotificationType;
use App\Enums\SupportedLanguage;
use App\Models\MonitoringNotification;
use App\Services\Notifications\NotificationPayload;
use App\Services\Notifications\NotificationPayloadLocalizer;
use Tests\TestCase;

final class NotificationPayloadLocalizerTest extends TestCase
{
    public function test_every_language_fills_the_expiry_message_with_a_readable_date(): void
    {
        $payload = new NotificationPayload(
            eventType: NotificationEventType::SSL_EXPIRING,
            title: 'SSL certificate expiring',
            message: 'fallback',
            severity: 'warning',
            monitoringId: null,
            monitoringName: 'Checkout API',
            monitoringTarget: 'https://checkout.example.test',
            occurredAt: now(),
            meta: ['expires_at' => '2027-01-15T08:30:00+00:00', 'days_until_expiry' => 7],
        );

        foreach (SupportedLanguage::cases() as $language) {
            $message = resolve(NotificationPayloadLocalizer::class)->messageFor($payload, $language->value);

            $this->assertStringContainsString('2027-01-15 08:30:00', $message);
            $this->assertStringContainsString('Checkout API (https://checkout.example.test)', $message);
            $this->assertDoesNotMatchRegularExpression('/notifications\.|:(name|target|subject|days|expires_at)\b/', $message);
        }

        $this->assertSame(
            "Certificat SSL de Checkout API (https://checkout.example.test)\u{00A0}: expire dans 7 jours, le 2027-01-15 08:30:00.",
            resolve(NotificationPayloadLocalizer::class)->messageFor($payload, 'fr')
        );
    }

    public function test_the_notification_list_names_locations_without_results(): void
    {
        $notification = new MonitoringNotification([
            'type' => NotificationType::STATUS_CHANGE,
            'message' => 'DOWN',
            'metadata' => ['regional_consensus' => [
                'status' => 'regional',
                'affected_locations' => ['de-1'],
                'locations' => [['code' => 'us-1', 'availability' => 'missing']],
            ]],
        ]);

        $this->assertStringContainsString('us-1 (manquant)', $notification->translatedMessageFor('fr'));
    }
}
