<?php

declare(strict_types=1);

namespace App\Services\Teams;

use App\Models\OnCallLayer;
use App\Models\OnCallLayerParticipant;
use App\Models\OnCallOverride;
use App\Models\OnCallSchedule;
use App\Models\TeamMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;

final class OnCallScheduleResolver
{
    public function whoIsOnCall(OnCallSchedule $schedule, ?DateTimeInterface $at = null): ?User
    {
        $time = CarbonImmutable::instance($at ?? now())->setTimezone($schedule->timezone);
        $schedule->unsetRelation('overrides')->loadMissing('layers.participants.user', 'overrides.user');
        $memberIds = $this->teamMemberIds($schedule);

        return $this->resolveLoaded($schedule, $time, $memberIds);
    }

    /** @return array<int, array{user: User, starts_at: CarbonImmutable, ends_at: CarbonImmutable}> */
    public function nextShifts(OnCallSchedule $schedule, ?DateTimeInterface $from = null, int $limit = 14): array
    {
        $start = CarbonImmutable::instance($from ?? now())->setTimezone($schedule->timezone);
        $schedule->loadMissing('layers.participants.user', 'overrides.user');
        $memberIds = $this->teamMemberIds($schedule);
        $boundaries = [$start->utc()->toIso8601String() => $start];

        $maxRotationDays = $schedule->layers->max(fn (OnCallLayer $layer): int => match ($layer->rotation_type) {
            'daily' => 1,
            'weekly' => 7,
            'custom' => max(1, (int) $layer->rotation_days),
        }) ?? 1;
        $maxParticipants = max(1, (int) $schedule->layers->max(fn (OnCallLayer $layer): int => $layer->participants->count()));
        $horizonDays = min(3650, max(14, $limit * $maxRotationDays * $maxParticipants));

        for ($date = $start->startOfDay(); $date->lte($start->addDays($horizonDays)); $date = $date->addDay()) {
            $midnight = $date->startOfDay();
            if ($midnight->gt($start)) {
                $boundaries[$midnight->utc()->toIso8601String()] = $midnight;
            }

            foreach ($schedule->layers as $layer) {
                foreach (array_filter([$layer->handoff_time, $layer->starts_at, $layer->ends_at]) as $time) {
                    $boundary = CarbonImmutable::parse($date->format('Y-m-d') . ' ' . $time, $schedule->timezone);
                    if ($boundary->gt($start)) {
                        $boundaries[$boundary->utc()->toIso8601String()] = $boundary;
                    }
                }
            }
        }

        foreach ($schedule->overrides->where('ends_at', '>', $start->utc()) as $override) {
            foreach ([$override->starts_at, $override->ends_at] as $boundary) {
                $local = $boundary->setTimezone($schedule->timezone);
                if ($local->gt($start)) {
                    $boundaries[$local->utc()->toIso8601String()] = $local;
                }
            }
        }

        $times = collect($boundaries)->sortBy(fn (CarbonImmutable $time) => $time->getTimestamp())->values();
        $currentUser = $this->resolveLoaded($schedule, $start, $memberIds);
        $shiftStart = $start;
        $shifts = [];

        for ($index = 1; $index < $times->count(); $index++) {
            /** @var CarbonImmutable $boundary */
            $boundary = $times->get($index);
            $nextUser = $this->resolveLoaded($schedule, $boundary, $memberIds);

            if ($currentUser?->id !== $nextUser?->id) {
                if ($currentUser) {
                    $shifts[] = ['user' => $currentUser, 'starts_at' => $shiftStart, 'ends_at' => $boundary];
                    if (count($shifts) >= $limit) {
                        return $shifts;
                    }
                }

                $currentUser = $nextUser;
                $shiftStart = $boundary;
            }
        }

        if ($currentUser && count($shifts) < $limit) {
            /** @var CarbonImmutable $horizon */
            $horizon = $times->last();
            $shifts[] = ['user' => $currentUser, 'starts_at' => $shiftStart, 'ends_at' => $horizon];
        }

        return $shifts;
    }

