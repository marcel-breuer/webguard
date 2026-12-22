<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\MonitoringStatus;
use App\Models\Incident;
use App\Models\MonitoringResponse;
use App\Services\MonitoringHealthEvaluator;
use App\Services\MonitoringPerformanceService;
use App\Services\MonitoringStatsCache;
use App\Services\OperationsOverviewCache;
use App\Services\RegionalConsensusService;

class MonitoringResponseObserver
{
    /**
     * Handle the MonitoringResponse "created" event.
     */
    public function created(MonitoringResponse $monitoringResponse): void
    {
        $monitoring = $monitoringResponse->monitoring;
        resolve(MonitoringStatsCache::class)->flush($monitoring);
        $monitoringHealthEvaluator = resolve(MonitoringHealthEvaluator::class);
        $monitoringStatus = $monitoringHealthEvaluator->availabilityFor($monitoring, $monitoringResponse);
        $previousResponse = MonitoringResponse::query()
            ->where('monitoring_id', $monitoring->id)
            ->where('id', '!=', $monitoringResponse->id)
            ->when($monitoringResponse->location_code === null,
                static fn ($query) => $query->whereNull('location_code'),
                static fn ($query) => $query->where('location_code', $monitoringResponse->location_code))
            ->orderByRaw('COALESCE(observed_at, created_at) DESC')
            ->orderByDesc('id')
            ->first();
        $availabilityChanged = $previousResponse === null
            || $monitoringHealthEvaluator->availabilityFor($monitoring, $previousResponse) !== $monitoringStatus;
        $incidentChanged = false;

        resolve(MonitoringPerformanceService::class)->reconcile($monitoring, $monitoringResponse, $monitoringStatus);

        if (count($monitoring->preferredLocationCodes()) > 1 && $monitoringResponse->location_code !== null) {
            $incidentChanged = resolve(RegionalConsensusService::class)->reconcile($monitoring);
        } else {
            $threshold = max(1, (int) ($monitoring->failure_confirmation_threshold ?? 1));
            $responses = $monitoring->responseResults()->orderByRaw('COALESCE(observed_at, created_at) DESC')
                ->orderByDesc('id')
                ->take(max(2, $threshold))
                ->get();

            $latestResponse = $responses->first();

            if ($latestResponse && $monitoringHealthEvaluator->availabilityFor($monitoring, $latestResponse) === MonitoringStatus::DOWN) {
                if ($this->hasConfirmedFailure($monitoringResponse)) {
                    $incidentChanged = $this->openIncident($monitoringResponse);
                }
            } elseif ($latestResponse && $monitoringHealthEvaluator->availabilityFor($monitoring, $latestResponse) === MonitoringStatus::UP) {
                $incident = $monitoring->incidents()->whereNull('up_at')->first();
                if ($incident) {
                    $incident->update(['up_at' => now()]);
                    $incidentChanged = true;
                }
            }
        }

        if ($availabilityChanged || $incidentChanged) {
            resolve(OperationsOverviewCache::class)->flushForMonitoring($monitoring);
        }
    }

    private function hasConfirmedFailure(MonitoringResponse $monitoringResponse): bool
    {
        $monitoring = $monitoringResponse->monitoring;
        $threshold = max(1, (int) ($monitoring->failure_confirmation_threshold ?? 1));

        $responses = $monitoring->responseResults()->orderByRaw('COALESCE(observed_at, created_at) DESC')
            ->orderByDesc('id')
            ->take($threshold)
            ->get();

        return $responses->count() >= $threshold
            && $responses->every(fn (MonitoringResponse $monitoringResponse): bool => resolve(MonitoringHealthEvaluator::class)->availabilityFor($monitoring, $monitoringResponse) === MonitoringStatus::DOWN);
    }

    private function openIncident(MonitoringResponse $monitoringResponse): bool
    {
        $incident = Incident::query()->firstOrCreate(
            ['monitoring_id' => $monitoringResponse->monitoring_id, 'up_at' => null],
            ['down_at' => now()]
        );

        return $incident->wasRecentlyCreated;
    }
}
