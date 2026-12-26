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
use Illuminate\Database\Eloquent\Collection;

final class DispatchDeferredNotificationsCommand extends Command
{
    protected $signature = 'notifications:dispatch-deferred';

    protected $description = 'Deliver notifications deferred during quiet hours.';

    /** @var array<string, true> Groups that already failed in this run, so an unreachable channel is called only once. */
    private array $failedGroups = [];

    public function handle(NotificationRouter $router): int
    {
        $this->failedGroups = [];

        DeferredNotification::query()
            ->whereNull('delivered_at')
            ->where('deliver_after', '<=', now())
            ->chunkById(100, fn (Collection $items) => $this->dispatchBatch($items, $router));

        return self::SUCCESS;
    }

    /** @param Collection<int, DeferredNotification> $items */
    private function dispatchBatch(Collection $items, NotificationRouter $router): void
    {
        $users = User::query()->whereKey($items->pluck('user_id')->unique())->get()->keyBy('id');
        $groups = [];
        $closedIds = [];
        $incidentIds = [];

        foreach ($items as $item) {
            $user = $users->get($item->user_id);
            $payload = $item->payload;

            if (! $user || ! $this->hasValidPayloadShape($payload) || ! $router->hasActiveChannel($user, $item->channel)) {
                $closedIds[] = (string) $item->getKey();

                continue;
            }

            $incidentId = data_get($payload, 'meta.incident_id');

            if (is_string($incidentId)) {
                $incidentIds[] = $incidentId;
            }

            $groups[$user->id . ':' . $item->channel][] = [
                'item' => $item,
                'payload' => $payload,
                'user' => $user,
                'incident_id' => $incidentId,
            ];
        }

        $openIncidentIds = $incidentIds === []
            ? []
            : Incident::query()->whereKey(array_values(array_unique($incidentIds)))->whereNull('up_at')->pluck('id')->map(strval(...))->all();

        foreach ($groups as $groupKey => $group) {
            $deliverable = [];

            foreach ($group as $entry) {
                if (is_string($entry['incident_id']) && ! in_array($entry['incident_id'], $openIncidentIds, true)) {
                    $closedIds[] = (string) $entry['item']->getKey();

                    continue;
                }

                $deliverable[] = $entry;
            }

            if ($deliverable === [] || isset($this->failedGroups[$groupKey])) {
                continue;
            }

            $first = $deliverable[0];
            $entries = array_map(fn (array $entry): string => sprintf(
                '%s: %s',
                filled(data_get($entry['payload'], 'monitoring.name'))
                    ? $entry['payload']['monitoring']['name']
                    : $entry['payload']['title'],
                $entry['payload']['message'],
            ), $deliverable);
            $summary = new NotificationPayload(
                eventType: NotificationEventType::INCIDENT,
                title: 'Quiet hours summary (' . count($deliverable) . ')',
                message: implode("\n", $entries),
                severity: 'warning',
                monitoringId: null,
                monitoringName: null,
                monitoringTarget: null,
                occurredAt: now(),
                meta: ['quiet_hours_replay' => true],
            );

            if ($router->dispatch($first['user'], $summary, [$first['item']->channel])) {
                // Close right after sending, so an aborted run cannot send the same summary twice.
                $this->close(array_map(fn (array $entry): string => (string) $entry['item']->getKey(), $deliverable));
            } else {
                $this->failedGroups[$groupKey] = true;
            }
        }

        $this->close($closedIds);
    }

    /** @param list<string> $ids */
    private function close(array $ids): void
    {
        if ($ids !== []) {
            DeferredNotification::query()->whereKey($ids)->update(['delivered_at' => now()]);
        }
    }

    private function hasValidPayloadShape(mixed $payload): bool
    {
        return is_array($payload)
            && is_string($payload['title'] ?? null)
            && is_string($payload['message'] ?? null);
    }
}
