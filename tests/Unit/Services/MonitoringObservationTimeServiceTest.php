<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\MonitoringObservationTimeService;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class MonitoringObservationTimeServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_missing_timestamps_return_null(): void
    {
        Date::setTestNow('2026-12-22 12:00:00 UTC');
        $service = resolve(MonitoringObservationTimeService::class);

        self::assertNull($service->correct(null, '2026-12-22T11:59:59Z'));
        self::assertNull($service->correct('2026-12-22T12:00:00Z', null));
    }

    public function test_skew_up_to_five_seconds_is_ignored(): void
    {
        Date::setTestNow('2026-12-22 12:00:00 UTC');
        $result = resolve(MonitoringObservationTimeService::class)->correct('2026-12-22T11:59:55Z', '2026-12-22T11:58:00Z');

        self::assertSame('2026-12-22T11:58:00+00:00', $result?->utc()->toIso8601String());
    }

    public function test_skew_is_corrected_and_future_time_is_clamped(): void
    {
        Date::setTestNow('2026-12-22 12:00:00 UTC');
        $service = resolve(MonitoringObservationTimeService::class);

        self::assertSame('2026-12-22T11:59:00+00:00', $service->correct('2026-12-22T11:50:00Z', '2026-12-22T11:49:00Z')?->utc()->toIso8601String());
        self::assertSame('2026-12-22T12:00:00+00:00', $service->correct('2026-12-22T12:10:00Z', '2026-12-22T12:11:00Z')?->utc()->toIso8601String());
    }

    public function test_exactly_twenty_four_hours_is_kept_but_older_is_discarded(): void
    {
        Date::setTestNow('2026-12-22 12:00:00 UTC');
        $service = resolve(MonitoringObservationTimeService::class);

        // A 10 s skew leaves the dead zone, so the 24 h window applies.
        self::assertNotNull($service->correct('2026-12-22T11:59:50Z', '2026-12-21T11:59:50Z'));
        self::assertNull($service->correct('2026-12-22T11:59:50Z', '2026-12-21T11:59:49Z'));
    }
}
