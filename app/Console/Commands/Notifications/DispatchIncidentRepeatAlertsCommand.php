<?php

declare(strict_types=1);

namespace App\Console\Commands\Notifications;

use App\Enums\NotificationType;
use App\Models\Incident;
use App\Models\MonitoringNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Description('Queue bounded repeat alerts for open unacknowledged incidents.')]
#[Signature('notifications:dispatch-incident-repeats')]
class DispatchIncidentRepeatAlertsCommand extends Command
{
    public const MAX_ATTEMPTS = 5;

    public function handle(): int
    {
        Incident::query()
            ->whereNull('up_at')
            ->whereNull('acknowledged_at')
            ->whereHas('monitoring', static fn ($query) => $query->where('incident_repeat_interval_minutes', '>', 0))
            ->select('id')
            ->chunkById(100, function ($incidents): void {
                foreach ($incidents as $incident) {
                    $this->claimDueRepeat($incident->id);
                }
            });

        return Command::SUCCESS;
    }

    private function claimDueRepeat(string $incidentId): void
    {
        DB::transaction(function () use ($incidentId): void {
            $incident = Incident::query()->lockForUpdate()->with('monitoring')->find($incidentId);

            if (! $incident || $incident->up_at !== null || $incident->acknowledged_at !== null) {
                return;
            }

            $interval = (int) $incident->monitoring->incident_repeat_interval_minutes;

            if ($interval < 1) {
                return;
            }

            $original = MonitoringNotification::query()
                ->withoutGlobalScopes()
                ->where('monitoring_id', $incident->monitoring_id)
                ->where('type', NotificationType::STATUS_CHANGE)
                ->whereJsonContains('metadata->incident_id', $incident->id)
                ->where('sent', true)
                ->first();

            if (! $original || ! DB::table('notification_channel_deliveries')->where('monitoring_notification_id', $original->id)->exists()) {
                return;
            }

            $attempt = (int) DB::table('incident_repeat_alerts')
                ->where('incident_id', $incident->id)
                ->count() + 1;

            if ($attempt > self::MAX_ATTEMPTS) {
                return;
            }

            $scheduledFor = $incident->down_at->copy()->addMinutes($interval * $attempt);

            if (now()->lt($scheduledFor)) {
                return;
            }

            $now = now();
            $slotId = (string) Str::ulid();
            $claimed = DB::table('incident_repeat_alerts')->insertOrIgnore([
                'id' => $slotId,
                'incident_id' => $incident->id,
                'attempt' => $attempt,
                'scheduled_for' => $scheduledFor,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($claimed !== 1) {
                return;
            }

            $notification = MonitoringNotification::query()->create([
                'monitoring_id' => $incident->monitoring_id,
                'type' => NotificationType::STATUS_CHANGE,
                'message' => 'DOWN',
                'metadata' => [
                    'incident_id' => $incident->id,
                    'repeat_of_notification_id' => $original->id,
                    'repeat_attempt' => $attempt,
                ],
                'read' => false,
                'sent' => false,
            ]);

            DB::table('incident_repeat_alerts')->where('id', $slotId)->update([
                'monitoring_notification_id' => $notification->id,
                'updated_at' => now(),
            ]);
        });
    }
}
