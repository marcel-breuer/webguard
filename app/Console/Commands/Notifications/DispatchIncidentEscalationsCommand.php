<?php

declare(strict_types=1);

namespace App\Console\Commands\Notifications;

use App\Enums\NotificationType;
use App\Enums\TeamRole;
use App\Models\EscalationPolicy;
use App\Models\EscalationPolicyStep;
use App\Models\Incident;
use App\Models\IncidentTimelineEvent;
use App\Models\Monitoring;
use App\Models\MonitoringNotification;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\Teams\OnCallScheduleResolver;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Description('Dispatch due incident escalation policy steps.')]
#[Signature('notifications:dispatch-incident-escalations')]
class DispatchIncidentEscalationsCommand extends Command
{
    private bool $onCallFallbackUsed = false;

    public function __construct(
        private readonly OnCallScheduleResolver $onCallResolver,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        Incident::query()->whereNull('up_at')->whereNull('acknowledged_at')->select('id')->chunkById(100, function ($incidents): void {
            foreach ($incidents as $candidate) {
                $this->dispatchIncident((string) $candidate->id);
            }
        });

        return self::SUCCESS;
    }

    private function dispatchIncident(string $incidentId): void
    {
        $claimed = DB::transaction(function () use ($incidentId): ?array {
            $incident = Incident::query()->lockForUpdate()->with(['monitoring.groups', 'monitoring.team'])->find($incidentId);
            if (! $incident || $incident->up_at || $incident->acknowledged_at || $incident->monitoring->isUnderMaintenance()) {
                if ($incident && ! $incident->escalation_stopped_at) {
                    $incident->forceFill(['escalation_stopped_at' => now(), 'next_escalation_at' => null])->save();
                }

                return null;
            }

            $policy = $incident->escalation_policy_id !== null
                ? EscalationPolicy::query()->with('steps')->find($incident->escalation_policy_id)
                : $this->resolvePolicy($incident->monitoring);
            if (! $policy || $policy->steps->isEmpty()) {
                $incident->forceFill(['escalation_stopped_at' => now(), 'next_escalation_at' => null])->save();

                return null;
            }
            if ($incident->escalation_stopped_at) {
                return null;
            }

            $step = $policy->steps->firstWhere('position', $incident->escalation_step + 1);
            if (! $step) {
                return null;
            }
            $dueAt = $incident->next_escalation_at ?? $incident->down_at->copy()->addMinutes((int) $step->delay_minutes);
            if (now()->lt($dueAt)) {
                $incident->forceFill(['escalation_policy_id' => $policy->id, 'next_escalation_at' => $dueAt])->save();

                return null;
            }

            $repeatIteration = (int) $incident->escalation_iteration;
            $slot = DB::table('incident_escalations')->insertOrIgnore([
                'id' => (string) Str::ulid(), 'incident_id' => $incident->id,
                'escalation_policy_step_id' => $step->id, 'scheduled_for' => $dueAt,
                'repeat_iteration' => $repeatIteration,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($slot !== 1) {
                return null;
            }

            $nextStep = $this->nextStep($policy, $step);
            $willRepeat = $nextStep === null && $repeatIteration < $policy->repeat_count;
            $incident->forceFill([
                'escalation_policy_id' => $policy->id,
                'escalation_step' => $willRepeat ? 0 : $step->position,
                'escalation_iteration' => $willRepeat ? $repeatIteration + 1 : $repeatIteration,
                'next_escalation_at' => $nextStep
                    ? now()->addMinutes((int) $nextStep->delay_minutes)
                    : ($willRepeat ? now()->addMinutes((int) $policy->steps->first()->delay_minutes) : null),
            ])->save();

            $stepRecipients = $this->recipients($incident->monitoring, $step, $policy);
            $notification = MonitoringNotification::query()->create([
                'monitoring_id' => $incident->monitoring_id,
                'type' => NotificationType::STATUS_CHANGE,
                'message' => 'DOWN',
                'metadata' => [
                    'incident_id' => $incident->id,
                    'escalation_step' => $step->position,
                    'repeat_iteration' => $repeatIteration,
                    'escalation_target_user_ids' => array_map(static fn (User $user): string => $user->id, $stepRecipients),
                    'escalation_channel' => $step->target_type === 'team_channel' ? $step->channel : null,
                ],
                'read' => false,
                'sent' => false,
            ]);
            DB::table('incident_escalations')->where('incident_id', $incident->id)
                ->where('escalation_policy_step_id', $step->id)
                ->where('repeat_iteration', $repeatIteration)->update([
                    'monitoring_notification_id' => $notification->id,
                    'updated_at' => now(),
                ]);
            IncidentTimelineEvent::query()->create([
                'incident_id' => $incident->id,
                'title' => $this->onCallFallbackUsed ? 'Incident escalation fallback' : 'Incident escalation scheduled',
                'description' => $this->onCallFallbackUsed
                    ? sprintf('No on-call user was active; escalation step %d notified team admins.', $step->position)
                    : sprintf('Escalation step %d was scheduled for delivery.', $step->position),
                'occurred_at' => now(),
                'source_type' => 'system',
            ]);

            return ['notification_id' => $notification->id];
        });
    }

    private function nextStep(EscalationPolicy $policy, EscalationPolicyStep $step): ?EscalationPolicyStep
    {
        return $policy->steps->firstWhere('position', $step->position + 1);
    }

    private function resolvePolicy(Monitoring $monitoring): ?EscalationPolicy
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

    /** @return list<User> */
    private function recipients(Monitoring $monitoring, EscalationPolicyStep $step, EscalationPolicy $policy): array
    {
        $this->onCallFallbackUsed = false;
        $team = $monitoring->team_id !== null ? $monitoring->team : $policy->team;

        return match ($step->target_type) {
            'user' => $step->targetUser && TeamMembership::query()->where('team_id', $team?->id)->where('user_id', $step->targetUser->id)->exists() ? [$step->targetUser] : [],
            'team_admins' => $team ? array_values(User::query()->whereIn('id', TeamMembership::query()->where('team_id', $team->id)->where('role', TeamRole::ADMIN)->pluck('user_id'))->get()->all()) : [],
            'team_channel' => $team && $step->channel !== null ? array_values($team->users()->get()->all()) : [],
            'on_call' => $this->onCallRecipients($team, $step),
            default => [],
        };
    }

    /** @return list<User> */
    private function onCallRecipients(?\App\Models\Team $team, EscalationPolicyStep $step): array
    {
        if (! $team) {
            return [];
        }
        $schedule = $step->target_schedule_id
            ? $team->onCallSchedules()->whereKey($step->target_schedule_id)->with('layers.participants.user', 'overrides.user')->first()
            : null;
        $user = $schedule ? $this->onCallResolver->whoIsOnCall($schedule) : null;

        $this->onCallFallbackUsed = $user === null;

        return $user ? [$user] : array_values(User::query()->whereIn('id', TeamMembership::query()
            ->where('team_id', $team->id)->where('role', TeamRole::ADMIN)->pluck('user_id'))->get()->all());
    }
}
