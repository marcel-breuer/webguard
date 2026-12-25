<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Enums\MonitoringType;
use App\Models\MaintenanceWindow;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\User;
use App\Services\Availability\LiveTodayAvailability;
use App\Services\Availability\RawResponseAvailabilityAccumulator;
use App\Services\MonitoringHealthEvaluator;
use App\Services\Monitorings\ResetMonitoringResultsService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/** Every result is compared with one uncached row-by-row pass over the whole day. */
class LiveTodayTrendAggregationTest extends TestCase
{
    private string $originalTimezone;

    private Randomizer $random;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalTimezone = date_default_timezone_get();
        Package::factory()->create(['monitoring_limit' => 100]);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalTimezone);
        Date::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, array{string, string}> */
    public static function days(): array
    {
        return [
            'utc' => ['UTC', '2026-06-10'],
            'berlin' => ['Europe/Berlin', '2026-06-10'],
            'quarter hour offset' => ['Asia/Kathmandu', '2026-01-01'],
            'clocks go forward' => ['Europe/Berlin', '2026-03-29'],
            'clocks go back' => ['Europe/Berlin', '2026-10-25'],
        ];
    }

    /** Seeded, so a failure reproduces. Rows arrive over the day and are read in between. */
    #[DataProvider('days')]
    public function test_resumed_minutes_match_a_full_pass(string $timezone, string $day): void
    {
        config(['app.timezone' => $timezone]);
        date_default_timezone_set($timezone);
        // Own engine: factories draw from the global one.
        $this->random = new Randomizer(new Mt19937(1308));
        Date::setTestNow(Date::parse($day . ' 00:00:00'));
        $start = Date::today();
        $monitorings = $this->monitorings(8);
        // Yesterday's rows must not count.
        $this->randomResponse($monitorings[0], $start->copy()->subSecond());

        $offset = 0;
        while ($offset < 82000) {
            $step = [1, 30, 61, 300, 2000, 7000][$this->random->getInt(0, 5)];
            foreach ($monitorings->take(7) as $monitoring) {
                for ($index = $this->random->getInt(0, 3); $index > 0; $index--) {
                    // Ties, sub-minute spacing and gaps since the previous read.
                    $this->randomResponse($monitoring, $start->copy()->addSeconds($offset + $this->random->getInt(0, $step)));
                }
            }
            $offset += $step;
            Date::setTestNow($start->copy()->addSeconds($offset));

            $this->assertSame($this->fullPass($monitorings), $this->minutes($monitorings), "at +{$offset}s");
        }
    }

    public function test_a_later_read_only_loads_responses_newer_than_the_checkpoint(): void
    {
        Date::setTestNow(Date::parse('2026-06-10 12:00:00'));
        $monitorings = $this->monitorings(1);
        $this->randomResponse($monitorings[0], Date::today());
        $this->minutes($monitorings);

        DB::enableQueryLog();
        $this->minutes($monitorings);

        // Only the query that loads rows; the count check covers the whole day from the index.
        $bindings = collect(DB::getQueryLog())->filter(static fn (array $query): bool => str_contains($query['query'], 'vital_values'))->pluck('bindings')->flatten();
        DB::disableQueryLog();
        $this->assertContains('2026-06-10 11:59:00', $bindings);
        $this->assertNotContains('2026-06-10 00:00:00', $bindings);
    }

    public function test_changed_settings_reset_results_and_monitoring_sets_are_not_served_from_old_checkpoints(): void
    {
        Date::setTestNow(Date::parse('2026-06-10 12:00:00'));
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create(['type' => MonitoringType::HTTP, 'expected_http_statuses' => '200-299']);
        $other = Monitoring::factory()->for($user)->create(['type' => MonitoringType::PING]);
        $this->response($monitoring, Date::today(), 'up', 204);
        $this->response($other, Date::today(), 'down');
        $both = new Collection([$monitoring, $other]);

        $this->assertSame(['uptime_minutes' => 720, 'downtime_minutes' => 720, 'unknown_minutes' => 0], $this->minutes($both));
        $this->assertSame(['uptime_minutes' => 720, 'downtime_minutes' => 0, 'unknown_minutes' => 0], $this->minutes(new Collection([$monitoring])));

        $monitoring->update(['expected_http_statuses' => '200']);
        $this->assertSame(['uptime_minutes' => 0, 'downtime_minutes' => 1440, 'unknown_minutes' => 0], $this->minutes($both));

        resolve(ResetMonitoringResultsService::class)->reset($monitoring);
        $this->assertSame(['uptime_minutes' => 0, 'downtime_minutes' => 720, 'unknown_minutes' => 0], $this->minutes($both));
    }

    public function test_responses_changing_behind_a_checkpoint_cause_a_recompute(): void
    {
        Date::setTestNow(Date::parse('2026-06-10 12:00:00'));
        $monitorings = $this->monitorings(3);
        foreach ($monitorings as $monitoring) {
            $this->response($monitoring, Date::today(), 'up', 200);
            $this->response($monitoring, Date::today()->setTime(6, 0), 'up', 200);
        }
        $this->minutes($monitorings);

        // A late commit or a slow clock, far older than the checkpoint's end.
        $this->response($monitorings[0], Date::today()->setTime(3, 0), 'down', 500);
        $this->assertSame($this->fullPass($monitorings), $this->minutes($monitorings));

        // Any delete path, without telling the cache.
        DB::table('monitoring_response_results')->where('monitoring_id', $monitorings[0]->id)->where('status', 'down')->delete();
        $this->assertSame($this->fullPass($monitorings), $this->minutes($monitorings));

        resolve(ResetMonitoringResultsService::class)->reset($monitorings[1]);
        $this->assertSame($this->fullPass($monitorings), $this->minutes($monitorings));
    }

    public function test_every_monitoring_attribute_the_evaluator_reads_is_part_of_the_checkpoint_key(): void
    {
        $source = (string) file_get_contents(app_path('Services/MonitoringHealthEvaluator.php'));
        preg_match_all('/\$monitoring->(\w+)(?!\w|\()/', $source, $matches);

        $this->assertNotEmpty($matches[1]);
        $this->assertSame([], array_values(array_diff(array_unique($matches[1]), MonitoringHealthEvaluator::EVALUATED_ATTRIBUTES)));
    }

    public function test_maintenance_does_not_change_the_minutes_and_no_history_yields_none(): void
    {
        Date::setTestNow(Date::parse('2026-06-10 12:00:00'));
        $monitorings = $this->monitorings(1);
        $this->assertSame(['uptime_minutes' => 0, 'downtime_minutes' => 0, 'unknown_minutes' => 0], $this->minutes($monitorings));

        $monitorings = $this->monitorings(1);
        $this->response($monitorings[0], Date::now()->subHour(), 'down');
        $before = $this->fullPass($monitorings);
        MaintenanceWindow::query()->create([
            'monitoring_id' => $monitorings[0]->id,
            'starts_at' => Date::now()->subHour(),
            'duration_minutes' => 120,
            'recurrence' => 'weekly',
            'timezone' => 'UTC',
            'enabled' => true,
        ]);

        $this->assertSame($before, $this->minutes($monitorings));
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int}
     */
    private function minutes(Collection $monitorings): array
    {
        return resolve(LiveTodayAvailability::class)->minutes($monitorings, Date::today(), Date::now());
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array{uptime_minutes:int,downtime_minutes:int,unknown_minutes:int}
     */
    private function fullPass(Collection $monitorings): array
    {
        $rows = DB::table('monitoring_response_results')
            ->whereIn('monitoring_id', $monitorings->modelKeys())
            ->whereBetween('created_at', [Date::today(), Date::now()])
            ->orderBy('monitoring_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return array_intersect_key(
            resolve(RawResponseAvailabilityAccumulator::class)->accumulate($rows, $monitorings->keyBy('id'), Date::today()->getTimestamp(), Date::now()->getTimestamp()),
            ['uptime_minutes' => 0, 'downtime_minutes' => 0, 'unknown_minutes' => 0],
        );
    }

    /** @return Collection<int, Monitoring> */
    private function monitorings(int $count): Collection
    {
        $user = User::factory()->create();
        $types = MonitoringType::cases();

        return new Collection(array_map(static fn (int $index): Monitoring => Monitoring::factory()->for($user)->create([
            'type' => $types[$index % count($types)],
            'expected_http_statuses' => '200-299',
            'dns_expected_values' => ['a'],
            'server_health_cpu_threshold_percent' => 90,
        ]), range(0, $count - 1)));
    }

    private function randomResponse(Monitoring $monitoring, Carbon $at): void
    {
        $flag = [true, false, null];
        $this->response(
            $monitoring,
            $at,
            ['up', 'down', 'unknown'][$this->random->getInt(0, 2)],
            [null, 200, 500][$this->random->getInt(0, 2)],
            [null, ['cpu_usage_percent' => $this->random->getInt(0, 100)]][$this->random->getInt(0, 1)],
            [
                'transport_succeeded' => $flag[$this->random->getInt(0, 2)],
                'connection_succeeded' => $flag[$this->random->getInt(0, 2)],
                'heartbeat_received' => $flag[$this->random->getInt(0, 2)],
                'observed_values' => [['A'], ['b']][$this->random->getInt(0, 1)],
            ],
        );
    }

    /**
     * @param  array<string, mixed>|null  $metrics
     * @param  array<string, mixed>|null  $vitals
     */
    private function response(Monitoring $monitoring, Carbon $at, string $status, ?int $httpStatusCode = null, ?array $metrics = null, ?array $vitals = null): void
    {
        MonitoringResponse::query()->forceCreate([
            'id' => (string) Str::ulid(),
            'monitoring_id' => $monitoring->id,
            'status' => $status,
            'http_status_code' => $httpStatusCode,
            'server_health_metrics' => $metrics,
            'vital_values' => $vitals,
            'created_at' => $at->format('Y-m-d H:i:s'),
            'updated_at' => $at->format('Y-m-d H:i:s'),
        ]);
    }
}
