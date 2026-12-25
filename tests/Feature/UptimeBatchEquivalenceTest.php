<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringDailyResult;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\User;
use App\Services\MonitoringAvailabilityService;
use App\Services\MonitoringStatsCache;
use App\Services\PrometheusMetricsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class UptimeBatchEquivalenceTest extends TestCase
{
    public function test_batched_ranges_equal_per_monitoring_ranges(): void
    {
        Date::setTestNow('2026-06-15 13:47:12');
        Package::factory()->create(['monitoring_limit' => 50]);
        $user = User::factory()->create();
        $now = Date::now();
        $window = fn (int $days): Carbon => $now->copy()->subDays($days)->startOfDay();

        $make = function (array $attributes = []) use ($user): Monitoring {
            return Monitoring::factory()->for($user)->create($attributes + ['created_at' => Date::now()->subDays(90)]);
        };
        $response = function (Monitoring $m, Carbon $at, string $status): void {
            MonitoringResponse::factory()->create(['monitoring_id' => $m->id, 'status' => $status, 'created_at' => $at, 'updated_at' => $at]);
        };
        $incident = function (Monitoring $m, Carbon $down, ?Carbon $up): void {
            Incident::query()->create(['monitoring_id' => $m->id, 'down_at' => $down, 'up_at' => $up]);
        };

        $monitorings = [];

        // incidents and responses spanning every window edge, maintenance, paused
        foreach (['active' => [], 'paused' => ['status' => 'paused'], 'maintenance' => ['maintenance_from' => Date::now()->subHours(3), 'maintenance_until' => Date::now()->addHour()]] as $attributes) {
            $m = $make($attributes);
            foreach ([40, 30, 7, 1] as $days) {
                $response($m, $window($days)->subMinutes(30), 'down');
                $response($m, $window($days), 'up');
                $response($m, $window($days)->addMinutes(20), 'down');
                $response($m, $window($days)->addMinutes(50), 'unknown');
                $incident($m, $window($days)->subHour(), $window($days)->addHour());
                $incident($m, $window($days)->subHours(2), $window($days));
                $incident($m, $window($days)->subHours(2), $window($days)->subSecond());
            }
            $response($m, $now->copy()->subMinutes(10), 'up');
            $incident($m, $now->copy()->subMinutes(5), null);
            foreach (range(1, 35) as $d) {
                MonitoringDailyResult::query()->create(['monitoring_id' => $m->id, 'date' => $now->copy()->subDays($d)->toDateString(), 'uptime_minutes' => 1400 - $d, 'downtime_minutes' => 40, 'unknown_minutes' => $d, 'uptime_total' => 280, 'downtime_total' => 8, 'unknown_total' => 1, 'uptime_percentage' => 97, 'downtime_percentage' => 3, 'unknown_percentage' => 0, 'incidents_count' => 0]);
            }
            $monitorings[] = $m;
        }

        // brand new without any data; brand new with data; old but tracked since 2h; old without data
        $monitorings[] = $make(['created_at' => $now->copy()->subHour()]);
        $new = $make(['created_at' => $now->copy()->subHours(5)]);
        $response($new, $now->copy()->subHours(4), 'up');
        $response($new, $now->copy()->subHours(4), 'down');
        $response($new, $now->copy()->subHours(2), 'up');
        $incident($new, $now->copy()->subHours(6), $now->copy()->subHours(4));
        $incident($new, $now->copy()->subHours(6), $now->copy()->subHours(4)->subSecond());
        $monitorings[] = $new;
        $late = $make();
        $response($late, $now->copy()->subHours(2), 'down');
        $incident($late, $now->copy()->subHours(30), $now->copy()->subHours(3));
        $incident($late, $now->copy()->subHours(2), null);
        $monitorings[] = $late;
        $monitorings[] = $make();

        // response codes decide up or down too
        $coded = $make();
        foreach ([[30, 'up', 500], [20, 'up', 200], [10, null, 503], [5, null, null]] as [$hours, $status, $code]) {
            MonitoringResponse::factory()->create(['monitoring_id' => $coded->id, 'status' => $status ?? 'unknown', 'http_status_code' => $code, 'created_at' => $now->copy()->subHours($hours)]);
        }
        $monitorings[] = $coded;

        $collection = Monitoring::query()->whereKey(array_map(fn (Monitoring $m) => $m->id, $monitorings))->orderBy('id')->get();
        $service = resolve(MonitoringAvailabilityService::class);
        $batched = $service->getUptimeDowntimesForRangesMany($collection, [1, 7, 30]);

        foreach ($collection as $m) {
            $single = $service->getUptimeDowntimesForRanges($m, [1, 7, 30]);
            $this->assertSame(serialize($single), serialize($batched[$m->id]), (string) array_search($m->id, array_map(fn ($x) => $x->id, $monitorings), true));
        }

        // The scrape must leave the same entry in the cache it shares with the REST uptime summary, and reuse it.
        $this->app['env'] = 'production';
        $cache = resolve(MonitoringStatsCache::class);
        $metrics = resolve(PrometheusMetricsService::class);
        $first = $metrics->render($user, false);

        foreach ($collection as $m) {
            $key = $cache->uptimeSummaryKey($m, collect([1, 7, 30]), Date::now()->endOfDay());
            $this->assertEquals($service->getUptimeDowntimesForRanges($m, [1, 7, 30]), $cache->get($m, $key));
        }

        Cache::forget(sprintf('metrics:prometheus:user:%s:text', $user->getKey()));
        $this->assertSame($first, $metrics->render($user, false));
    }
}
