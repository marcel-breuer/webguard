<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Availability;

use App\Models\Monitoring;
use App\Models\Package;
use App\Models\User;
use App\Services\Availability\RawAvailabilityCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RawAvailabilityStateAtStartTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_monitoring_starts_the_window_in_its_latest_earlier_state(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 12:00:00'));
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        // More monitorings than one chunk of lookups holds.
        $monitorings = Monitoring::factory()->count(101)->for($user)->create();
        $start = Carbon::parse('2026-03-10 00:00:00');

        foreach ($monitorings as $monitoring) {
            foreach ([['down', '2026-03-08 00:00:00', 'a'], ['down', '2026-03-09 00:00:00', 'b'], ['up', '2026-03-09 00:00:00', 'c']] as [$status, $at, $order]) {
                DB::table('monitoring_response_results')->insert([
                    'id' => mb_substr($monitoring->id, 1) . $order,
                    'monitoring_id' => $monitoring->id,
                    'status' => $status,
                    'created_at' => $at,
                    'updated_at' => $at,
                ]);
            }
        }

        $payload = app(RawAvailabilityCalculator::class)->calculateForMany($monitorings, $start, now());

        self::assertSame(101 * 720, $payload->uptime->minutes);
        self::assertSame(0, $payload->downtime->minutes);
    }
}
