<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;

final class MonitoringObservationTimeService
{
    public const int CLOCK_SKEW_THRESHOLD_SECONDS = 5;

    public const int MAX_AGE_HOURS = 24;

    public function correct(?string $reportedAt, ?string $observedAt): ?CarbonImmutable
    {
        if ($reportedAt === null || $observedAt === null) {
            return null;
        }

        $receivedAt = CarbonImmutable::now();
        // Eloquent writes the Carbon's own wall-clock time, so normalize to the
        // application timezone to stay consistent with created_at.
        $timezone = config('app.timezone');
        $reported = CarbonImmutable::parse($reportedAt)->setTimezone($timezone);
        $observed = CarbonImmutable::parse($observedAt)->setTimezone($timezone);
        $skewSeconds = $receivedAt->getTimestamp() - $reported->getTimestamp();

        if (abs($skewSeconds) <= self::CLOCK_SKEW_THRESHOLD_SECONDS) {
            return $observed;
        }

        $corrected = $observed->addSeconds($skewSeconds);

        if ($corrected->greaterThan($receivedAt)) {
            return $receivedAt;
        }

        if ($corrected->lessThan($receivedAt->subHours(self::MAX_AGE_HOURS))) {
            return null;
        }

        return $corrected;
    }
}
