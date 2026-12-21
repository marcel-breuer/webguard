<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Http\Controllers\Controller;
use App\Models\MonitoringTag;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class MonitoringTagController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $teamId = $request->query('team_id');
        $query = MonitoringTag::query()->where('user_id', $user->id)->whereNull('team_id');
        if (is_string($teamId)) {
            abort_unless(Team::query()->whereKey($teamId)->whereHas('memberships', fn ($q) => $q->where('user_id', $user->id))->exists(), 404);
            $query = MonitoringTag::query()->where('team_id', $teamId);
        }
        return response()->json(['data' => $query->orderBy('name')->get(['id', 'name', 'color', 'team_id'])]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $validated = $request->validate([
            'team_id' => ['nullable', 'string', Rule::exists('teams', 'id')->where(fn ($q) => $q->whereHas('memberships', fn ($m) => $m->where('user_id', $user->id)->where('role', 'admin')))],
            'name' => ['required', 'string', 'max:64'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);
        $tag = MonitoringTag::query()->create(['user_id' => $validated['team_id'] ?? null ? null : $user->id, 'team_id' => $validated['team_id'] ?? null, 'name' => $validated['name'], 'color' => $validated['color'] ?? null]);
        return response()->json(['data' => $tag], 201);
    }

    public function update(Request $request, MonitoringTag $monitoringTag): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        abort_unless($monitoringTag->user_id === $user->id || ($monitoringTag->team_id !== null && Team::query()->whereKey($monitoringTag->team_id)->whereHas('memberships', fn ($q) => $q->where('user_id', $user->id)->where('role', 'admin'))->exists()), 403);
        $monitoringTag->update($request->validate(['name' => ['sometimes', 'required', 'string', 'max:64'], 'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/']]));
        return response()->json(['data' => $monitoringTag->refresh()]);
    }

    public function destroy(Request $request, MonitoringTag $monitoringTag): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        abort_unless($monitoringTag->user_id === $user->id || ($monitoringTag->team_id !== null && Team::query()->whereKey($monitoringTag->team_id)->whereHas('memberships', fn ($q) => $q->where('user_id', $user->id)->where('role', 'admin'))->exists()), 403);
        $monitoringTag->delete();
        return response()->json(status: 204);
    }
}
