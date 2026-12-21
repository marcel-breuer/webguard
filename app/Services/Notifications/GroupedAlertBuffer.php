<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Jobs\Notifications\FlushGroupedAlertsJob;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

final class GroupedAlertBuffer
{
    /** @param list<string>|null $channels */
    public function add(User $recipient, Monitoring $monitoring, Incident $incident, ?array $channels = null): void
    {
        $key = sprintf('alert-group:%s:%s', $recipient->id, $monitoring->team_id ?? 'personal');
        $window = max(1, (int) config('notifications.grouping_window_seconds', 120));
        Cache::lock($key . ':mutex', 10)->block(5, function () use ($key, $monitoring, $incident, $channels, $window): void {
            $entries = Cache::get($key, []);
            $entries = is_array($entries) ? $entries : [];
            $isNew = $entries === [];
            $entries[] = ['monitoring_id' => $monitoring->id, 'incident_id' => $incident->id, 'channels' => $channels];
            Cache::put($key, $entries, now()->addSeconds($window + 30));
            if ($isNew) {
                FlushGroupedAlertsJob::dispatch($key)->delay(now()->addSeconds($window));
            }
        });
    }
}
