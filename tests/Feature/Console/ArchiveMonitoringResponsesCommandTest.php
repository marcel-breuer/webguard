<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Enums\MonitoringStatus;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ArchiveMonitoringResponsesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_archives_maintenance_responses_as_unknown_instead_of_down(): void
    {
        Date::setTestNow('2026-03-24 12:00:00');

        Package::factory()->create();
        $user = User::factory()->create();

        $monitoringInMaintenance = Monitoring::factory()->for($user)->create([
            'maintenance_from' => Date::parse('2026-03-16 00:00:00'),
            'maintenance_until' => Date::parse('2026-03-16 23:59:59'),
        ]);

        $monitoringWithoutMaintenance = Monitoring::factory()->for($user)->create();

        $monitoringResponse = MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoringInMaintenance->id,
            'status' => MonitoringStatus::DOWN,
            'http_status_code' => 503,
            'response_time' => null,
            'created_at' => Date::parse('2026-03-16 12:00:00'),
            'updated_at' => Date::parse('2026-03-16 12:00:00'),
        ]);

        $regularResponse = MonitoringResponse::query()->forceCreate([
            'monitoring_id' => $monitoringWithoutMaintenance->id,
            'status' => MonitoringStatus::DOWN,
            'http_status_code' => 503,
            'response_time' => null,
            'created_at' => Date::parse('2026-03-16 13:00:00'),
            'updated_at' => Date::parse('2026-03-16 13:00:00'),
        ]);

        Artisan::call('monitoring:archive-responses');

        $this->assertDatabaseMissing('monitoring_response_results', ['id' => $monitoringResponse->id]);
        $this->assertDatabaseMissing('monitoring_response_results', ['id' => $regularResponse->id]);

        $this->assertDatabaseHas('monitoring_response_archived', [
            'id' => $monitoringResponse->id,
            'monitoring_id' => $monitoringInMaintenance->id,
            'status' => MonitoringStatus::UNKNOWN->value,
            'http_status_code' => null,
        ]);

        $this->assertDatabaseHas('monitoring_response_archived', [
            'id' => $regularResponse->id,
            'monitoring_id' => $monitoringWithoutMaintenance->id,
            'status' => MonitoringStatus::DOWN->value,
            'http_status_code' => 503,
        ]);
    }

    public function test_an_interrupted_run_keeps_finished_chunks_and_loses_and_duplicates_nothing(): void
    {
        Date::setTestNow('2026-03-24 12:00:00');

        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory()->create())->create();
        $createdAt = Date::parse('2026-03-16 12:00:00');

        MonitoringResponse::query()->insert(array_map(static fn (): array => [
            'id' => (string) Str::ulid(),
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP->value,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ], range(1, 2500)));
        $ids = MonitoringResponse::query()->orderBy('id')->pluck('id')->all();

        // Die in the middle of the second chunk: after its insert, before its delete.
        $inserts = 0;
        $interrupt = true;
        DB::listen(static function (QueryExecuted $query) use (&$inserts, &$interrupt): void {
            if ($interrupt && str_starts_with($query->sql, 'insert into "monitoring_response_archived"') && ++$inserts === 2) {
                throw new RuntimeException('interrupted');
            }
        });

        try {
            Artisan::call('monitoring:archive-responses');
            $this->fail('The run was not interrupted.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame('interrupted', $runtimeException->getMessage());
        }

        $this->assertSame(array_slice($ids, 0, 1000), DB::table('monitoring_response_archived')->orderBy('id')->pluck('id')->all());
        $this->assertSame(array_slice($ids, 1000), MonitoringResponse::query()->orderBy('id')->pluck('id')->all());

        $interrupt = false;
        Artisan::call('monitoring:archive-responses');

        $this->assertSame($ids, DB::table('monitoring_response_archived')->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseCount('monitoring_response_results', 0);
    }
}
