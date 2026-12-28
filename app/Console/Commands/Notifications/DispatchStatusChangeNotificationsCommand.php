<?php

declare(strict_types=1);

namespace App\Console\Commands\Notifications;

use App\Enums\NotificationEventType;
use App\Enums\NotificationType;
use App\Mail\PublicStatusPageStatusUpdateMail;
use App\Models\EscalationPolicy;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringNotification;
use App\Models\NotificationChannelDelivery;
use App\Models\StatusPage;
use App\Models\User;
use App\Services\IncidentAcknowledgementLink;
use App\Services\Notifications\FlappingStatusService;
use App\Services\Notifications\GroupedAlertBuffer;
use App\Services\Notifications\MonitoringNotificationPreferenceResolver;
use App\Services\Notifications\MonitoringNotificationStateService;
use App\Services\Notifications\NotificationPayload;
use App\Services\Notifications\NotificationRouter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

#[Description('Dispatch status change notifications to configured channels.')]
#[Signature('notifications:dispatch-status-changes')]
class DispatchStatusChangeNotificationsCommand extends Command
{
    public function __construct(
        private readonly NotificationRouter $notificationRouter,
        private readonly MonitoringNotificationPreferenceResolver $monitoringNotificationPreferenceResolver,
        private readonly MonitoringNotificationStateService $monitoringNotificationStateService,
        private readonly FlappingStatusService $flappingStatusService,
        private readonly GroupedAlertBuffer $groupedAlertBuffer
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->queueStableFlappingRecoveries();
        $notifications = MonitoringNotification::query()
            ->whereIn('type', [NotificationType::STATUS_CHANGE, NotificationType::PERFORMANCE])
            ->where('sent', false)
            ->with(['monitoring.user', 'monitoring.team.users'])
            ->get();

        foreach ($notifications as $notification) {
            $monitoring = $notification->monitoring;

            if (! $monitoring) {
                $notification->update(['sent' => true]);

                continue;
            }

            $metadata = $notification->metadata ?? [];
            $repeatSourceId = $metadata['repeat_of_notification_id'] ?? null;

            $escalationRecipientIds = $metadata['escalation_target_user_ids'] ?? null;
            $isEscalationNotification = is_array($escalationRecipientIds);
            if ($isEscalationNotification) {
                $incidentId = $metadata['incident_id'] ?? null;
                $incident = is_string($incidentId) ? Incident::query()->with('monitoring')->find($incidentId) : null;
                $assignedPolicyWasRemoved = $incident?->escalation_policy_id !== null
                    && ! EscalationPolicy::query()->whereKey($incident->escalation_policy_id)->exists();
                if (! $incident || $incident->up_at !== null || $incident->acknowledged_at !== null
                    || $incident->escalation_stopped_at !== null || $assignedPolicyWasRemoved
                    || $incident->monitoring->isUnderMaintenance()) {
                    $notification->update(['sent' => true]);

                    continue;
                }
            }

            if (is_string($repeatSourceId)) {
                $incidentId = $metadata['incident_id'] ?? null;
                $incidentIsOpenAndUnacknowledged = is_string($incidentId)
                    && Incident::query()
                        ->whereKey($incidentId)
                        ->where('monitoring_id', $monitoring->id)
                        ->whereNull('up_at')
                        ->whereNull('acknowledged_at')
                        ->exists();

                if (! $incidentIsOpenAndUnacknowledged) {
                    $notification->update(['sent' => true]);

                    continue;
                }
            }

            $isPerformanceNotification = $notification->type === NotificationType::PERFORMANCE;
            $isFlappingRecovery = (bool) ($notification->metadata['flapping_recovery'] ?? false);
            $flappingResult = ! $isPerformanceNotification && ! $isEscalationNotification && ! is_string($repeatSourceId) && ! $isFlappingRecovery
                ? $this->flappingStatusService->process($monitoring, $notification, MonitoringNotification::extractStatusChangeIdentifierFromMessage($notification->message))
                : 'normal';
            if ($flappingResult === 'suppressed') {
                continue;
            }
            $isFlappingNotification = $flappingResult === 'flapping' || (bool) ($notification->metadata['flapping'] ?? false);

            $identifier = $isFlappingNotification ? 'flapping' : ($isPerformanceNotification
                ? mb_strtolower($notification->message)
                : MonitoringNotification::extractStatusChangeIdentifierFromMessage($notification->message));
            $eventType = match ($identifier) {
                'down' => NotificationEventType::INCIDENT,
                'up' => NotificationEventType::RECOVERY,
                'degraded', 'flapping' => NotificationEventType::PERFORMANCE_DEGRADED,
                default => NotificationEventType::PERFORMANCE_RECOVERED,
            };
            $performanceMetadata = $notification->metadata ?? [];
            $regionalConsensus = ! $isPerformanceNotification && $identifier === 'down'
                ? ($performanceMetadata['regional_consensus'] ?? null)
                : null;
            $hasHistoricalResponseTimeDetails = $isPerformanceNotification
                && ($performanceMetadata['alert_kind'] ?? null) === 'historical_response_time';

            if (! $isPerformanceNotification && ! $isEscalationNotification) {
                $this->dispatchPublicStatusSubscriberEmails($monitoring, $notification, $identifier);
            }

            if ($isFlappingNotification) {
                $message = sprintf('%s is flapping. Notifications are grouped until it remains stable.', $monitoring->name);
            } elseif (is_array($regionalConsensus)) {
                $message = $this->regionalConsensusMessage($regionalConsensus);
            } elseif ($hasHistoricalResponseTimeDetails) {
                $message = $notification->translated_message;
            } else {
                $message = $isEscalationNotification
                    ? sprintf('%s remains down; escalation step %d.', $monitoring->name, (int) ($metadata['escalation_step'] ?? 0))
                    : sprintf(
                        $isPerformanceNotification
                            ? '%s (%s) performance changed to %s.'
                            : '%s (%s) changed status to %s.',
                        $monitoring->name,
                        $monitoring->target,
                        mb_strtoupper($identifier)
                    );
            }

            $metadata = array_merge(
                $metadata,
                $hasHistoricalResponseTimeDetails ? $performanceMetadata : [],
                is_array($regionalConsensus) ? ['regional_consensus' => $regionalConsensus] : [],
                ['notification_id' => $notification->id],
            );
            $repeatChannels = is_string($repeatSourceId)
                ? NotificationChannelDelivery::query()
                    ->where('monitoring_notification_id', $repeatSourceId)
                    ->get(['user_id', 'channel'])
                    ->groupBy('user_id')
                    ->map(static fn ($deliveries): array => $deliveries->pluck('channel')->unique()->values()->all())
                : null;

            $payload = new NotificationPayload(
                eventType: $eventType,
                title: $isFlappingNotification ? 'Monitoring flapping' : ($isEscalationNotification ? 'Incident escalation' : match ($eventType) {
                    NotificationEventType::INCIDENT => 'Monitoring incident',
                    NotificationEventType::RECOVERY => 'Monitoring recovered',
                    NotificationEventType::PERFORMANCE_DEGRADED => 'Monitoring performance degraded',
                    NotificationEventType::PERFORMANCE_RECOVERED => 'Monitoring performance recovered',
                    default => 'Monitoring update',
                }),
                message: $message,
                severity: $isFlappingNotification ? 'warning' : match ($eventType) {
                    NotificationEventType::INCIDENT => 'critical',
                    NotificationEventType::PERFORMANCE_DEGRADED => 'warning',
                    default => 'info',
                },
                monitoringId: $monitoring->id,
                monitoringName: $monitoring->name,
                monitoringTarget: $monitoring->target,
                occurredAt: $notification->created_at,
                meta: $metadata,
                isFlapping: $isFlappingNotification,
            );

            $recipients = $isEscalationNotification
                ? User::query()->whereIn('id', array_filter($escalationRecipientIds, 'is_string'))->get()
                    ->map(fn (User $user): array => ['user' => $user, 'preference' => $this->monitoringNotificationPreferenceResolver->preferenceFor($monitoring, $user)])
                : $this->monitoringNotificationPreferenceResolver->recipientsFor($monitoring);

            $recipients
                ->each(function (array $recipient) use ($notification, $payload, $repeatChannels, $monitoring, $isEscalationNotification, $isFlappingNotification): void {
                    $user = $recipient['user'];
                    $preference = $recipient['preference'];

                    $this->monitoringNotificationStateService->ensureState($notification, $user);

                    if (! $preference->notification_on_failure) {
                        return;
                    }

                    $recipientChannels = $repeatChannels === null
                        ? $preference->notification_channels
                        : ($repeatChannels[$user->id] ?? []);
                    $channels = $recipientChannels === null
                        ? null
                        : array_values(array_filter($recipientChannels, static fn (mixed $channel): bool => is_string($channel)));
                    $escalationChannel = data_get($notification->metadata, 'escalation_channel');
                    if (is_string($escalationChannel) && $escalationChannel !== '') {
                        $channels = array_values(array_intersect($channels ?? [], [$escalationChannel]));
                    }

                    if ($channels === []) {
                        return;
                    }

                    $incidentId = $payload->meta['incident_id'] ?? null;
                    $groupable = $user->group_alerts
                        && $payload->eventType === NotificationEventType::INCIDENT
                        && ! $isEscalationNotification
                        && ! $isFlappingNotification
                        && $repeatChannels === null
                        && is_string($incidentId);

                    if ($groupable && ($incident = Incident::query()->find($incidentId)) !== null) {
                        $this->groupedAlertBuffer->add($user, $monitoring, $incident, $channels);
                        $this->monitoringNotificationStateService->markSent($notification, $user);

                        return;
                    }

                    $recipientPayload = $this->payloadForRecipient($payload, $user);
                    $this->notificationRouter->dispatch($user, $recipientPayload, $channels);
                    $this->monitoringNotificationStateService->markSent($notification, $user);
                });

            $notification->update(['sent' => true]);
            if ($isEscalationNotification) {
                DB::table('incident_escalations')->where('monitoring_notification_id', $notification->id)
                    ->update(['dispatched_at' => now(), 'updated_at' => now()]);
            }
        }

        return Command::SUCCESS;
    }

