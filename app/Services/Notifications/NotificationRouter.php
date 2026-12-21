<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationDeliveryStatus;
use App\Models\DeferredNotification;
use App\Models\NotificationChannelDelivery;
use App\Models\User;
use App\Services\Notifications\Channels\DiscordChannelDriver;
use App\Services\Notifications\Channels\EmailChannelDriver;
use App\Services\Notifications\Channels\MobilePushChannelDriver;
use App\Services\Notifications\Channels\NotificationChannelDriver;
use App\Services\Notifications\Channels\SlackChannelDriver;
use App\Services\Notifications\Channels\SmsChannelDriver;
use App\Services\Notifications\Channels\TeamsChannelDriver;
use App\Services\Notifications\Channels\TelegramChannelDriver;
use App\Services\Notifications\Channels\VoiceChannelDriver;
use App\Services\Notifications\Channels\WebhookChannelDriver;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationRouter
{
    /**
     * @var array<string, NotificationChannelDriver>
     */
    private array $drivers;

    public function __construct(
        SlackChannelDriver $slackChannelDriver,
        TelegramChannelDriver $telegramChannelDriver,
        DiscordChannelDriver $discordChannelDriver,
        TeamsChannelDriver $teamsChannelDriver,
        WebhookChannelDriver $webhookChannelDriver,
        MobilePushChannelDriver $mobilePushChannelDriver,
        EmailChannelDriver $emailChannelDriver,
        SmsChannelDriver $smsChannelDriver,
        VoiceChannelDriver $voiceChannelDriver
    ) {
        $this->drivers = [
            $slackChannelDriver->channel() => $slackChannelDriver,
            $telegramChannelDriver->channel() => $telegramChannelDriver,
            $discordChannelDriver->channel() => $discordChannelDriver,
            $teamsChannelDriver->channel() => $teamsChannelDriver,
            $webhookChannelDriver->channel() => $webhookChannelDriver,
            $mobilePushChannelDriver->channel() => $mobilePushChannelDriver,
            $emailChannelDriver->channel() => $emailChannelDriver,
            $smsChannelDriver->channel() => $smsChannelDriver,
            $voiceChannelDriver->channel() => $voiceChannelDriver,
        ];
    }

    /**
     * @param  list<string>|null  $selectedChannels
     */
    public function dispatch(User $user, NotificationPayload $notificationPayload, ?array $selectedChannels = null): bool
    {
        $channels = $this->resolveChannels($user, $selectedChannels);
        $monitoringNotificationId = $this->resolveMonitoringNotificationId($notificationPayload);

        $hasSuccess = false;

        foreach ($channels as $channel => $config) {
            $driver = $this->drivers[$channel] ?? null;

            if (! $driver) {
                continue;
            }

            if (! $driver->isConfigured($config)) {
                Log::warning('Skipping misconfigured notification channel.', [
                    'channel' => $channel,
                    'user_id' => $user->id,
                    'event_type' => $notificationPayload->eventType->value,
                ]);
                $this->logDelivery(
                    $user,
                    $notificationPayload,
                    $channel,
                    NotificationDeliveryStatus::SKIPPED,
                    $monitoringNotificationId,
                    'Channel is enabled but missing required credentials.'
                );

                continue;
            }

            if ($this->shouldDefer($user, $notificationPayload, $channel)) {
                $schedule = is_array($user->quiet_hours) ? $user->quiet_hours : [];
                $deliverAfter = $this->quietHoursEnd($schedule);
                DeferredNotification::query()->create([
                    'user_id' => $user->id,
                    'channel' => $channel,
                    'payload' => $notificationPayload->toArray(),
                    'deliver_after' => $deliverAfter,
                ]);
                $this->logDelivery($user, $notificationPayload, $channel, NotificationDeliveryStatus::DEFERRED, $monitoringNotificationId, 'Deferred until quiet hours end.');
                $hasSuccess = true;

                continue;
            }

            try {
                $channelPayload = in_array($channel, ['email', 'slack', 'teams', 'telegram', 'discord'], true)
                    ? $notificationPayload
                    : $this->withoutAcknowledgementLink($notificationPayload);
                $driver->send($channelPayload, $config);
                $this->logDelivery(
                    $user,
                    $notificationPayload,
                    $channel,
                    NotificationDeliveryStatus::SENT,
                    $monitoringNotificationId,
                    sentAt: now()
                );
                $hasSuccess = true;
            } catch (Throwable $throwable) {
                $errorMessage = in_array($channel, ['sms', 'voice'], true)
                    ? 'Phone notification delivery failed.'
                    : $throwable->getMessage();
                $acknowledgementUrl = $notificationPayload->meta['acknowledgement_url'] ?? null;

                if (! in_array($channel, ['sms', 'voice'], true) && is_string($acknowledgementUrl) && $acknowledgementUrl !== '') {
                    $errorMessage = str_replace($acknowledgementUrl, '[redacted]', $errorMessage);
                }

                Log::error('Notification delivery failed.', [
                    'channel' => $channel,
                    'user_id' => $user->id,
                    'event_type' => $notificationPayload->eventType->value,
                    'exception' => $errorMessage,
                ]);
                $this->logDelivery(
                    $user,
                    $notificationPayload,
                    $channel,
                    NotificationDeliveryStatus::FAILED,
                    $monitoringNotificationId,
                    $errorMessage
                );
            }
        }

        return $hasSuccess;
    }

    private function shouldDefer(User $user, NotificationPayload $payload, string $channel): bool
    {
        $schedule = is_array($user->quiet_hours) ? $user->quiet_hours : [];
        $selectedChannels = $schedule['channels'] ?? [];

        $isEscalation = is_array($payload->meta['escalation_target_user_ids'] ?? null);

        if (($payload->meta['quiet_hours_replay'] ?? false) || $isEscalation || $payload->severity === 'critical') {
            return false;
        }

        if (is_array($selectedChannels) && $selectedChannels !== [] && ! in_array($channel, $selectedChannels, true)) {
            return false;
        }

        try {
            return (new QuietHoursSchedule(
                (bool) ($schedule['enabled'] ?? false),
                (string) ($schedule['starts_at'] ?? '22:00'),
                (string) ($schedule['ends_at'] ?? '07:00'),
                (string) ($schedule['timezone'] ?? 'UTC'),
            ))->isQuietAt(now());
        } catch (Throwable) {
            return false;
        }
    }

    /** @param array<string, mixed> $schedule */
    private function quietHoursEnd(array $schedule): CarbonInterface
    {
        $timezone = (string) ($schedule['timezone'] ?? 'UTC');
        $now = now()->setTimezone($timezone);
        $end = $now->copy()->setTimeFromTimeString((string) ($schedule['ends_at'] ?? '07:00'));

        if ($end->lessThanOrEqualTo($now)) {
            $end->addDay();
        }

        return $end->setTimezone('UTC');
    }

    /**
     * @param  list<string>|null  $selectedChannels
     * @return array<string, array<string, mixed>>
     */
    private function resolveChannels(User $user, ?array $selectedChannels): array
    {
        $configuredChannels = is_array($user->notification_channels) ? $user->notification_channels : [];
        $selectedChannels = $selectedChannels === null ? null : array_flip($selectedChannels);
        $activeChannels = [];

        foreach ($this->drivers as $channel => $driver) {
            if (is_array($selectedChannels) && ! array_key_exists($channel, $selectedChannels)) {
                continue;
            }

            $channelConfig = $configuredChannels[$channel] ?? null;

            if (! is_array($channelConfig)) {
                continue;
            }

            $enabled = (bool) ($channelConfig['enabled'] ?? false);

            if ($enabled) {
                $channelConfig['user_id'] = $user->id;
                $activeChannels[$channel] = $channelConfig;
            }
        }

        return $activeChannels;
    }

    private function resolveMonitoringNotificationId(NotificationPayload $notificationPayload): ?string
    {
        $notificationId = data_get($notificationPayload->meta, 'notification_id');

        if (! is_string($notificationId) || $notificationId === '') {
            return null;
        }

        return $notificationId;
    }

    private function logDelivery(
        User $user,
        NotificationPayload $notificationPayload,
        string $channel,
        NotificationDeliveryStatus $notificationDeliveryStatus,
        ?string $monitoringNotificationId = null,
        ?string $errorMessage = null,
        ?CarbonInterface $sentAt = null
    ): void {
        $payload = in_array($channel, ['sms', 'voice'], true)
            ? ['redacted' => true]
            : $notificationPayload->toArray();
        unset($payload['meta']['acknowledgement_url']);

        NotificationChannelDelivery::query()->create([
            'user_id' => $user->id,
            'monitoring_notification_id' => $monitoringNotificationId,
            'channel' => $channel,
            'event_type' => $notificationPayload->eventType->value,
            'status' => $notificationDeliveryStatus,
            'payload' => $payload,
            'error_message' => $errorMessage,
            'sent_at' => $sentAt,
        ]);
    }

    private function withoutAcknowledgementLink(NotificationPayload $payload): NotificationPayload
    {
        $meta = $payload->meta;
        unset($meta['acknowledgement_url']);

        return new NotificationPayload(
            eventType: $payload->eventType,
            title: $payload->title,
            message: $payload->message,
            severity: $payload->severity,
            monitoringId: $payload->monitoringId,
            monitoringName: $payload->monitoringName,
            monitoringTarget: $payload->monitoringTarget,
            occurredAt: $payload->occurredAt,
            meta: $meta,
        );
    }
}