    /** @return array<int, array{starts_at: CarbonImmutable, ends_at: CarbonImmutable}> */
    public function coverageGaps(OnCallSchedule $schedule, ?DateTimeInterface $from = null, int $days = 14): array
    {
        $start = CarbonImmutable::instance($from ?? now())->setTimezone($schedule->timezone);
        $days = min(90, max(1, $days));
        $schedule->loadMissing('layers.participants.user', 'overrides.user');
        $memberIds = $this->teamMemberIds($schedule);
        $boundaries = [$start->utc()->toIso8601String() => $start];

        for ($date = $start->startOfDay(); $date->lte($start->addDays($days)); $date = $date->addDay()) {
            $midnight = $date->startOfDay();
            if ($midnight->gt($start)) {
                $boundaries[$midnight->utc()->toIso8601String()] = $midnight;
            }

            foreach ($schedule->layers as $layer) {
                foreach (array_filter([$layer->handoff_time, $layer->starts_at, $layer->ends_at]) as $time) {
                    $boundary = CarbonImmutable::parse($date->format('Y-m-d') . ' ' . $time, $schedule->timezone);
                    if ($boundary->gt($start)) {
                        $boundaries[$boundary->utc()->toIso8601String()] = $boundary;
                    }
                }
            }
        }

        foreach ($schedule->overrides->where('ends_at', '>', $start->utc()) as $override) {
            foreach ([$override->starts_at, $override->ends_at] as $boundary) {
                $local = $boundary->setTimezone($schedule->timezone);
                if ($local->gt($start)) {
                    $boundaries[$local->utc()->toIso8601String()] = $local;
                }
            }
        }

        $times = collect($boundaries)->sortBy(fn (CarbonImmutable $time) => $time->getTimestamp())->values();
        $gaps = [];
        $gapStart = null;

        for ($index = 0; $index < $times->count() - 1; $index++) {
            /** @var CarbonImmutable $boundary */
            $boundary = $times->get($index);
            if ($this->resolveLoaded($schedule, $boundary, $memberIds) === null) {
                $gapStart ??= $boundary;

                continue;
            }

            if ($gapStart !== null) {
                $gaps[] = ['starts_at' => $gapStart, 'ends_at' => $boundary];
                $gapStart = null;
            }
        }

        if ($gapStart !== null) {
            /** @var CarbonImmutable $horizon */
            $horizon = $times->last();
            $gaps[] = ['starts_at' => $gapStart, 'ends_at' => $horizon];
        }

        return $gaps;
    }

    /** @return array<int, string> */
    private function teamMemberIds(OnCallSchedule $schedule): array
    {
        return TeamMembership::query()->where('team_id', $schedule->team_id)->pluck('user_id')->all();
    }

    /** @param array<int, string> $memberIds */
    private function resolveLoaded(OnCallSchedule $schedule, CarbonImmutable $time, array $memberIds): ?User
    {
        if ($memberIds === []) {
            return null;
        }

        $override = $schedule->overrides->first(fn (OnCallOverride $override): bool => in_array($override->user_id, $memberIds, true)
            && $override->starts_at->lte($time->utc())
            && $override->ends_at->gt($time->utc()));

        if ($override?->user) {
            return $override->user;
        }

        foreach ($schedule->layers as $layer) {
            if (! $this->isAvailableAt($layer, $time)) {
                continue;
            }

            $participants = $layer->participants->filter(fn (OnCallLayerParticipant $participant): bool => in_array($participant->user_id, $memberIds, true)
                && $participant->user !== null)->values();

            if ($participants->isEmpty()) {
                continue;
            }

            $periodDays = match ($layer->rotation_type) {
                'daily' => 1,
                'weekly' => 7,
                'custom' => max(1, (int) $layer->rotation_days),
            };
            $periodStart = $time->setTimeFromTimeString($layer->handoff_time);
            if ($time->lt($periodStart)) {
                $periodStart = $periodStart->subDay();
            }

            $startDate = CarbonImmutable::parse($layer->start_date->format('Y-m-d'), $schedule->timezone);
            $daysElapsed = (int) $startDate->diffInDays($periodStart->startOfDay(), false);
            if ($daysElapsed < 0) {
                continue;
            }

            $rotationIndex = (int) floor($daysElapsed / $periodDays) % $participants->count();

            return $participants->get($rotationIndex)?->user;
        }

        return null;
    }

    private function isAvailableAt(OnCallLayer $layer, CarbonImmutable $time): bool
    {
        $weekdays = $layer->weekdays;
        if (! $layer->starts_at || ! $layer->ends_at) {
            return ! is_array($weekdays) || $weekdays === [] || in_array($time->dayOfWeekIso, $weekdays, true);
        }

        $localTime = $time->format('H:i:s');
        $active = false;
        $rotationDay = $time->dayOfWeekIso;
        if ($layer->starts_at < $layer->ends_at) {
            $active = $localTime >= $layer->starts_at && $localTime < $layer->ends_at;
        } else {
            $active = $localTime >= $layer->starts_at || $localTime < $layer->ends_at;
            if ($localTime < $layer->ends_at) {
                $rotationDay = $time->subDay()->dayOfWeekIso;
            }
        }

        return $active && (! is_array($weekdays) || $weekdays === [] || in_array($rotationDay, $weekdays, true));
    }
}