    private function queueStableFlappingRecoveries(): void
    {
        $stabilityMinutes = max(1, (int) config('monitoring.flapping_stability_minutes', 5));
        $stableBefore = now()->subMinutes($stabilityMinutes);

        Monitoring::query()
            ->where('is_flapping', true)
            ->where('flapping_stable_since', '<=', $stableBefore)
            ->chunkById(100, function ($monitorings) use ($stabilityMinutes): void {
                foreach ($monitorings as $monitoring) {
                    DB::transaction(function () use ($monitoring, $stabilityMinutes): void {
                        $locked = Monitoring::query()->lockForUpdate()->find($monitoring->id);

                        if (! $locked?->is_flapping || ! $locked->flapping_stable_since?->lessThanOrEqualTo(now()->subMinutes($stabilityMinutes))) {
                            return;
                        }

                        $stableStatus = $locked->flapping_stable_status === 'down' ? 'DOWN' : 'UP';
                        $locked->forceFill(['is_flapping' => false, 'flapping_stable_since' => null, 'flapping_stable_status' => null])->save();
                        MonitoringNotification::query()->create([
                            'monitoring_id' => $locked->id,
                            'type' => NotificationType::STATUS_CHANGE,
                            'message' => $stableStatus,
                            'metadata' => ['flapping_recovery' => true, 'stable_status' => mb_strtolower($stableStatus)],
                            'read' => false,
                            'sent' => false,
                        ]);
                    });
                }
            });
    }

