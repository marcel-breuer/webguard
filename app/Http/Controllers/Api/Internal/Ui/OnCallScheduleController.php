<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Http\Controllers\Controller;
use App\Models\OnCallLayer;
use App\Models\OnCallLayerParticipant;
use App\Models\OnCallOverride;
use App\Models\OnCallSchedule;
use App\Models\Team;
use App\Models\User;
use App\Services\Teams\OnCallScheduleResolver;
use App\Services\Teams\TeamMembershipService;
use App\Support\StorageTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

final class OnCallScheduleController extends Controller
{
    public function index(Request $request, Team $team, TeamMembershipService $memberships, OnCallScheduleResolver $resolver): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships->assertMember($team, $user);

        return response()->json(['data' => $team->onCallSchedules()->with('layers.participants.user')->get()->map(fn (OnCallSchedule $schedule): array => $this->payload($schedule, $user, $resolver))]);
    }

    public function store(Request $request, Team $team, TeamMembershipService $memberships, OnCallScheduleResolver $resolver): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $memberships->assertAdmin($team, $user);
        $data = $this->validated($request, $team);

        $schedule = DB::transaction(function () use ($team, $data): OnCallSchedule {
            $schedule = $team->onCallSchedules()->create([
                'name' => $data['name'],
                'timezone' => $data['timezone'],
            ]);
            $this->syncLayers($schedule, $data['layers']);

            return $schedule;
        });

        return response()->json(['data' => $this->payload($schedule->load('layers.participants.user'), $user, $resolver)], 201);
    }

    public function show(Request $request, Team $team, OnCallSchedule $schedule, TeamMembershipService $memberships, OnCallScheduleResolver $resolver): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships->assertMember($team, $user);
        abort_unless($schedule->team_id === $team->id, 404);

        return response()->json(['data' => $this->payload($schedule->load('layers.participants.user'), $user, $resolver)]);
    }

    public function update(Request $request, Team $team, OnCallSchedule $schedule, TeamMembershipService $memberships, OnCallScheduleResolver $resolver): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $memberships->assertAdmin($team, $user);
        abort_unless($schedule->team_id === $team->id, 404);
        $data = $this->validated($request, $team);

        DB::transaction(function () use ($schedule, $data): void {
            $schedule->update(['name' => $data['name'], 'timezone' => $data['timezone'], 'needs_review' => false]);
            $schedule->layers()->delete();
            $this->syncLayers($schedule, $data['layers']);
        });

        return response()->json(['data' => $this->payload($schedule->refresh()->load('layers.participants.user'), $user, $resolver)]);
    }

    public function destroy(Request $request, Team $team, OnCallSchedule $schedule, TeamMembershipService $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $memberships->assertAdmin($team, $user);
        abort_unless($schedule->team_id === $team->id, 404);
        $schedule->delete();

        return response()->json(status: 204);
    }

    public function current(Request $request, Team $team, OnCallSchedule $schedule, TeamMembershipService $memberships, OnCallScheduleResolver $resolver): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships->assertMember($team, $user);
        abort_unless($schedule->team_id === $team->id, 404);
        $onCall = $resolver->whoIsOnCall($schedule);

        return response()->json(['data' => ['schedule_id' => $schedule->id, 'user' => $onCall ? ['id' => $onCall->id, 'name' => $onCall->name] : null]]);
    }

    public function shifts(Request $request, Team $team, OnCallSchedule $schedule, TeamMembershipService $memberships, OnCallScheduleResolver $resolver): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships->assertMember($team, $user);
        abort_unless($schedule->team_id === $team->id, 404);
        $data = $request->validate(['count' => ['sometimes', 'integer', 'between:1,50']]);

        return response()->json(['data' => $this->shiftPayload($resolver->nextShifts($schedule, limit: $data['count'] ?? 14))]);
    }

    public function myShifts(Request $request, Team $team, TeamMembershipService $memberships, OnCallScheduleResolver $resolver): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships->assertMember($team, $user);
        $data = $request->validate(['count' => ['sometimes', 'integer', 'between:1,50']]);
        $limit = $data['count'] ?? 14;
        $shifts = $team->onCallSchedules()->with('layers.participants.user')->get()->flatMap(fn (OnCallSchedule $schedule): array => $resolver->nextShifts($schedule, limit: 50))
            ->filter(fn (array $shift): bool => $shift['user']->id === $user->id)
            ->sortBy(fn (array $shift): int => $shift['starts_at']->getTimestamp())
            ->take($limit)
            ->values();

        return response()->json(['data' => $this->shiftPayload($shifts->all())]);
    }

    public function calendarLink(Request $request, Team $team, TeamMembershipService $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships->assertMember($team, $user);

        return response()->json(['data' => ['url' => URL::temporarySignedRoute('on-call.calendar', now()->addMonths(6), ['team' => $team->id, 'user' => $user->id])]]);
    }

    public function storeOverride(Request $request, Team $team, OnCallSchedule $schedule, TeamMembershipService $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $memberships->assertAdmin($team, $user);
        abort_unless($schedule->team_id === $team->id, 404);
        $data = $request->validate([
            'user_id' => ['required', 'string', Rule::exists('team_memberships', 'user_id')->where('team_id', $team->id)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);
        $data['starts_at'] = StorageTime::convert($data['starts_at']);
        $data['ends_at'] = StorageTime::convert($data['ends_at']);
        $override = $schedule->overrides()->create($data);

        return response()->json(['data' => ['id' => $override->id, 'user_id' => $override->user_id, 'starts_at' => $override->starts_at->toIso8601String(), 'ends_at' => $override->ends_at->toIso8601String()]], 201);
    }

    public function destroyOverride(Request $request, Team $team, OnCallSchedule $schedule, OnCallOverride $override, TeamMembershipService $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $memberships->assertAdmin($team, $user);
        abort_unless($schedule->team_id === $team->id && $override->on_call_schedule_id === $schedule->id, 404);
        $override->delete();

        return response()->json(status: 204);
    }

    /** @param array<int, array<string, mixed>> $data */
    private function syncLayers(OnCallSchedule $schedule, array $data): void
    {
        foreach ($data as $position => $layerData) {
            $layer = $schedule->layers()->create([
                'name' => $layerData['name'],
                'position' => $position,
                'rotation_type' => $layerData['rotation_type'],
                'rotation_days' => $layerData['rotation_type'] === 'custom' ? $layerData['rotation_days'] : null,
                'handoff_time' => $layerData['handoff_time'],
                'start_date' => $layerData['start_date'],
                'weekdays' => $layerData['weekdays'] ?? null,
                'starts_at' => $layerData['starts_at'] ?? null,
                'ends_at' => $layerData['ends_at'] ?? null,
            ]);

            foreach ($layerData['participants'] as $participantPosition => $userId) {
                $layer->participants()->create(['user_id' => $userId, 'position' => $participantPosition]);
            }
        }
    }

    /** @return array{name: string, timezone: string, layers: array<int, array<string, mixed>>} */
    private function validated(Request $request, Team $team): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone'],
            'layers' => ['required', 'array', 'min:1'],
            'layers.*.name' => ['required', 'string', 'max:120'],
            'layers.*.rotation_type' => ['required', Rule::in(['daily', 'weekly', 'custom'])],
            'layers.*.rotation_days' => ['required_if:layers.*.rotation_type,custom', 'nullable', 'integer', 'min:1', 'max:365'],
            'layers.*.handoff_time' => ['required', 'date_format:H:i'],
            'layers.*.start_date' => ['required', 'date_format:Y-m-d'],
            'layers.*.weekdays' => ['nullable', 'array'],
            'layers.*.weekdays.*' => ['integer', 'between:1,7'],
            'layers.*.starts_at' => ['nullable', 'date_format:H:i'],
            'layers.*.ends_at' => ['nullable', 'date_format:H:i', 'required_with:layers.*.starts_at'],
            'layers.*.participants' => ['required', 'array', 'min:1'],
            'layers.*.participants.*' => ['required', 'string', 'distinct', Rule::exists('team_memberships', 'user_id')->where('team_id', $team->id)],
        ]);

        $layers = [];
        foreach ($data['layers'] as $layer) {
            $layers[] = [
                'name' => $layer['name'],
                'rotation_type' => $layer['rotation_type'],
                'rotation_days' => $layer['rotation_days'] ?? null,
                'handoff_time' => $layer['handoff_time'],
                'start_date' => $layer['start_date'],
                'weekdays' => $layer['weekdays'] ?? null,
                'starts_at' => $layer['starts_at'] ?? null,
                'ends_at' => $layer['ends_at'] ?? null,
                'participants' => $layer['participants'],
            ];
        }

        return [
            'name' => (string) $data['name'],
            'timezone' => (string) $data['timezone'],
            'layers' => $layers,
        ];
    }

    /** @return array<string, mixed> */
    private function payload(OnCallSchedule $schedule, User $user, OnCallScheduleResolver $resolver): array
    {
        $schedule->loadMissing('team', 'layers.participants.user');
        $canManage = $schedule->team?->isAdmin($user) ?? false;
        $coverageGaps = $canManage ? $resolver->coverageGaps($schedule) : [];

        return [
            'id' => $schedule->id,
            'name' => $schedule->name,
            'timezone' => $schedule->timezone,
            'needs_review' => $schedule->needs_review,
            'can_manage' => $canManage,
            'coverage_warning' => $canManage && ($schedule->needs_review || $coverageGaps !== []),
            'coverage_gaps' => array_map(fn (array $gap): array => [
                'starts_at' => $gap['starts_at']->toIso8601String(),
                'ends_at' => $gap['ends_at']->toIso8601String(),
            ], $coverageGaps),
            'layers' => $schedule->layers->map(fn (OnCallLayer $layer): array => [
                'id' => $layer->id,
                'name' => $layer->name,
                'position' => $layer->position,
                'rotation_type' => $layer->rotation_type,
                'rotation_days' => $layer->rotation_days,
                'handoff_time' => mb_substr($layer->handoff_time, 0, 5),
                'start_date' => $layer->start_date->format('Y-m-d'),
                'weekdays' => $layer->weekdays,
                'starts_at' => $layer->starts_at ? mb_substr($layer->starts_at, 0, 5) : null,
                'ends_at' => $layer->ends_at ? mb_substr($layer->ends_at, 0, 5) : null,
                'participants' => array_values(array_filter(array_map(
                    fn ($participant): ?array => $this->participantPayload($participant),
                    $layer->participants->all(),
                ), fn (?array $participant): bool => $participant !== null)),
            ])->values(),
        ];
    }

    /** @return array{id: string, name: string}|null */
    private function participantPayload(OnCallLayerParticipant $participant): ?array
    {
        $user = $participant->user;
        if ($user === null) {
            return null;
        }

        return ['id' => $user->id, 'name' => $user->name];
    }

    /** @param array<int, array{user: User, starts_at: \Carbon\CarbonImmutable, ends_at: \Carbon\CarbonImmutable}> $shifts
     * @return array<int, array{user_id: string, user_name: string, starts_at: string, ends_at: string}>
     */
    private function shiftPayload(array $shifts): array
    {
        return array_map(fn (array $shift): array => [
            'user_id' => $shift['user']->id,
            'user_name' => $shift['user']->name,
            'starts_at' => $shift['starts_at']->toIso8601String(),
            'ends_at' => $shift['ends_at']->toIso8601String(),
        ], $shifts);
    }
}
