<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\MonitoringStatusPayload;
use App\Data\MonitoringSummaryPayload;
use App\Models\Monitoring;
use App\Support\MonitoringStatusMeta;

class MonitoringStatusPayloadService
{
    public function __construct(
        private readonly MonitoringStatusService $monitoringStatusService,
        private readonly RegionalConsensusService $regionalConsensusService
    ) {}

    public function getPayload(Monitoring $monitoring, bool $includeMonitoring = true): MonitoringStatusPayload
    {
        $consensus = count($monitoring->preferredLocationCodes()) > 1
            ? $this->regionalConsensusService->snapshot($monitoring, includeUnavailableEvidence: true)
            : null;
        $statusSince = $this->monitoringStatusService->getStatusSince($monitoring, $consensus);
        $statusNow = $this->monitoringStatusService->getStatusNow($monitoring, regionalConsensus: $consensus);
        $latestStatusCode = $monitoring->latestResponseResult?->http_status_code;
        $maintenanceActive = $monitoring->isUnderMaintenance();

        return new MonitoringStatusPayload(
            status: $statusNow['status'],
            since: $statusSince['since'] ?? null,
            checkedAt: $statusNow['checked_at'],
            next: $statusNow['next'],
            interval: $statusNow['interval'],
            statusCode: $latestStatusCode,
            statusChangedAt: $statusSince['since'] ?? null,
            statusIdentifier: MonitoringStatusMeta::statusIdentifier($latestStatusCode, $maintenanceActive),
            statusKey: MonitoringStatusMeta::statusKey($latestStatusCode, $maintenanceActive),
            regionalConsensus: $consensus ? $this->serializeConsensus($consensus) : null,
            monitoring: $includeMonitoring
                ? new MonitoringSummaryPayload(
                    name: $monitoring->name,
                    target: $monitoring->target,
                    type: $monitoring->type->value
                )
                : null
        );
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function serializeConsensus(array $snapshot): array
    {
        $snapshot['status'] = $snapshot['status']->value;

        return $snapshot;
    }
}