    /** @param array<string, mixed> $snapshot */
    private function regionalConsensusMessage(array $snapshot): string
    {
        $status = in_array($snapshot['status'] ?? null, ['regional', 'global'], true)
            ? $snapshot['status']
            : 'regional';
        $affectedLocations = is_array($snapshot['affected_locations'] ?? null)
            ? array_values(array_map('strval', $snapshot['affected_locations']))
            : [];
        $unavailableLocations = is_array($snapshot['locations'] ?? null)
            ? collect($snapshot['locations'])
                ->filter(static fn (mixed $location): bool => is_array($location) && in_array($location['availability'] ?? null, ['stale', 'missing'], true))
                ->map(static fn (array $location): string => sprintf(
                    '%s (%s)',
                    (string) ($location['code'] ?? ''),
                    __('notifications.regional_consensus.availability.' . $location['availability'])
                ))
                ->implode(', ')
            : '';

        return __('notifications.regional_consensus.message', [
            'classification' => __('notifications.regional_consensus.statuses.' . $status),
            'failed_count' => count($affectedLocations),
            'reporting' => (int) ($snapshot['reporting_locations'] ?? 0),
            'total' => (int) ($snapshot['total_locations'] ?? 0),
            'required' => (int) ($snapshot['required_failures'] ?? 0),
            'failed_locations' => $affectedLocations === [] ? '—' : implode(', ', $affectedLocations),
            'unavailable_locations' => $unavailableLocations === ''
                ? __('notifications.regional_consensus.none')
                : $unavailableLocations,
        ]);
    }

