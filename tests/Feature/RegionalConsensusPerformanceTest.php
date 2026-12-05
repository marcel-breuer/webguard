<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MonitoringStatus;
use App\Enums\RegionalConsensusStatus;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\User;
use App\Services\RegionalConsensusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RegionalConsensusPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_snapshot_uses_only_the_latest_response_for_each_location_and_preserves_ties(): void
    {
        Date::setTestNow('2026-12-05 12:00:00');
        $monitoring = $this->createMonitoring(['de-1', 'us-1', 'jp-1']);
        $this->insertResponse($monitoring, 'de-1', '01J00000000000000000000001', MonitoringStatus::DOWN, '2026-12-05 11:00:00');
        $this->insertResponse($monitoring, 'de-1', '01J00000000000000000000002', MonitoringStatus::UP, '2026-12-05 11:00:00');
        $this->insertResponse($monitoring, 'us-1', '01J00000000000000000000003', MonitoringStatus::DOWN, '2026-12-05 11:55:00');

        $snapshot = resolve(RegionalConsensusService::class)->snapshot($monitoring->fresh(), includeUnavailableEvidence: true);

        $this->assertSame(1, $snapshot['reporting_locations']);
        $this->assertSame(RegionalConsensusStatus::LOCALIZED, $snapshot['status']);
        $this->assertSame(['de-1' => 'unknown', 'us-1' => 'down', 'jp-1' => 'unknown'], collect($snapshot['locations'])->mapWithKeys(
            static fn (array $location): array => [$location['code'] => $location['status']],
        )->all());
        $this->assertSame('stale', $snapshot['locations'][0]['availability']);
        $this->assertSame('missing', $snapshot['locations'][2]['availability']);
        $this->assertSame('01J00000000000000000000002', DB::table('monitoring_response_results')->where('location_code', 'de-1')->orderByDesc('id')->value('id'));
    }

    public function test_snapshot_query_count_is_bounded_by_locations_not_history_size(): void
    {
        Date::setTestNow('2026-12-05 12:00:00');
        $monitoring = $this->createMonitoring(['de-1', 'us-1']);
        $this->insertHistory($monitoring, 4, 0);
        $smallHistoryQueries = $this->snapshotQueryCount($monitoring);
        $this->insertHistory($monitoring, 96, 4);
        $largeHistoryQueries = $this->snapshotQueryCount($monitoring);

        $this->assertSame(2, $smallHistoryQueries);
        $this->assertSame($smallHistoryQueries, $largeHistoryQueries);
    }

    public function test_response_time_baseline_has_a_covering_index(): void
    {
        $indexes = collect(Schema::getIndexes('monitoring_response_results'));
        $index = $indexes->firstWhere('name', 'monitoring_response_baseline_idx');

        $this->assertNotNull($index);
        $this->assertSame(['monitoring_id', 'location_code', 'created_at', 'status', 'response_time'], $index['columns']);
    }

    /** @param list<string> $locations */
    private function createMonitoring(array $locations): Monitoring
    {
        Package::factory()->create();

        return Monitoring::factory()->for(User::factory())->create([
            'type' => 'ping',
            'preferred_location' => $locations[0],
            'preferred_locations' => array_slice($locations, 1),
        ]);
    }

    private function insertResponse(Monitoring $monitoring, string $location, string $id, MonitoringStatus $status, string $createdAt): void
    {
        DB::table('monitoring_response_results')->insert([
            'id' => $id,
            'monitoring_id' => $monitoring->id,
            'location_code' => $location,
            'status' => $status->value,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function insertHistory(Monitoring $monitoring, int $count, int $offset): void
    {
        $rows = [];
        foreach (['de-1', 'us-1'] as $locationIndex => $location) {
            for ($index = 0; $index < $count; $index++) {
                $id = mb_str_pad(dechex($locationIndex * 1000 + $offset + $index + 100), 26, '0', STR_PAD_LEFT);
                $rows[] = [
                    'id' => $id,
                    'monitoring_id' => $monitoring->id,
                    'location_code' => $location,
                    'status' => MonitoringStatus::UP->value,
                    'created_at' => Date::now()->subSeconds($index + 1),
                    'updated_at' => Date::now()->subSeconds($index + 1),
                ];
            }
        }

        DB::table('monitoring_response_results')->insert($rows);
    }

    private function snapshotQueryCount(Monitoring $monitoring): int
    {
        DB::connection()->enableQueryLog();
        DB::flushQueryLog();

        resolve(RegionalConsensusService::class)->snapshot($monitoring->fresh());

        $count = collect(DB::getQueryLog())
            ->filter(static fn (array $query): bool => str_contains($query['query'], 'monitoring_response_results'))
            ->count();
        DB::disableQueryLog();

        return $count;
    }
}
