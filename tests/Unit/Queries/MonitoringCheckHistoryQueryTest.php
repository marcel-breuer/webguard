<?php

declare(strict_types=1);

namespace Tests\Unit\Queries;

use App\Enums\MonitoringStatus;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\User;
use App\Queries\MonitoringCheckHistoryQuery;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonitoringCheckHistoryQueryTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_unbounded_history_paginates_in_order_across_live_and_archived_rows(): void
    {
        Date::setTestNow('2026-04-12 12:00:00');

        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory()->create())->create();

        $rows = [
            ['live', '00000000000000000000000006', 8],
            ['archived', '00000000000000000000000005', 8],
            ['live', '00000000000000000000000004', 9],
            ['archived', '00000000000000000000000003', 9],
            ['live', '00000000000000000000000002', 10],
            ['archived', '00000000000000000000000001', 10],
        ];

        foreach ($rows as [$source, $id, $daysAgo]) {
            $checkedAt = Date::now()->copy()->subDays($daysAgo);
            $table = $source === 'live' ? 'monitoring_response_results' : 'monitoring_response_archived';

            DB::table($table)->insert([
                'id' => $id,
                'monitoring_id' => $monitoring->id,
                'status' => MonitoringStatus::UP->value,
                'response_time' => 100,
                'created_at' => $checkedAt,
                'updated_at' => $checkedAt,
            ]);
        }

        $query = resolve(MonitoringCheckHistoryQuery::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $firstPage = $query->for((string) $monitoring->id, null, Date::now(), 0, 2);
        $secondPage = $query->for((string) $monitoring->id, null, Date::now(), 2, 2);
        $unionQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(static fn (string $sql): bool => str_contains($sql, 'monitoring_results'))
            ->values();

        $this->assertCount(2, $unionQueries);
        $this->assertStringContainsString('checked_at', $unionQueries[0]);
        $this->assertStringNotContainsString('COALESCE', $unionQueries[0]);
        $this->assertStringContainsString('checked_at', $unionQueries[1]);
        $this->assertStringNotContainsString('COALESCE', $unionQueries[1]);
        $this->assertSame(3, mb_substr_count($unionQueries[0], 'limit 2'));
        $this->assertSame(2, mb_substr_count($unionQueries[1], 'limit 4'));
        $this->assertSame([
            ['00000000000000000000000006', 'live'],
            ['00000000000000000000000005', 'archived'],
        ], $firstPage->map(fn (object $row): array => [$row->id, $row->source])->all());
        $this->assertSame([
            ['00000000000000000000000004', 'live'],
            ['00000000000000000000000003', 'archived'],
        ], $secondPage->map(fn (object $row): array => [$row->id, $row->source])->all());
    }

    public function test_range_bounded_history_limits_each_branch_and_paginates_across_sources(): void
    {
        Date::setTestNow('2026-04-12 12:00:00');

        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory()->create())->create();

        foreach ([
            ['live', '00000000000000000000000006', 8],
            ['archived', '00000000000000000000000005', 8],
            ['live', '00000000000000000000000004', 9],
            ['archived', '00000000000000000000000003', 9],
            ['live', '00000000000000000000000002', 10],
            ['archived', '00000000000000000000000001', 10],
        ] as [$source, $id, $daysAgo]) {
            $checkedAt = Date::now()->copy()->subDays($daysAgo);
            $table = $source === 'live' ? 'monitoring_response_results' : 'monitoring_response_archived';

            DB::table($table)->insert([
                'id' => $id,
                'monitoring_id' => $monitoring->id,
                'status' => MonitoringStatus::UP->value,
                'response_time' => 100,
                'created_at' => $checkedAt,
                'updated_at' => $checkedAt,
            ]);
        }

        $query = resolve(MonitoringCheckHistoryQuery::class);
        $startDate = Date::now()->copy()->subDays(11);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $firstPage = $query->for((string) $monitoring->id, $startDate, Date::now(), 0, 2);
        $secondPage = $query->for((string) $monitoring->id, $startDate, Date::now(), 2, 2);
        $unionQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(static fn (string $sql): bool => str_contains($sql, 'monitoring_results'))
            ->values();

        $this->assertCount(2, $unionQueries);
        $this->assertSame(3, mb_substr_count($unionQueries[0], 'limit 2'));
        $this->assertSame(2, mb_substr_count($unionQueries[1], 'limit 4'));
        $this->assertSame([
            ['00000000000000000000000006', 'live'],
            ['00000000000000000000000005', 'archived'],
        ], $firstPage->map(fn (object $row): array => [$row->id, $row->source])->all());
        $this->assertSame([
            ['00000000000000000000000004', 'live'],
            ['00000000000000000000000003', 'archived'],
        ], $secondPage->map(fn (object $row): array => [$row->id, $row->source])->all());
    }

    public function test_observed_at_controls_history_order_and_range_membership(): void
    {
        Date::setTestNow('2026-04-12 12:00:00');

        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory()->create())->create();
        $receiptAt = Date::now()->subDays(10);

        DB::table('monitoring_response_results')->insert([
            'id' => '00000000000000000000000001',
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP->value,
            'created_at' => $receiptAt,
            'observed_at' => Date::now()->subHour(),
            'updated_at' => $receiptAt,
        ]);

        $rows = resolve(MonitoringCheckHistoryQuery::class)->forRange(
            (string) $monitoring->id,
            Date::now()->subHours(2),
            Date::now(),
        );

        $this->assertCount(1, $rows);
        $this->assertSame('live', $rows->first()->source);
        $this->assertSame(Date::now()->subHour()->toDateTimeString(), $rows->first()->checked_at);
    }
}
