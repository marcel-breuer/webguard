<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Monitoring;
use App\Models\TeamMembership;
use App\Models\User;
use Closure;
use Illuminate\Cache\TaggableStore;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class OperationsOverviewCache
{
    private const TAG = 'operations-overview';

    private const TREND_TAG = 'operations-overview-trend';

    private const TTL_SECONDS = 30;

    // Daily aggregates change less often than live dashboard state; this still refreshes them within minutes.
    private const TREND_TTL_SECONDS = 300;

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function remember(User $user, Closure $callback): array
    {
        if (! $this->supportsTaggedCache()) {
            return $callback();
        }

        try {
            return Cache::tags($this->tags($user))->remember(
                $this->key($user),
                self::TTL_SECONDS,
                $callback,
            );
        } catch (Throwable) {
            return $callback();
        }
    }

    /**
     * @template TValue of array<string, mixed>
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public function rememberUserProjection(User $user, string $projection, Closure $callback): array
    {
        if (! $this->supportsTaggedCache()) {
            return $callback();
        }

        try {
            return Cache::tags($this->tags($user))->remember(
                $this->key($user) . ':' . $projection,
                self::TTL_SECONDS,
                $callback,
            );
        } catch (Throwable) {
            return $callback();
        }
    }

    /**
     * @param  list<string>  $monitoringIds
     * @param  Closure(): list<array{date:string,label:string,uptime_percentage:float|null,has_data:bool}>  $callback
     * @return list<array{date:string,label:string,uptime_percentage:float|null,has_data:bool}>
     */
    public function rememberTrend(User $user, array $monitoringIds, string $date, Closure $callback): array
    {
        if (! $this->supportsTaggedCache()) {
            return $callback();
        }

        sort($monitoringIds);

        try {
            return Cache::tags([self::TREND_TAG])->remember(
                sprintf('%s:trend:%s:%s:%s:%s', self::TAG, $user->getKey(), $date, app()->getLocale(), hash('sha256', implode(',', $monitoringIds))),
                self::TREND_TTL_SECONDS,
                $callback,
            );
        } catch (Throwable) {
            return $callback();
        }
    }

    public function flushForMonitoring(Monitoring $monitoring): void
    {
        if (! $this->supportsTaggedCache()) {
            return;
        }

        try {
            $userIds = $monitoring->team_id === null
                ? collect()
                : TeamMembership::query()->where('team_id', $monitoring->team_id)->pluck('user_id');

            if ($monitoring->user_id !== null) {
                $userIds->push($monitoring->user_id);
            }

            foreach ($userIds->unique() as $userId) {
                Cache::tags([self::TAG . ':user:' . $userId])->flush();
            }
        } catch (Throwable) {
            // The bounded TTL keeps the projection fresh when the cache is unavailable.
        }
    }

    public function flush(): void
    {
        if (! $this->supportsTaggedCache()) {
            return;
        }

        try {
            Cache::tags([self::TAG])->flush();
            Cache::tags([self::TREND_TAG])->flush();
        } catch (Throwable) {
            // The bounded TTL keeps the projection fresh when the cache is unavailable.
        }
    }

    /**
     * @return array<int, string>
     */
    public function tags(User $user): array
    {
        return [self::TAG, self::TAG . ':user:' . $user->getKey()];
    }

    public function key(User $user): string
    {
        return sprintf('%s:user:%s', self::TAG, $user->getKey());
    }

    private function supportsTaggedCache(): bool
    {
        return Cache::getStore() instanceof TaggableStore;
    }
}
