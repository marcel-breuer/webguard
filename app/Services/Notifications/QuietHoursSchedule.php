<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use Carbon\CarbonInterface;
use DateTimeZone;

final readonly class QuietHoursSchedule
{
    public function __construct(
        public bool $enabled,
        public string $startsAt,
        public string $endsAt,
        public string $timezone
    ) {}

    public function isQuietAt(CarbonInterface $at): bool
    {
        if (! $this->enabled) {
            return false;
        }

        $local = $at->copy()->setTimezone(new DateTimeZone($this->timezone));
        $time = $local->format('H:i');

        return $this->startsAt < $this->endsAt
            ? $time >= $this->startsAt && $time < $this->endsAt
            : $time >= $this->startsAt || $time < $this->endsAt;
    }
}
