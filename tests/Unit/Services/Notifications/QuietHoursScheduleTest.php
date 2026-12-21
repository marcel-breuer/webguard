<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Notifications;

use App\Services\Notifications\QuietHoursSchedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class QuietHoursScheduleTest extends TestCase
{
    public function test_it_detects_quiet_hours_in_the_users_timezone_across_midnight(): void
    {
        $schedule = new QuietHoursSchedule(true, '22:00', '07:00', 'Europe/Berlin');

        self::assertTrue($schedule->isQuietAt(CarbonImmutable::parse('2026-12-21 23:30:00 UTC')));
        self::assertTrue($schedule->isQuietAt(CarbonImmutable::parse('2026-12-21 05:30:00 UTC')));
        self::assertFalse($schedule->isQuietAt(CarbonImmutable::parse('2026-12-21 12:00:00 UTC')));
    }

    public function test_it_handles_a_schedule_that_does_not_cross_midnight(): void
    {
        $schedule = new QuietHoursSchedule(true, '09:00', '17:00', 'UTC');

        self::assertTrue($schedule->isQuietAt(CarbonImmutable::parse('2026-12-21 12:00:00 UTC')));
        self::assertFalse($schedule->isQuietAt(CarbonImmutable::parse('2026-12-21 17:00:00 UTC')));
    }

    public function test_disabled_schedule_never_defers(): void
    {
        $schedule = new QuietHoursSchedule(false, '22:00', '07:00', 'Europe/Berlin');

        self::assertFalse($schedule->isQuietAt(CarbonImmutable::parse('2026-12-21 23:30:00 UTC')));
    }
}
