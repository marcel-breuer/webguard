<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use Carbon\CarbonInterface;

final readonly class FlappingTransitionDetector
{
    public function __construct(
        private int $transitionThreshold = 4,
        private int $windowMinutes = 10,
    ) {}

    /** @param list<CarbonInterface> $transitions */
    public function isFlapping(array $transitions, CarbonInterface $now): bool
    {
        $windowStart = $now->copy()->subMinutes($this->windowMinutes);
        $count = 0;

        foreach ($transitions as $transition) {
            if ($transition->greaterThanOrEqualTo($windowStart) && $transition->lessThanOrEqualTo($now)) {
                $count++;
            }
        }

        return $count >= $this->transitionThreshold;
    }
}
