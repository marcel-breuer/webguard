<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Enums\NotificationChannel;
use App\Http\Controllers\Controller;
use App\Models\EscalationPolicy;
use App\Models\EscalationPolicyStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Notifications\EscalationTargetResolver;
use App\Services\Teams\TeamMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EscalationPolicyController extends Controller
{
    public function index(Request $request, Team $team, TeamMembershipService $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships->assertMember($team, $user);

        return response()->json(['data' => $team->escalationPolicies()->with('steps.targetUser:id,name', 'steps.targetSchedule:id,name')->get()->map(fn (EscalationPolicy $policy): array => $this->payload($policy))]);
    }

    public function store(Request $request, Team $team, TeamMembershipService $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $memberships->assertAdmin($team, $user);
        $data = $this->validated($request, $team);

        $policy = DB::transaction(function () use ($team, $data): EscalationPolicy {
            $policy = $team->escalationPolicies()->create(['name' => $data['name'], 'repeat_count' => $data['repeat_count']]);
            $this->syncSteps($policy, $data['steps']);

            return $policy;
        });

        return response()->json(['data' => $this->payload($policy->load('steps.targetUser:id,name', 'steps.targetSchedule:id,name'))], 201);
    }

    public function show(Request $request, Team $team, EscalationPolicy $policy, TeamMembershipService $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships->assertMember($team, $user);
        abort_unless($policy->team_id === $team->id, 404);

        return response()->json(['data' => $this->payload($policy->load('steps.targetUser:id,name', 'steps.targetSchedule:id,name'))]);
    }

    public function update(Request $request, Team $team, EscalationPolicy $policy, TeamMembershipService $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $memberships->assertAdmin($team, $user);
        abort_unless($policy->team_id === $team->id, 404);
        $this->assertHasNoEscalationHistory($policy);
        $data = $this->validated($request, $team);

        DB::transaction(function () use ($policy, $data): void {
            $policy->update(['name' => $data['name'], 'repeat_count' => $data['repeat_count']]);
            $policy->steps()->delete();
            $this->syncSteps($policy, $data['steps']);
        });

        return response()->json(['data' => $this->payload($policy->refresh()->load('steps.targetUser:id,name', 'steps.targetSchedule:id,name'))]);
    }

    public function destroy(Request $request, Team $team, EscalationPolicy $policy, TeamMembershipService $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $memberships->assertAdmin($team, $user);
        abort_unless($policy->team_id === $team->id, 404);
        $this->assertHasNoEscalationHistory($policy);
        $policy->delete();

        return response()->json(status: 204);
    }

    public function preview(Request $request, Team $team, EscalationPolicy $policy, TeamMembershipService $memberships, EscalationTargetResolver $targets): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships->assertMember($team, $user);
        abort_unless($policy->team_id === $team->id, 404);
        $minute = $request->validate(['minute' => ['required', 'integer', 'between:0,10080']])['minute'];
        $policy->loadMissing('steps.targetUser:id,name', 'steps.targetSchedule:id,name');

        $pages = [];
        $offset = 0;
        $now = now();
        for ($iteration = 0; $iteration <= $policy->repeat_count; $iteration++) {
            foreach ($policy->steps as $step) {
                $offset += (int) $step->delay_minutes;
                if ($offset > $minute) {
                    break 2;
                }

                $resolved = $targets->recipientsForTeam($team, $step, $now->copy()->addMinutes($offset));
                $pages[] = [
                    'minute' => $offset,
                    'step' => $step->position,
                    'target_type' => $step->target_type,
                    'channel' => $step->channel,
                    'users' => array_map(static fn (User $recipient): array => ['id' => $recipient->id, 'name' => $recipient->name], $resolved['users']),
                    'fallback' => $resolved['fallback'],
                ];
            }
        }

        return response()->json(['data' => ['minute' => $minute, 'pages' => $pages]]);
    }

    /** @param array<int, array<string, mixed>> $steps */
    private function syncSteps(EscalationPolicy $policy, array $steps): void
    {
        foreach ($steps as $position => $step) {
            $policy->steps()->create([
                'position' => $position + 1,
                'delay_minutes' => $step['delay_minutes'],
                'target_type' => $step['target_type'],
                'target_user_id' => $step['target_user_id'] ?? null,
                'target_schedule_id' => $step['target_schedule_id'] ?? null,
                'channel' => $step['channel'] ?? null,
            ]);
        }
    }

    /** @return array{name: string, repeat_count: int, steps: array<int, array<string, mixed>>} */
    private function validated(Request $request, Team $team): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'repeat_count' => ['required', 'integer', 'between:0,100'],
            'steps' => ['required', 'array', 'min:1', 'max:20'],
            'steps.*.delay_minutes' => ['required', 'integer', 'between:0,10080'],
            'steps.*.target_type' => ['required', Rule::in(['on_call', 'user', 'team_admins', 'team_channel'])],
            'steps.*.target_user_id' => ['nullable', 'string', Rule::exists('team_memberships', 'user_id')->where('team_id', $team->id)],
            'steps.*.target_schedule_id' => ['nullable', 'string', Rule::exists('on_call_schedules', 'id')->where('team_id', $team->id)],
            'steps.*.channel' => ['nullable', 'string', Rule::in(NotificationChannel::values())],
        ]);

        $errors = [];
        foreach ($data['steps'] as $index => $step) {
            if ($step['target_type'] === 'user' && blank($step['target_user_id'] ?? null)) {
                $errors["steps.{$index}.target_user_id"] = __('validation.required', ['attribute' => 'target user']);
            }
            if ($step['target_type'] === 'on_call' && blank($step['target_schedule_id'] ?? null)) {
                $errors["steps.{$index}.target_schedule_id"] = __('validation.required', ['attribute' => 'on-call schedule']);
            }
            if ($step['target_type'] === 'team_channel' && blank($step['channel'] ?? null)) {
                $errors["steps.{$index}.channel"] = __('validation.required', ['attribute' => 'channel']);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $steps = [];
        foreach ($data['steps'] as $step) {
            $steps[] = [
                'delay_minutes' => $step['delay_minutes'],
                'target_type' => $step['target_type'],
                'target_user_id' => $step['target_user_id'] ?? null,
                'target_schedule_id' => $step['target_schedule_id'] ?? null,
                'channel' => $step['channel'] ?? null,
            ];
        }

        return [
            'name' => (string) $data['name'],
            'repeat_count' => (int) $data['repeat_count'],
            'steps' => $steps,
        ];
    }

    private function assertHasNoEscalationHistory(EscalationPolicy $policy): void
    {
        $hasHistory = DB::table('incident_escalations')
            ->whereIn('escalation_policy_step_id', $policy->steps()->select('id'))
            ->exists();

        if ($hasHistory) {
            throw ValidationException::withMessages([
                'policy' => ['This policy has escalation history. Create a new policy to preserve the existing record.'],
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function payload(EscalationPolicy $policy): array
    {
        return [
            'id' => $policy->id,
            'name' => $policy->name,
            'repeat_count' => $policy->repeat_count,
            'steps' => $policy->steps->map(fn (EscalationPolicyStep $step): array => [
                'id' => $step->id,
                'position' => $step->position,
                'delay_minutes' => $step->delay_minutes,
                'target_type' => $step->target_type,
                'target_user' => $step->targetUser === null ? null : ['id' => $step->targetUser->id, 'name' => $step->targetUser->name],
                'target_schedule' => $step->targetSchedule === null ? null : ['id' => $step->targetSchedule->id, 'name' => $step->targetSchedule->name],
                'channel' => $step->channel,
            ])->values(),
        ];
    }
}
