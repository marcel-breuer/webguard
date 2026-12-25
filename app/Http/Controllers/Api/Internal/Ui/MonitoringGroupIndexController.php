<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Enums\MonitoringLifecycleStatus;
use App\Enums\MonitoringStatus;
use App\Http\Controllers\Api\Mobile\MobileMonitoringGroupController;
use App\Models\MonitoringGroup;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Adds health counts to the group list for the web UI. The mobile and external contracts stay unchanged.
 */
class MonitoringGroupIndexController extends MobileMonitoringGroupController
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $jsonResponse = parent::index($request);

        /** @var array{data: list<array<string, mixed>>} $payload */
        $payload = $jsonResponse->getData(true);

        $activeWithStatus = static fn (?MonitoringStatus $monitoringStatus): Closure => static fn (Builder $builder): Builder => $builder
            ->where('monitorings.user_id', $user->id)
            ->whereNull('monitorings.team_id')
            ->where('monitorings.status', MonitoringLifecycleStatus::ACTIVE)
            ->when($monitoringStatus !== null, fn (Builder $builder) => $builder->whereHas(
                'latestResponseResult',
                fn (Builder $builder) => $builder->where('status', $monitoringStatus),
            ));

        $groups = MonitoringGroup::query()
            ->whereKey(array_column($payload['data'], 'id'))
            ->withCount([
                'monitorings as active_count' => $activeWithStatus(null),
                'monitorings as up_count' => $activeWithStatus(MonitoringStatus::UP),
                'monitorings as down_count' => $activeWithStatus(MonitoringStatus::DOWN),
            ])
            ->get()
            ->keyBy('id');

        $payload['data'] = array_map(static function (array $item) use ($groups): array {
            $group = $groups->get($item['id']);
            $active = (int) $group?->getAttribute('active_count');
            $up = (int) $group?->getAttribute('up_count');
            $down = (int) $group?->getAttribute('down_count');

            return [...$item, 'health' => ['active' => $active, 'up' => $up, 'down' => $down, 'unknown' => $active - $up - $down]];
        }, $payload['data']);

        return response()->json($payload);
    }
}
