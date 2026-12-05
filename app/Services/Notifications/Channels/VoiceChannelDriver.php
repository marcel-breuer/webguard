<?php

declare(strict_types=1);

namespace App\Services\Notifications\Channels;

use App\Enums\NotificationChannel;
use App\Models\User;
use App\Models\UserPhoneNumber;
use App\Services\Notifications\NotificationPayload;
use App\Services\Notifications\NotificationUsageService;
use App\Services\Notifications\VoiceProvider;
use RuntimeException;

final class VoiceChannelDriver implements NotificationChannelDriver
{
    public function __construct(
        private readonly VoiceProvider $provider,
        private readonly NotificationUsageService $usage,
    ) {}

    public function channel(): string
    {
        return NotificationChannel::VOICE->value;
    }

    /** @param array<string, mixed> $config */
    public function isConfigured(array $config): bool
    {
        $userId = $config['user_id'] ?? null;

        return $this->provider->isConfigured()
            && is_string($userId)
            && UserPhoneNumber::query()->where('user_id', $userId)->whereNotNull('verified_at')->exists();
    }

    /** @param array<string, mixed> $config */
    public function send(NotificationPayload $notificationPayload, array $config): void
    {
        $userId = $config['user_id'] ?? null;
        if (! is_string($userId)) {
            throw new RuntimeException('Voice recipient is unavailable.');
        }

        $phone = UserPhoneNumber::query()->where('user_id', $userId)->whereNotNull('verified_at')->first();
        $user = User::query()->find($userId);
        if (! $phone || ! $user) {
            throw new RuntimeException('Voice recipient is unavailable.');
        }

        $this->usage->reserve($user, $this->channel());
        $incidentId = $notificationPayload->meta['incident_id'] ?? null;
        $actionUrl = is_string($incidentId)
            ? route('twilio.voice.acknowledge', ['incident' => $incidentId, 'user' => $userId])
            : null;
        $locale = $user->locale === 'de' ? 'de' : 'en';
        $monitoringName = htmlspecialchars($notificationPayload->monitoringName ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8');
        $message = htmlspecialchars(__('notifications.voice_ack_message', ['monitoring' => $monitoringName], $locale), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $language = $locale === 'de' ? 'de-DE' : 'en-US';
        $gather = $actionUrl === null
            ? '<Say language="' . $language . '">' . $message . '</Say>'
            : '<Gather action="' . htmlspecialchars($actionUrl, ENT_QUOTES | ENT_XML1, 'UTF-8') . '" method="POST" numDigits="1" timeout="8"><Say language="' . $language . '">' . $message . '</Say></Gather><Say language="' . $language . '">' . htmlspecialchars(__('notifications.voice_ack_timeout', [], $locale), ENT_QUOTES | ENT_XML1, 'UTF-8') . '</Say>';

        $this->provider->call($phone->phone_number, '<Response>' . $gather . '</Response>');
    }
}
