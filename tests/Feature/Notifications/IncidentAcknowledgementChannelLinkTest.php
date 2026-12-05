<?php

declare(strict_types=1);

use App\Enums\NotificationEventType;
use App\Mail\MonitoringAlertMail;
use App\Models\User;
use App\Services\Notifications\Channels\DiscordChannelDriver;
use App\Services\Notifications\Channels\SlackChannelDriver;
use App\Services\Notifications\Channels\TeamsChannelDriver;
use App\Services\Notifications\Channels\TelegramChannelDriver;
use App\Services\Notifications\NotificationPayload;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function incidentAcknowledgementChannelLinkTestPayload(
    NotificationEventType $eventType,
    ?string $acknowledgementUrl
): NotificationPayload {
    return new NotificationPayload(
        eventType: $eventType,
        title: 'Monitoring incident',
        message: 'Shop is down.',
        severity: 'critical',
        monitoringId: '01JMONITORING000000000000000',
        monitoringName: 'Shop',
        monitoringTarget: 'https://shop.example.test',
        occurredAt: now(),
        meta: $acknowledgementUrl === null ? [] : ['acknowledgement_url' => $acknowledgementUrl],
    );
}

it('renders recipient-scoped acknowledgement links in incident notifications for all supported alert channels', function (): void {
    Http::fake();
    $url = 'https://webguard.example.test/incidents/01JINCIDENT00000000000000000/acknowledge/01JUSER0000000000000000000?expires=1&signature=secret';
    $payload = incidentAcknowledgementChannelLinkTestPayload(NotificationEventType::INCIDENT, $url);

    app(SlackChannelDriver::class)->send($payload, ['webhook_url' => 'https://8.8.8.8/slack']);
    app(TeamsChannelDriver::class)->send($payload, ['webhook_url' => 'https://8.8.8.8/teams']);
    app(TelegramChannelDriver::class)->send($payload, ['bot_token' => 'test', 'chat_id' => '1']);
    app(DiscordChannelDriver::class)->send($payload, ['webhook_url' => 'https://8.8.8.8/discord']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/slack')
        && str_contains((string) data_get($request->data(), 'text'), $url)
        && data_get($request->data(), 'payload.meta.acknowledgement_url') === $url);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/teams')
        && data_get($request->data(), 'attachments.0.content.actions.0.url') === $url);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'api.telegram.org')
        && str_contains((string) data_get($request->data(), 'text'), $url));
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/discord')
        && str_contains((string) data_get($request->data(), 'content'), $url));

    $mail = new MonitoringAlertMail(new User(['name' => 'Operator']), $payload->toArray());
    expect($mail->render())->toContain('href="' . e($url) . '"');
});

it('omits acknowledgement links from non-incident channel alerts', function (): void {
    Http::fake();
    $url = 'https://webguard.example.test/incidents/incident/acknowledge/recipient?signature=secret';
    $payload = incidentAcknowledgementChannelLinkTestPayload(NotificationEventType::RECOVERY, $url);

    app(SlackChannelDriver::class)->send($payload, ['webhook_url' => 'https://8.8.8.8/slack']);
    app(TeamsChannelDriver::class)->send($payload, ['webhook_url' => 'https://8.8.8.8/teams']);
    app(TelegramChannelDriver::class)->send($payload, ['bot_token' => 'test', 'chat_id' => '1']);
    app(DiscordChannelDriver::class)->send($payload, ['webhook_url' => 'https://8.8.8.8/discord']);

    Http::assertNotSent(fn (Request $request): bool => str_contains((string) data_get($request->data(), 'text'), $url)
        || data_get($request->data(), 'payload.meta.acknowledgement_url') === $url
        || data_get($request->data(), 'attachments.0.content.actions.0.url') === $url
        || data_get($request->data(), 'content') === $url
        || str_contains((string) data_get($request->data(), 'content'), $url));
    $mail = new MonitoringAlertMail(new User(['name' => 'Operator']), $payload->toArray());
    expect($mail->render())->not->toContain(e($url));
});
