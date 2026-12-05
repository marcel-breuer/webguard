<?php

declare(strict_types=1);

namespace App\Services\Notifications\Channels;

use App\Enums\NotificationChannel;
use App\Services\Notifications\NotificationPayload;
use App\Support\PubliclyRoutableUrl;
use RuntimeException;

class SlackChannelDriver implements NotificationChannelDriver
{
    public function channel(): string
    {
        return NotificationChannel::SLACK->value;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function isConfigured(array $config): bool
    {
        return filled($config['webhook_url'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function send(NotificationPayload $notificationPayload, array $config): void
    {
        $webhookUrl = (string) ($config['webhook_url'] ?? '');
        $acknowledgementUrl = $notificationPayload->eventType->value === 'incident'
            ? data_get($notificationPayload->meta, 'acknowledgement_url')
            : null;
        $payload = $notificationPayload->toArray();
        if ($acknowledgementUrl === null) {
            unset($payload['meta']['acknowledgement_url']);
        }

        $response = PubliclyRoutableUrl::post($webhookUrl, [
            'text' => $notificationPayload->title . "\n" . $notificationPayload->message
                . (is_string($acknowledgementUrl) ? "\nAcknowledge: " . $acknowledgementUrl : ''),
            'payload' => $payload,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Slack notification failed with status ' . $response->status());
        }
    }
}
