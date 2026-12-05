<?php

declare(strict_types=1);

namespace App\Services\Notifications\Channels;

use App\Enums\NotificationChannel;
use App\Models\User;
use App\Models\UserPhoneNumber;
use App\Services\Notifications\NotificationPayload;
use App\Services\Notifications\NotificationUsageService;
use App\Services\Notifications\SmsProvider;
use RuntimeException;

final class SmsChannelDriver implements NotificationChannelDriver
{
    public function __construct(
        private readonly SmsProvider $provider,
        private readonly NotificationUsageService $usage,
    ) {}

    public function channel(): string
    {
        return NotificationChannel::SMS->value;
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
            throw new RuntimeException('SMS recipient is unavailable.');
        }

        $phone = UserPhoneNumber::query()->where('user_id', $userId)->whereNotNull('verified_at')->first();
        $user = User::query()->find($userId);
        if (! $phone || ! $user) {
            throw new RuntimeException('SMS recipient is unavailable.');
        }

        $this->usage->reserve($user, $this->channel());
        $message = $notificationPayload->title . ': ' . $notificationPayload->message;
        $acknowledgementUrl = $notificationPayload->meta['acknowledgement_url'] ?? null;
        if (is_string($acknowledgementUrl) && $acknowledgementUrl !== '') {
            $message .= ' ' . $acknowledgementUrl;
        }

        $this->provider->send($phone->phone_number, mb_substr($message, 0, 1500));
    }
}
