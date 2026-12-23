<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MonitoringStatus;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\User;
use App\Observers\MonitoringResponseObserver;
use App\Services\MonitoringStatsCache;
use Illuminate\Cache\TaggableStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class MonitoringResponseObserverCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_operations_cache_flushes_for_first_response_but_not_unchanged_status(): void
    {
        $monitoring = $this->createMonitoring();
        $this->expectOverviewFlushes($monitoring, 1);
        $statsCache = Mockery::mock(MonitoringStatsCache::class);
        $statsCache->shouldReceive('flush')->twice();
        $this->app->instance(MonitoringStatsCache::class, $statsCache);

        $observer = resolve(MonitoringResponseObserver::class);
        $response = $this->insertResponse($monitoring, 'up');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $observer->created($response);
        $orderedResponseQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(static fn (string $query): bool => str_contains($query, 'monitoring_response_results') && str_contains(mb_strtolower($query), 'order by'));
        DB::disableQueryLog();

        $this->assertNotEmpty($orderedResponseQueries);
        foreach ($orderedResponseQueries as $query) {
            $this->assertStringContainsString('checked_at', $query);
            $this->assertStringNotContainsString('COALESCE', $query);
        }

        $observer->created($this->insertResponse($monitoring, 'up'));
    }

    public function test_operations_cache_flushes_when_availability_changes(): void
    {
        $monitoring = $this->createMonitoring(['failure_confirmation_threshold' => 2]);
        $this->expectOverviewFlushes($monitoring, 2);
        $statsCache = Mockery::mock(MonitoringStatsCache::class);
        $statsCache->shouldReceive('flush')->twice();
        $this->app->instance(MonitoringStatsCache::class, $statsCache);

        $observer = resolve(MonitoringResponseObserver::class);
        $observer->created($this->insertResponse($monitoring, 'up'));
        $observer->created($this->insertResponse($monitoring, 'down'));
    }

    public function test_incident_creation_flushes_the_operations_cache(): void
    {
        $monitoring = $this->createMonitoring(['failure_confirmation_threshold' => 1]);
        Cache::shouldReceive('getStore')->andReturn(Mockery::mock(TaggableStore::class));
        $tagRepository = Mockery::mock();
        $tagRepository->shouldReceive('flush')->atLeast()->twice();
        $tagsUsed = [];
        Cache::shouldReceive('tags')->andReturnUsing(static function (array $tags) use (&$tagsUsed, $tagRepository) {
            $tagsUsed[] = $tags;

            return $tagRepository;
        });
        $statsCache = Mockery::mock(MonitoringStatsCache::class);
        $statsCache->shouldReceive('flush')->twice();
        $this->app->instance(MonitoringStatsCache::class, $statsCache);

        resolve(MonitoringResponseObserver::class)->created($this->insertResponse($monitoring, 'down'));

        $this->assertTrue(Incident::query()->where('monitoring_id', $monitoring->id)->exists());
        $this->assertContains(['operations-overview'], $tagsUsed);
        $this->assertContains(['operations-overview:user:' . $monitoring->user_id], $tagsUsed);
    }

    public function test_regional_incident_closure_flushes_even_when_location_availability_is_unchanged(): void
    {
        $monitoring = $this->createMonitoring([
            'preferred_location' => 'de-1',
            'preferred_locations' => ['us-1'],
            'failure_confirmation_threshold' => 1,
        ]);
        $this->assertSame(['de-1', 'us-1'], $monitoring->fresh()->preferredLocationCodes());
        Date::setTestNow('2026-12-05 12:00:00');
        $this->insertResponse($monitoring, 'down', 'de-1');
        $this->assertSame('localized', resolve(\App\Services\RegionalConsensusService::class)->snapshot($monitoring->fresh())['status']->value);
        DB::table('incidents')->insert([
            'id' => (string) str()->ulid(),
            'monitoring_id' => $monitoring->id,
            'down_at' => now()->subMinutes(1),
            'consensus_status' => 'regional',
            'affected_locations' => json_encode(['us-1'], JSON_THROW_ON_ERROR),
            'created_at' => now()->subMinutes(1),
            'updated_at' => now()->subMinutes(1),
        ]);
        Cache::shouldReceive('getStore')->andReturn(Mockery::mock(TaggableStore::class));
        $tagRepository = Mockery::mock();
        $tagRepository->shouldReceive('flush')->atLeast()->twice();
        $tagsUsed = [];
        Cache::shouldReceive('tags')->andReturnUsing(static function (array $tags) use (&$tagsUsed, $tagRepository) {
            $tagsUsed[] = $tags;

            return $tagRepository;
        });
        $statsCache = Mockery::mock(MonitoringStatsCache::class);
        $statsCache->shouldReceive('flush')->twice();
        $this->app->instance(MonitoringStatsCache::class, $statsCache);
        $observer = resolve(MonitoringResponseObserver::class);

        $observer->created($this->insertResponse($monitoring, 'down', 'de-1'));

        $this->assertNotNull(Incident::query()->where('monitoring_id', $monitoring->id)->sole()->up_at);
        $this->assertSame(1, count(array_filter($tagsUsed, static fn (array $tags): bool => $tags === ['operations-overview:user:' . $monitoring->user_id])));
    }

    /** @param array<string, mixed> $attributes */
    private function createMonitoring(array $attributes = []): Monitoring
    {
        Package::factory()->create();

        return Monitoring::factory()->for(User::factory())->create([
            'type' => 'ping',
            ...$attributes,
        ]);
    }

    private function insertResponse(Monitoring $monitoring, string $status, ?string $location = null): MonitoringResponse
    {
        $id = (string) str()->ulid();
        $createdAt = now()->addSeconds((int) DB::table('monitoring_response_results')->count());
        DB::table('monitoring_response_results')->insert([
            'id' => $id,
            'monitoring_id' => $monitoring->id,
            'location_code' => $location,
            'status' => $status === 'up' ? MonitoringStatus::UP->value : MonitoringStatus::DOWN->value,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return MonitoringResponse::query()->findOrFail($id);
    }

    private function expectOverviewFlushes(Monitoring $monitoring, int $times): void
    {
        Cache::shouldReceive('getStore')->andReturn(Mockery::mock(TaggableStore::class));
        $tagRepository = Mockery::mock();
        $tagRepository->shouldReceive('flush')->times($times);
        Cache::shouldReceive('tags')
            ->times($times)
            ->with(['operations-overview:user:' . $monitoring->user_id])
            ->andReturn($tagRepository);
    }
}
