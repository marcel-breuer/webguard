<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Monitoring;
use App\Models\User;
use App\Queries\MonitoringDataQuery;
use App\Support\MonitoringDateRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class McpMonitoringQueryService
{
    public function __construct(
        private readonly MonitoringDataQuery $monitoringDataQuery,
        private readonly MonitoringDashboardPayloadService $monitoringDashboardPayloadService,
    ) {}

    /**
     * @return array{monitorings: list<array{id: string, name: string, type: string, status: string}>, count: int, truncated: bool, next_cursor: string|null}
     */
    public function listAccessible(User $user, int $limit, ?string $cursor = null): array
    {
        $offset = $cursor === null ? 0 : (int) base64_decode($cursor, true);
        if ($offset < 0 || ($cursor !== null && base64_decode($cursor, true) === false)) {
            throw new \Mcp\Server\Exception\ToolCallException('The cursor is invalid.');
        }
        $monitorings = Monitoring::query()
            ->where(function (Builder $builder) use ($user): void {
                $builder->visibleTo($user)->orWhere('public_label_enabled', true);
            })
            ->select(['id', 'name', 'type', 'status'])
            ->orderBy('name')
            ->orderBy('id')
            ->offset($offset)
            ->limit($limit + 1)
            ->get()
            ->map(static fn (Monitoring $monitoring): array => [
                'id' => (string) $monitoring->getKey(),
                'name' => (string) $monitoring->name,
                'type' => $monitoring->type->value,
                'status' => $monitoring->status->value,
            ])
            ->values()
            ->all();

        $hasMore = count($monitorings) > $limit;
        $monitorings = array_slice($monitorings, 0, $limit);
        while ($monitorings !== [] && strlen(json_encode($monitorings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '') > 15_000) {
            array_pop($monitorings);
            $hasMore = true;
        }

        return [
            'monitorings' => $monitorings,
            'count' => count($monitorings),
            'truncated' => $hasMore,
            'next_cursor' => $hasMore ? base64_encode((string) ($offset + $limit)) : null,
        ];
    }

    /**
     * @return array{monitoring: array{id: string, name: string}, days: int, analytics: array<string, mixed>}
     */
    public function analytics(User $user, string $monitoringId, int $days): array
    {
        try {
            $monitoring = $this->monitoringDataQuery->findAccessible($user, $monitoringId);
        } catch (ModelNotFoundException) {
            abort(404, 'Monitoring not found or not accessible.');
        }

        $monitoringDateRange = MonitoringDateRange::pastDays($days);
        $monitoringDashboardPayload = $this->monitoringDashboardPayloadService->getPayload(
            $monitoring,
            $days,
            $monitoringDateRange->startDate,
            $monitoringDateRange->endDate
        );

        return [
            'monitoring' => [
                'id' => (string) $monitoring->getKey(),
                'name' => (string) $monitoring->name,
            ],
            'days' => $days,
            'analytics' => json_decode(json_encode($monitoringDashboardPayload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR),
        ];
    }
}
