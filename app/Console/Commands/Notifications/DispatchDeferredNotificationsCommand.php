<?php

declare(strict_types=1);

namespace App\Console\Commands\Notifications;

use App\Enums\NotificationEventType;
use App\Models\DeferredNotification;
use App\Models\Incident;
use App\Models\User;
use App\Services\Notifications\NotificationPayload;
use App\Services\Notifications\NotificationRouter;
use Illuminate\Console\Command;

final class DispatchDeferredNotificationsCommand extends Command
{
    protected $signature = 'notifications:dispatch-deferred';

    protected $description = 'Deliver notifications deferred during quiet hours.';

    public function handle(NotificationRouter $router): int
    {
        $pending = DeferredNotification::query()
            ->whereNull('delivered_at')
            ->where('deliver_after', '<=', now())
            ->orderBy('deliver_after')
            ->limit(100)
            ->get();

        foreach ($pending->groupBy(fn (DeferredNotification $item): string => $item->user_id . ':' . $item->channel) as $items) {
            $first = $items->first();
            if (! $first instanceof DeferredNotification) {
                continue;
            }
            $user = User::query()->find($first->user_id);
            $payloads = $items->pluck('payload')->filter(function (mixed $payload): bool {
                if (! is_array($payload)) {
                    return false;
                }

                $incidentId = data_get($payload, 'meta.incident_id');

                return ! is_string($incidentId) || ! Incident::query()->whereKey($incidentId)->whereNull('up_at')->doesntExist();
            })->values();

            if (! $user || $payloads->isEmpty()) {
                continue;
            }

            $entries = $payloads->map(fn (array $payload): string => sprintf(
                '%s: %s',
                $payload['monitoring']['name'] ?? $payload['title'],
                $payload['message'],
            ));
            $summary = new NotificationPayload(
                eventType: NotificationEventType::INCIDENT,
                title: 'Quiet hours summary (' . $items->count() . ')',
                message: $entries->implode("\n"),
                severity: 'warning',
                monitoringId: null,
                monitoringName: null,
                monitoringTarget: null,
                occurredAt: now(),
                meta: ['quiet_hours_replay' => true],
            );

            if ($router->dispatch($user, $summary, [$first->channel])) {
                DeferredNotification::query()->whereKey($items->modelKeys())->update(['delivered_at' => now()]);
            }
        }

        return self::SUCCESS;
    }
}
