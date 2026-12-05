<?php

declare(strict_types=1);

namespace App\Services\Teams;

use App\Models\Team;
use App\Models\User;

final class OnCallDashboardSummary
{
    public function __construct(private readonly OnCallScheduleResolver $resolver) {}

    /** @return array{on_call_now: list<array<string, string>>, my_next_shift: array<string, string>|null} */
    public function for(User $user): array
    {
        $teams = Team::query()->visibleTo($user)->with([
            'onCallSchedules.layers.participants.user',
            'onCallSchedules.overrides.user',
        ])->orderBy('name')->get();
        $now = now();
        $onCallNow = [];
        $nextShift = null;
        $nextShiftStartsAt = null;

        foreach ($teams as $team) {
            foreach ($team->onCallSchedules as $schedule) {
                $current = $this->resolver->whoIsOnCall($schedule, $now);
                if ($current !== null) {
                    $onCallNow[] = [
                        'team_id' => $team->id,
                        'team_name' => $team->name,
                        'schedule_id' => $schedule->id,
                        'schedule_name' => $schedule->name,
                        'user_id' => $current->id,
                        'user_name' => $current->name,
                    ];
                }

                foreach ($this->resolver->nextShifts($schedule, $now, 50) as $shift) {
                    if ($shift['user']->id !== $user->id || $shift['starts_at']->lte($now)) {
                        continue;
                    }

                    if ($nextShiftStartsAt === null || $shift['starts_at']->lt($nextShiftStartsAt)) {
                        $nextShift = [
                            'team_id' => $team->id,
                            'team_name' => $team->name,
                            'schedule_id' => $schedule->id,
                            'schedule_name' => $schedule->name,
                            'starts_at' => $shift['starts_at']->utc()->toIso8601String(),
                            'ends_at' => $shift['ends_at']->utc()->toIso8601String(),
                        ];
                        $nextShiftStartsAt = $shift['starts_at'];
                    }
                }
            }
        }

        return ['on_call_now' => $onCallNow, 'my_next_shift' => $nextShift];
    }
}