    private function dispatchPublicStatusSubscriberEmails(
        Monitoring $monitoring,
        MonitoringNotification $monitoringNotification,
        string $status
    ): void {
        if (! in_array($status, ['down', 'up'], true)
            || is_string($monitoringNotification->metadata['repeat_of_notification_id'] ?? null)) {
            return;
        }

        if ($monitoring->public_label_enabled) {
            $monitoring->statusPageSubscriptions()
                ->verified()
                ->each(function ($subscription) use ($monitoring, $monitoringNotification, $status): void {
                    Mail::to($subscription->email)->send(
                        new PublicStatusPageStatusUpdateMail($subscription, $monitoring, $monitoringNotification, $status)
                    );
                });
        }

        StatusPage::query()
            ->where('is_public', true)
            ->whereHas('components', function ($query) use ($monitoring): void {
                $query->whereHas('monitorings', fn ($query) => $query->whereKey($monitoring->id))
                    ->orWhereHas('monitoringGroup.monitorings', fn ($query) => $query->whereKey($monitoring->id));
            })
            ->with(['subscriptions' => fn ($query) => $query->verified()])
            ->get()
            ->each(function (StatusPage $statusPage) use ($monitoring, $monitoringNotification, $status): void {
                $statusPage->subscriptions->each(function ($subscription) use ($monitoring, $monitoringNotification, $status): void {
                    Mail::to($subscription->email)->send(
                        new PublicStatusPageStatusUpdateMail($subscription, $monitoring, $monitoringNotification, $status)
                    );
                });
            });
    }

    private function payloadForRecipient(NotificationPayload $payload, User $user): NotificationPayload
    {
        if ($payload->eventType !== NotificationEventType::INCIDENT) {
            return $payload;
        }

        $meta = $payload->meta;
        unset($meta['acknowledgement_url']);
        $incidentId = $payload->meta['incident_id'] ?? null;

        if (is_string($incidentId)) {
            $incident = Incident::query()
                ->whereKey($incidentId)
                ->where('monitoring_id', $payload->monitoringId)
                ->whereNull('up_at')
                ->first();

            if ($incident && Monitoring::query()->withoutGlobalScopes()->find($incident->monitoring_id)?->isManageableBy($user)) {
                $meta['acknowledgement_url'] = app(IncidentAcknowledgementLink::class)->for($incident, $user);
            }
        }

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
