<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MonitoringStatus;
use App\Enums\RegionalConsensusStatus;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

class RegionalConsensusService
{
    public function __construct(private readonly MonitoringHealthEvaluator $monitoringHealthEvaluator) {}

    /**
     * @return array{status: RegionalConsensusStatus, total_locations: int, reporting_locations: int, required_failures: int, affected_locations: list<string>, locations: list<array{code: string, status: string, checked_at: string|null, availability?: string}>}
     */
    public function snapshot(Monitoring $monitoring, bool $includeUnavailableEvidence = false): array
    {
        $locations = $monitoring->preferredLocationCodes();

        return $this->snapshotFromLatestResponses(
            $monitoring,
            $this->latestResponsesByLocation($monitoring, $locations),
            $includeUnavailableEvidence,
        );
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return Collection<string, array{status: RegionalConsensusStatus, total_locations: int, reporting_locations: int, required_failures: int, affected_locations: list<string>, locations: list<array{code: string, status: string, checked_at: string|null, availability?: string}>}>
     */
    public function snapshotsFor(Collection $monitorings): Collection
    {
        $located = $monitorings->filter(static fn (Monitoring $monitoring): bool => count($monitoring->preferredLocationCodes()) > 1);
        if ($located->isEmpty()) {
            return collect();
        }

        $monitoringIds = $located->pluck('id')->all();
        $locations = $located->flatMap(static fn (Monitoring $monitoring): array => $monitoring->preferredLocationCodes())->unique()->values()->all();
        $ranked = MonitoringResponse::query()
            ->whereIn('monitoring_id', $monitoringIds)
            ->whereIn('location_code', $locations)
            ->select(['id', 'monitoring_id', 'location_code', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY monitoring_id, location_code ORDER BY created_at DESC, id DESC) as response_rank');
        $latestByMonitoring = MonitoringResponse::query()
            ->fromSub($ranked, 'ranked_monitoring_responses')
            ->where('response_rank', 1)
            ->get(['id', 'monitoring_id', 'location_code', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at'])
            ->toBase()
            ->groupBy(static fn (MonitoringResponse $response): string => (string) $response->monitoring_id)
            ->map(static fn (Collection $responses): Collection => $responses->keyBy(static fn (MonitoringResponse $response): string => (string) $response->location_code));

        return $located->mapWithKeys(fn (Monitoring $monitoring): array => [
            (string) $monitoring->id => $this->snapshotFromLatestResponses(
                $monitoring,
                $latestByMonitoring->get((string) $monitoring->id, collect()),
            ),
        ]);
    }

    /**
     * Builds the snapshot from already loaded latest responses so batch readers avoid one query per monitoring.
     *
     * @param  Collection<string, MonitoringResponse>  $latestResponsesByLocation  latest response keyed by location code
     * @return array{status: RegionalConsensusStatus, total_locations: int, reporting_locations: int, required_failures: int, affected_locations: list<string>, locations: list<array{code: string, status: string, checked_at: string|null, availability?: string}>}
     */
    public function snapshotFromLatestResponses(Monitoring $monitoring, Collection $latestResponsesByLocation, bool $includeUnavailableEvidence = false): array
    {
        $locations = $monitoring->preferredLocationCodes();
        $requiredFailures = intdiv(count($locations), 2) + 1;
        $freshAfter = Date::now()->subMinutes(max(1, (int) config('monitoring.regional_consensus_freshness_minutes', 10)));

        // toBase(): Eloquent collections filter only() by model key instead of array key.
        $latestByLocation = $latestResponsesByLocation->toBase()->only($locations);
        $reportingByLocation = $latestByLocation
            ->filter(static fn (MonitoringResponse $monitoringResponse): bool => $monitoringResponse->created_at->gte($freshAfter));

        $affectedLocations = array_values($reportingByLocation
            ->filter(fn (MonitoringResponse $monitoringResponse): bool => $this->monitoringHealthEvaluator->availabilityFor($monitoring, $monitoringResponse) === MonitoringStatus::DOWN)
            ->keys()
            ->all());

        $regionalConsensusStatus = $this->classify(count($locations), count($affectedLocations), $reportingByLocation->count(), $requiredFailures);

        return [
            'status' => $regionalConsensusStatus,
            'total_locations' => count($locations),
            'reporting_locations' => $reportingByLocation->count(),
            'required_failures' => $requiredFailures,
            'affected_locations' => $affectedLocations,
            'locations' => array_values(collect($locations)->map(function (string $location) use ($freshAfter, $includeUnavailableEvidence, $latestByLocation, $reportingByLocation, $monitoring): array {
                $response = $includeUnavailableEvidence
                    ? $latestByLocation->get($location)
                    : $reportingByLocation->get($location);
                $isReporting = $response !== null && $response->created_at->gte($freshAfter);

                $locationSnapshot = [
                    'code' => $location,
                    'status' => $isReporting ? $this->monitoringHealthEvaluator->availabilityFor($monitoring, $response)->value : MonitoringStatus::UNKNOWN->value,
                    'checked_at' => $response?->created_at->toIso8601String(),
                ];

                if ($includeUnavailableEvidence) {
                    $locationSnapshot['availability'] = $isReporting ? 'reporting' : ($response ? 'stale' : 'missing');
                }

                return $locationSnapshot;
            })->all()),
        ];
    }

    public function reconcile(Monitoring $monitoring): bool
    {
        if (count($monitoring->preferredLocationCodes()) < 2) {
            return false;
        }

        $snapshot = $this->snapshot($monitoring, includeUnavailableEvidence: true);
        $openIncident = $monitoring->incidents()->whereNull('up_at')->first();
        $isIncident = in_array($snapshot['status'], [RegionalConsensusStatus::REGIONAL, RegionalConsensusStatus::GLOBAL], true);

        if ($isIncident) {
            if ($openIncident) {
                $attributes = [
                    'consensus_status' => $snapshot['status'],
                    'affected_locations' => $snapshot['affected_locations'],
                ];

                if (! $openIncident->fill($attributes)->isDirty()) {
                    return false;
                }

                $openIncident->save();

                return true;
            }

            Incident::query()->create([
                'monitoring_id' => $monitoring->id,
                'consensus_status' => $snapshot['status'],
                'affected_locations' => $snapshot['affected_locations'],
                'consensus_snapshot' => array_merge($snapshot, ['status' => $snapshot['status']->value]),
                'down_at' => now(),
            ]);

            return true;
        }

        if ($openIncident && in_array($snapshot['status'], [RegionalConsensusStatus::HEALTHY, RegionalConsensusStatus::LOCALIZED], true)) {
            $openIncident->update(['up_at' => now()]);

            return true;
        }

        return false;
    }

    private function classify(int $total, int $failed, int $reporting, int $requiredFailures): RegionalConsensusStatus
    {
        if ($total < 2) {
            return RegionalConsensusStatus::UNKNOWN;
        }

        if ($failed > 0 && $failed < $requiredFailures) {
            return RegionalConsensusStatus::LOCALIZED;
        }

        if ($reporting < $requiredFailures) {
            return RegionalConsensusStatus::UNKNOWN;
        }

        if ($failed === 0) {
            return RegionalConsensusStatus::HEALTHY;
        }

        return $failed === $total ? RegionalConsensusStatus::GLOBAL : RegionalConsensusStatus::REGIONAL;
    }

    /**
     * @param  list<string>  $locations
     * @return Collection<string, MonitoringResponse>
     */
    private function latestResponsesByLocation(Monitoring $monitoring, array $locations): Collection
    {
        return collect($locations)
            ->mapWithKeys(function (string $location) use ($monitoring): array {
                $response = $monitoring->responseResults()
                    ->select(['id', 'monitoring_id', 'location_code', 'status', 'http_status_code', 'server_health_metrics', 'vital_values', 'created_at'])
                    ->where('location_code', $location)
                    ->latest('created_at')
                    ->orderByDesc('id')
                    ->first();

                return $response ? [$location => $response] : [];
            });
    }
}
