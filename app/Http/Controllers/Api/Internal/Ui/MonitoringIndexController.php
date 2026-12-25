<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Enums\MonitoringLifecycleStatus;
use App\Enums\MonitoringStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\InternalUi\MonitoringIndexRequest;
use App\Http\Resources\InternalUi\MonitoringResource;
use App\Models\User;
use App\Queries\MonitoringOverviewQuery;
use App\Services\MonitoringHeatmapService;
use App\Services\MonitoringOverviewService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MonitoringIndexController extends Controller
{
    public function __invoke(
        MonitoringIndexRequest $monitoringIndexRequest,
        MonitoringOverviewQuery $monitoringOverviewQuery,
        MonitoringOverviewService $monitoringOverviewService,
        MonitoringHeatmapService $monitoringHeatmapService,
    ): AnonymousResourceCollection {
        /** @var User $user */
        $user = $monitoringIndexRequest->user();
        $health = $monitoringOverviewService->health($user);
        $quickViewStatuses = match ($monitoringIndexRequest->quickView()) {
            'attention' => [MonitoringStatus::DOWN->value, MonitoringStatus::UNKNOWN->value],
            'paused' => [MonitoringLifecycleStatus::PAUSED->value],
            'maintenance' => ['maintenance'],
            default => [],
        };

        $lengthAwarePaginator = $monitoringOverviewQuery->paginateVisibleFor(
            $health['monitorings'],
            $health['statuses'],
            $monitoringIndexRequest->page(),
            $monitoringIndexRequest->perPage(),
            $monitoringIndexRequest->search(),
            $monitoringIndexRequest->lifecycleStatus(),
            $monitoringIndexRequest->tagIds(),
            $quickViewStatuses,
            $monitoringIndexRequest->types(),
            $monitoringIndexRequest->groupId(),
            $monitoringIndexRequest->sort(),
        );

        /** @var array<string, array<int, array{date: \Carbon\Carbon, uptime: int, downtime: int, unknown: int}>> $heatmaps */
        $heatmaps = $monitoringHeatmapService->getHeatmapsForMonitorings(
            $health['monitorings'],
            now()->subHours(23)->startOfHour(),
            now()->endOfHour(),
        );
        $timelineStart = now()->subHours(23)->startOfHour();
        $timeline = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $timeline[$hour] = [
                'date' => $timelineStart->copy()->addHours($hour)->toIso8601String(),
                'uptime' => 0,
                'downtime' => 0,
                'unknown' => 0,
            ];
        }
        foreach (array_values($heatmaps) as $heatmap) {
            foreach ($timeline as $hour => &$timelinePoint) {
                $point = $heatmap[$hour] ?? [];
                $timelinePoint['uptime'] += (int) data_get($point, 'uptime', 0);
                $timelinePoint['downtime'] += (int) data_get($point, 'downtime', 0);
                $timelinePoint['unknown'] += (int) data_get($point, 'unknown', 0);
            }
            unset($timelinePoint);
        }

        return MonitoringResource::collection($lengthAwarePaginator)->additional([
            'meta' => [
                'as_of' => now()->toIso8601String(),
                'counts' => [
                    'all' => $health['summary']['total'],
                    'attention' => $health['summary']['down'] + $health['summary']['unknown'],
                    'paused' => $health['summary']['paused'],
                    'maintenance' => $health['summary']['maintenance'],
                ],
                'timeline' => array_values($timeline),
                'groups' => $health['monitorings']
                    ->flatMap(static fn ($monitoring) => $monitoring->groups)
                    ->unique('id')
                    ->map(static fn ($group): array => ['id' => (string) $group->id, 'name' => $group->name])
                    ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                    ->values(),
            ],
        ]);
    }
}
