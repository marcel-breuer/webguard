<?php

declare(strict_types=1);

namespace App\Jobs\Notifications;

use App\Enums\NotificationEventType;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\User;
use App\Services\Notifications\NotificationPayload;
use App\Services\Notifications\NotificationRouter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

final class FlushGroupedAlertsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly string $key) {}

    public function handle(NotificationRouter $router): void
    {
        $entries = Cache::pull($this->key, []);
        if (! is_array($entries) || $entries === []) {
            return;
        }
        $user = User::query()->find(explode(':', $this->key)[1] ?? '');
        if (! $user) {
            return;
        }
        $items = collect($entries)->filter(fn (mixed $entry): bool => is_array($entry))
            ->map(fn (array $entry): array => ['monitoring' => Monitoring::query()->find($entry['monitoring_id'] ?? ''), 'incident' => Incident::query()->find($entry['incident_id'] ?? '')])
            ->filter(fn (array $item): bool => $item['monitoring'] instanceof Monitoring && $item['incident'] instanceof Incident && $item['incident']->up_at === null)->values();
        if ($items->isEmpty()) {
            return;
        }
        $first = $items->first();
        $message = $items->map(fn (array $item): string => sprintf('%s (%s)', $item['monitoring']->name, $item['monitoring']->target))->implode("\n");
        $payload = $items->count() === 1
            ? new NotificationPayload(NotificationEventType::INCIDENT, 'Monitoring incident', $message, 'warning', $first['monitoring']->id, $first['monitoring']->name, $first['monitoring']->target, now(), ['incident_id' => $first['incident']->id])
            : new NotificationPayload(NotificationEventType::INCIDENT, 'Grouped monitoring incidents (' . $items->count() . ')', $message, 'warning', null, null, null, now(), ['grouped_alerts' => true]);
        $channelSets = collect($entries)->pluck('channels');
        $channels = null;
        if (! $channelSets->contains(null)) {
            $channels = [];
            foreach ($channelSets->flatten() as $channel) {
                if (is_string($channel) && ! in_array($channel, $channels, true)) {
                    $channels[] = $channel;
                }
            }
        }
        $router->dispatch($user, $payload, $channels);
    }
}
