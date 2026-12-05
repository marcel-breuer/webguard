<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\TeamRole;
use App\Models\EscalationPolicy;
use App\Models\EscalationPolicyStep;
use App\Models\Monitoring;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\Teams\OnCallScheduleResolver;
use DateTimeInterface;

final class EscalationTargetResolver
{
    public function __construct(private readonly OnCallScheduleResolver $onCallResolver) {}

    public function resolvePolicy(Monitoring $monitoring): ?EscalationPolicy
    {
        if ($monitoring->escalation_policy_id) {
            return EscalationPolicy::query()->with('steps')->where('team_id', $monitoring->team_id)->find($monitoring->escalation_policy_id);
        }

        if ($monitoring->team_id !== null) {
            return EscalationPolicy::query()->with('steps')
                ->where('team_id', $monitoring->team_id)
                ->find($monitoring->team?->default_escalation_policy_id);
        }

        foreach ($monitoring->groups as $group) {
            if ($group->escalation_policy_id === null || $group->user_id !== $monitoring->user_id) {
                continue;
            }

            $policy = EscalationPolicy::query()->with('steps')->find($group->escalation_policy_id);
            if ($policy && TeamMembership::query()->where('team_id', $policy->team_id)->where('user_id', $group->user_id)->exists()) {
                return $policy;
            }
        }

        return null;
    }

    /** @return array{users: list<User>, fallback: bool} */
    public function recipients(Monitoring $monitoring, EscalationPolicyStep $step, EscalationPolicy $policy, ?DateTimeInterface $at = null): array
    {
        $team = $monitoring->team_id !== null ? $monitoring->team : $policy->team;

        return $this->recipientsForTeam($team, $step, $at);
    }

    /** @return array{users: list<User>, fallback: bool} */
    public function recipientsForTeam(?Team $team, EscalationPolicyStep $step, ?DateTimeInterface $at = null): array
    {
        if ($step->target_type === 'on_call') {
            return $this->onCallRecipients($team, $step, $at);
        }

        return ['users' => match ($step->target_type) {
            'user' => $this->userRecipient($team, $step),
            'team_admins' => $team ? $this->teamAdmins($team) : [],
            'team_channel' => $team && $step->channel !== null ? array_values($team->users()->get()->all()) : [],
            default => [],
        }, 'fallback' => false];
    }

    /** @return list<User> */
    private function userRecipient(?Team $team, EscalationPolicyStep $step): array
    {
        $step->loadMissing('targetUser');

        return $step->targetUser && $team
            && TeamMembership::query()->where('team_id', $team->id)->where('user_id', $step->targetUser->id)->exists()
            ? [$step->targetUser]
            : [];
    }

    /** @return array{users: list<User>, fallback: bool} */
    private function onCallRecipients(?Team $team, EscalationPolicyStep $step, ?DateTimeInterface $at): array
    {
        if (! $team) {
            return ['users' => [], 'fallback' => false];
        }

        $schedule = $step->target_schedule_id
            ? $team->onCallSchedules()->whereKey($step->target_schedule_id)->with('layers.participants.user', 'overrides.user')->first()
            : null;
        $user = $schedule ? $this->onCallResolver->whoIsOnCall($schedule, $at) : null;

        return $user
            ? ['users' => [$user], 'fallback' => false]
            : ['users' => $this->teamAdmins($team), 'fallback' => true];
    }

    /** @return list<User> */
    private function teamAdmins(Team $team): array
    {
        return array_values(User::query()->whereIn('id', TeamMembership::query()
            ->where('team_id', $team->id)->where('role', TeamRole::ADMIN)->pluck('user_id'))->get()->all());
    }
}
