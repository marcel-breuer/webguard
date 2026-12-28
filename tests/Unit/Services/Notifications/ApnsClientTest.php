<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Notifications;

use App\Enums\NotificationEventType;
use App\Services\Notifications\ApnsClient;
use App\Services\Notifications\NotificationPayload;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApnsClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $key = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);
        $privateKey = '';
        openssl_pkey_export($key, $privateKey);

        config([
            'services.apns.key_id' => 'test-key',
            'services.apns.team_id' => 'test-team',
            'services.apns.bundle_id' => 'com.example.webguard',
            'services.apns.private_key' => $privateKey,
            'services.apns.private_key_path' => '',
            'services.apns.environment' => 'development',
        ]);

        Http::fake(['https://api.sandbox.push.apple.com/*' => Http::response([], 200)]);
    }

    public function test_incident_push_identifies_its_incident_and_uses_actionable_category(): void
    {
        (new ApnsClient())->sendToToken('device-token', $this->payload(
            NotificationEventType::INCIDENT,
            ['incident_id' => 'incident-1', 'notification_id' => 'notification-1'],
        ));

        Http::assertSent(fn ($request): bool => data_get($request->data(), 'aps.category') === 'INCIDENT_ALERT'
            && data_get($request->data(), 'incident_id') === 'incident-1');
    }

    public function test_non_incident_push_keeps_monitoring_category_without_incident_id(): void
    {
        (new ApnsClient())->sendToToken('device-token', $this->payload(
            NotificationEventType::RECOVERY,
            ['notification_id' => 'notification-2'],
        ));

        Http::assertSent(fn ($request): bool => data_get($request->data(), 'aps.category') === 'MONITORING_ALERT'
            && data_get($request->data(), 'is_flapping') === false
            && ! array_key_exists('incident_id', $request->data()));
    }

    public function test_apns_payload_includes_structured_flapping_state(): void
    {
        (new ApnsClient())->sendToToken('device-token', $this->payload(
            NotificationEventType::PERFORMANCE_DEGRADED,
            ['notification_id' => 'notification-flapping'],
            isFlapping: true,
        ));

        Http::assertSent(fn ($request): bool => data_get($request->data(), 'is_flapping') === true
            && data_get($request->data(), 'event_type') === 'performance_degraded');
    }

    /** @param array<string, mixed> $meta */
    private function payload(NotificationEventType $eventType, array $meta, bool $isFlapping = false): NotificationPayload
    {
        return new NotificationPayload(
            eventType: $eventType,
            title: 'Monitoring alert',
            message: 'A monitored service changed status.',
            severity: 'critical',
            monitoringId: 'monitoring-1',
            monitoringName: 'API',
            monitoringTarget: 'https://example.test',
            occurredAt: Date::parse('2026-12-06 09:00:00', 'UTC'),
            meta: $meta,
            isFlapping: $isFlapping,
        );
    }
}
