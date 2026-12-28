<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationEventType;
use Illuminate\Support\Facades\Date;

class NotificationPayloadLocalizer
{
    /** @param array<string, mixed> $snapshot */
    public static function regionalConsensusMessage(array $snapshot, string $locale): string
    {
        $status = in_array($snapshot['status'] ?? null, ['regional', 'global'], true) ? $snapshot['status'] : 'regional';
        $affectedLocations = is_array($snapshot['affected_locations'] ?? null)
            ? array_values(array_map('strval', $snapshot['affected_locations']))
            : [];
        $unavailableLocations = is_array($snapshot['locations'] ?? null)
            ? collect($snapshot['locations'])
                ->filter(static fn (mixed $location): bool => is_array($location) && in_array($location['availability'] ?? null, ['stale', 'missing'], true))
                ->map(static fn (array $location): string => sprintf(
                    '%s (%s)',
                    (string) ($location['code'] ?? ''),
                    __('notifications.regional_consensus.availability.' . $location['availability'], [], $locale)
                ))
                ->implode(', ')
            : '';

        return __('notifications.regional_consensus.message', [
            'classification' => __('notifications.regional_consensus.statuses.' . $status, [], $locale),
            'failed_count' => count($affectedLocations),
            'reporting' => (int) ($snapshot['reporting_locations'] ?? 0),
            'total' => (int) ($snapshot['total_locations'] ?? 0),
            'required' => (int) ($snapshot['required_failures'] ?? 0),
            'failed_locations' => $affectedLocations === [] ? '—' : implode(', ', $affectedLocations),
            'unavailable_locations' => $unavailableLocations === ''
                ? __('notifications.regional_consensus.none', [], $locale)
                : $unavailableLocations,
        ], $locale);
    }

    public function messageFor(NotificationPayload $payload, string $locale): string
    {
        $replace = [
            'name' => $payload->monitoringName ?? '',
            'target' => $payload->monitoringTarget ?? '',
        ];

        if ($payload->isFlapping) {
            return __('notifications.alert_messages.flapping', $replace, $locale);
        }

        if (is_array($payload->meta['escalation_target_user_ids'] ?? null)) {
            return __('notifications.alert_messages.escalation', $replace + [
                'step' => (int) ($payload->meta['escalation_step'] ?? 0),
            ], $locale);
        }

        if (is_array($regionalConsensus = $payload->meta['regional_consensus'] ?? null)) {
            return self::regionalConsensusMessage($regionalConsensus, $locale);
        }

        if (($payload->meta['alert_kind'] ?? null) === 'historical_response_time') {
            $replace['location'] = (string) ($payload->meta['location_code'] ?? 'default');
            $replace['current_ms'] = (string) (int) ($payload->meta['response_time_ms'] ?? 0);
            $replace['baseline_ms'] = (string) (int) ($payload->meta['baseline_median_ms'] ?? 0);
            $replace['increase_percent'] = (string) (int) ($payload->meta['increase_percent'] ?? 0);
            $messageType = $payload->eventType === NotificationEventType::PERFORMANCE_DEGRADED ? 'degraded' : 'recovered';

            return __('notifications.performance_messages.' . $messageType, $replace, $locale);
        }

        if (in_array($payload->eventType, [NotificationEventType::SSL_EXPIRED, NotificationEventType::SSL_EXPIRING, NotificationEventType::DOMAIN_EXPIRED, NotificationEventType::DOMAIN_EXPIRING], true)) {
            return $this->expiryMessage($payload, $locale, $replace);
        }

        $key = match ($payload->eventType) {
            NotificationEventType::INCIDENT => 'notifications.alert_messages.status_down',
            NotificationEventType::RECOVERY => 'notifications.alert_messages.status_up',
            NotificationEventType::PERFORMANCE_DEGRADED => 'notifications.alert_messages.performance_degraded',
            default => 'notifications.alert_messages.performance_recovered',
        };

        return __($key, $replace, $locale);
    }

    /** @param array<string, string> $replace */
    private function expiryMessage(NotificationPayload $payload, string $locale, array $replace): string
    {
        $type = str_starts_with($payload->eventType->value, 'ssl_') ? 'ssl' : 'domain';
        $replace['subject'] = $type === 'ssl' ? __('notifications.alert_messages.ssl_subject', [], $locale) : __('notifications.alert_messages.domain_subject', [], $locale);
        $expiresAt = $payload->meta['expires_at'] ?? null;

        if (! is_string($expiresAt) || $expiresAt === '') {
            return __('notifications.alert_messages.expiry_unknown', $replace, $locale);
        }

        $replace['expires_at'] = Date::parse($expiresAt)->toDateTimeString();

        if (in_array($payload->eventType, [NotificationEventType::SSL_EXPIRED, NotificationEventType::DOMAIN_EXPIRED], true)) {
            return __('notifications.alert_messages.expired', $replace, $locale);
        }

        $replace['days'] = (string) (int) ($payload->meta['days_until_expiry'] ?? 0);

        return __('notifications.alert_messages.expiring', $replace, $locale);
    }
}
