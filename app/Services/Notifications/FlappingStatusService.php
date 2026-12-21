<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Models\Monitoring;
use App\Models\MonitoringNotification;
use Illuminate\Support\Facades\DB;

final class FlappingStatusService
{
    public function process(Monitoring $monitoring, MonitoringNotification $notification, string $identifier): string
    {
        if ($monitoring->isUnderMaintenance() || is_array($notification->metadata['escalation_target_user_ids'] ?? null)) {
            return 'normal';
        }

        if ($monitoring->is_flapping) {
            $monitoring->forceFill([
                'flapping_stable_since' => now(),
                'flapping_stable_status' => in_array($identifier, ['up', 'down'], true) ? $identifier : $monitoring->flapping_stable_status,
            ])->save();
            $notification->update(['sent' => true]);

            return 'suppressed';
        }

        $windowMinutes = max(1, (int) config('monitoring.flapping_window_minutes', 10));
        $threshold = max(2, (int) config('monitoring.flapping_transition_threshold', 4));
        $recent = MonitoringNotification::query()
            ->where('monitoring_id', $monitoring->id)
            ->where('type', NotificationType::STATUS_CHANGE)
            ->where('created_at', '>=', now()->subMinutes($windowMinutes))
            ->where('id', '!=', $notification->id)
            ->get(['id', 'message', 'metadata', 'sent', 'created_at'])
            ->filter(fn (MonitoringNotification $item): bool => in_array(MonitoringNotification::extractStatusChangeIdentifierFromMessage($item->message), ['up', 'down'], true));
        $timestamps = array_values(array_filter(
            $recent->pluck('created_at')->push($notification->created_at)->all(),
            static fn (mixed $timestamp): bool => $timestamp instanceof \Carbon\CarbonInterface,
        ));

        if (! (new FlappingTransitionDetector($threshold, $windowMinutes))->isFlapping($timestamps, now())) {
            return 'normal';
        }

        DB::transaction(function () use ($monitoring, $notification, $recent, $identifier): void {
            foreach ($recent->where('sent', false) as $collapsedNotification) {
                $collapsedNotification->forceFill([
                    'sent' => true,
                    'metadata' => array_merge($collapsedNotification->metadata ?? [], ['flapping_suppressed' => true]),
                ])->save();
            }
            $monitoring->forceFill([
                'is_flapping' => true,
                'flapping_stable_since' => now(),
                'flapping_stable_status' => $identifier,
            ])->save();
            $notification->forceFill([
                'message' => 'FLAPPING',
                'metadata' => array_merge($notification->metadata ?? [], ['flapping' => true]),
            ])->save();
        });

        return 'flapping';
    }
}
