<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Http\Controllers\Controller;
use App\Models\MonitoringSavedView;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class MonitoringSavedViewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        return response()->json(['data' => MonitoringSavedView::query()->where('user_id', $user->id)->orderBy('name')->get(['id', 'name', 'filters'])]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:64', Rule::unique('monitoring_saved_views', 'name')->where('user_id', $user->id)],
            'filters' => ['required', 'array'],
            'filters.*' => ['nullable', 'string', 'max:255'],
        ]);
        abort_if(MonitoringSavedView::query()->where('user_id', $user->id)->count() >= 20, 422, 'You can save up to 20 views.');
        $view = MonitoringSavedView::query()->create(['user_id' => $user->id, ...$data]);
        return response()->json(['data' => $view->only(['id', 'name', 'filters'])], 201);
    }

    public function destroy(Request $request, MonitoringSavedView $monitoringSavedView): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($monitoringSavedView->user_id === $user->id, 404);
        abort_if($user->isDemo(), 403);
        $monitoringSavedView->delete();
        return response()->json(status: 204);
    }
}
