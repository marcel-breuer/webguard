<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Enums\MonitoringLifecycleStatus;
use App\Http\Controllers\Controller;
use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;
use LogicException;

final class MonitoringBulkActionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $data = $request->validate([
            'monitoring_ids' => ['required', 'array', 'min:1', 'max:100'],
            'monitoring_ids.*' => ['required', 'string', 'ulid'],
            'action' => ['required', Rule::in(['pause', 'resume', 'set_tags', 'move_to_group', 'schedule_maintenance', 'delete'])],
            'tag_ids' => ['required_if:action,set_tags', 'array', 'max:20'],
            'tag_ids.*' => ['string', 'ulid'],
            'group_id' => ['required_if:action,move_to_group', 'nullable', 'string', 'ulid'],
            'maintenance_from' => ['required_if:action,schedule_maintenance', 'date'],
            'maintenance_until' => ['required_if:action,schedule_maintenance', 'date', 'after:maintenance_from'],
        ]);
        $results = [];
        foreach (array_unique($data['monitoring_ids']) as $id) {
            try {
                $monitoring = Monitoring::query()->withoutGlobalScopes()->find($id);
                if (! $monitoring instanceof Monitoring || ! $monitoring->isManageableBy($user)) {
                    throw new LogicException('Not manageable');
                }
                DB::transaction(function () use ($data, $monitoring, $user): void {
                    match ($data['action']) {
                        'pause' => $monitoring->update(['status' => MonitoringLifecycleStatus::PAUSED]),
                        'resume' => $monitoring->update(['status' => MonitoringLifecycleStatus::ACTIVE]),
                        'set_tags' => $this->setTags($monitoring, $user, $data['tag_ids'] ?? []),
                        'move_to_group' => $this->moveToGroup($monitoring, $user, $data['group_id']),
                        'schedule_maintenance' => $monitoring->update([
                            // Date columns are written without an offset, so convert to the application time zone first.
                            'maintenance_from' => Date::parse($data['maintenance_from'])->setTimezone(config('app.timezone')),
                            'maintenance_until' => Date::parse($data['maintenance_until'])->setTimezone(config('app.timezone')),
                        ]),
                        'delete' => $monitoring->delete(),
                        default => throw new LogicException('Unsupported action'),
                    };
                });
                $results[] = ['id' => $id, 'success' => true];
            } catch (Throwable $exception) {
                $results[] = ['id' => $id, 'success' => false, 'message' => $exception->getMessage() === 'Not manageable' ? 'Not authorized' : 'Action failed'];
            }
        }
        return response()->json(['data' => $results]);
    }

    private function moveToGroup(Monitoring $monitoring, User $user, string $groupId): void
    {
        abort_unless($monitoring->isPrivateOwned(), 422);
        $group = MonitoringGroup::query()->whereKey($groupId)->where('user_id', $user->id)->firstOrFail();
        $monitoring->groups()->syncWithoutDetaching([$group->id]);
    }

    /** @param list<string> $tagIds */
    private function setTags(Monitoring $monitoring, User $user, array $tagIds): void
    {
        $allowed = $monitoring->team_id === null
            ? $monitoring->tags()->getModel()->newQuery()->where('user_id', $user->id)->whereNull('team_id')
            : $monitoring->tags()->getModel()->newQuery()->where('team_id', $monitoring->team_id);
        abort_unless($allowed->whereIn('id', $tagIds)->count() === count(array_unique($tagIds)), 422);
        $monitoring->tags()->sync($tagIds);
    }
}
