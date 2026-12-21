<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Notifications;

use App\Services\Notifications\FlappingTransitionDetector;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class FlappingTransitionDetectorTest extends TestCase
{
    public function test_it_detects_the_configured_number_of_transitions_within_the_window(): void
    {
        $detector = new FlappingTransitionDetector(4, 10);
        $now = CarbonImmutable::parse('2026-12-21 12:10:00 UTC');

        self::assertTrue($detector->isFlapping([
            $now->subMinutes(9), $now->subMinutes(6), $now->subMinutes(3), $now,
        ], $now));
    }

    public function test_it_ignores_transitions_outside_the_window(): void
    {
        $detector = new FlappingTransitionDetector(4, 10);
        $now = CarbonImmutable::parse('2026-12-21 12:10:00 UTC');

        self::assertFalse($detector->isFlapping([
            $now->subMinutes(11), $now->subMinutes(9), $now->subMinutes(6), $now,
        ], $now));
    }
}
