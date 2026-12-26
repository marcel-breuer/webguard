<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Support\HttpStatusCodeRanges;

final class MonitoringHealthEvaluator
{
    /** Every monitoring attribute read below; cached results are keyed by them. */
    public const EVALUATED_ATTRIBUTES = [
        'id', 'type', 'expected_http_statuses', 'dns_expected_values', 'server_health_cpu_threshold_percent',
        'server_health_ram_threshold_percent', 'server_health_storage_threshold_percent', 'server_health_load_threshold_per_cpu',
    ];

    public function availabilityFor(Monitoring $monitoring, MonitoringResponse $monitoringResponse): MonitoringStatus
    {
        return $this->availabilityFromValues(
            $monitoring,
            $monitoringResponse->status,
            $monitoringResponse->http_status_code,
            $monitoringResponse->server_health_metrics,
            $monitoringResponse->vital_values,
        );
    }

    /**
     * @param  array<string, mixed>|null  $serverHealthMetrics
     * @param  array<string, mixed>|null  $vitalValues
     */
    public function memoKey(
        Monitoring $monitoring,
        ?MonitoringStatus $monitoringStatus,
        ?int $httpStatusCode,
        ?array $serverHealthMetrics,
        ?array $vitalValues,
    ): string {
        return serialize(match ($monitoring->type) {
            MonitoringType::HTTP, MonitoringType::KEYWORD => [
                $monitoring->type->value,
                $monitoringStatus?->value,
                $httpStatusCode,
                ($vitalValues['transport_succeeded'] ?? null) === false,
                $monitoring->type === MonitoringType::KEYWORD && is_bool($vitalValues['keyword_matched'] ?? null)
                    ? $vitalValues['keyword_matched']
                    : null,
            ],
            MonitoringType::PING, MonitoringType::PORT => [
                $monitoring->type->value,
                $monitoringStatus?->value,
                is_bool($vitalValues['connection_succeeded'] ?? null) ? $vitalValues['connection_succeeded'] : null,
            ],
            MonitoringType::DNS_RECORD => [
                $monitoring->type->value,
                $monitoringStatus?->value,
                is_array($vitalValues['observed_values'] ?? null)
                    ? array_map(static fn (mixed $value): string => mb_strtolower(mb_trim((string) $value)), $vitalValues['observed_values'])
                    : null,
            ],
            MonitoringType::HEARTBEAT => [
                $monitoring->type->value,
                $monitoringStatus?->value,
                ($vitalValues['heartbeat_received'] ?? null) === true,
                ($vitalValues['heartbeat_overdue'] ?? null) === true,
            ],
            MonitoringType::SERVER_HEALTH => [
                $monitoring->type->value,
                $monitoringStatus?->value,
                $serverHealthMetrics,
            ],
            default => [$monitoring->type->value, $monitoringStatus?->value],
        });
    }

    /**
     * @param  array<string, mixed>|null  $serverHealthMetrics
     * @param  array<string, mixed>|null  $vitalValues
     */
    public function availabilityFromValues(
        Monitoring $monitoring,
        ?MonitoringStatus $monitoringStatus,
        ?int $httpStatusCode,
        ?array $serverHealthMetrics,
        ?array $vitalValues,
    ): MonitoringStatus {
        $vitalValues ??= [];

        return match ($monitoring->type) {
            MonitoringType::HTTP => $this->httpAvailability($monitoring, $monitoringStatus, $httpStatusCode, $vitalValues),
            MonitoringType::KEYWORD => $this->keywordAvailability($monitoring, $monitoringStatus, $httpStatusCode, $vitalValues),
            MonitoringType::PING, MonitoringType::PORT => $this->connectionAvailability($monitoringStatus, $vitalValues),
            MonitoringType::DNS_RECORD => $this->dnsAvailability($monitoring, $monitoringStatus, $vitalValues),
            MonitoringType::HEARTBEAT => $this->heartbeatAvailability($monitoringStatus, $vitalValues),
            MonitoringType::SERVER_HEALTH => $this->serverHealthAvailability($monitoring, $monitoringStatus, $serverHealthMetrics),
            default => $monitoringStatus ?? MonitoringStatus::UNKNOWN,
        };
    }

    /** @param array<string, mixed> $vitalValues */
    private function httpAvailability(Monitoring $monitoring, ?MonitoringStatus $monitoringStatus, ?int $httpStatusCode, array $vitalValues): MonitoringStatus
    {
        if (($vitalValues['transport_succeeded'] ?? null) === false) {
            return MonitoringStatus::DOWN;
        }

        if ($httpStatusCode !== null) {
            return HttpStatusCodeRanges::contains($monitoring->expected_http_statuses ?? HttpStatusCodeRanges::DEFAULT, $httpStatusCode)
                ? MonitoringStatus::UP
                : MonitoringStatus::DOWN;
        }

        return $monitoringStatus ?? MonitoringStatus::UNKNOWN;
    }

    /** @param array<string, mixed> $vitalValues */
    private function keywordAvailability(Monitoring $monitoring, ?MonitoringStatus $monitoringStatus, ?int $httpStatusCode, array $vitalValues): MonitoringStatus
    {
        if (is_bool($vitalValues['keyword_matched'] ?? null)) {
            return $vitalValues['keyword_matched']
                ? $this->httpAvailability($monitoring, $monitoringStatus, $httpStatusCode, $vitalValues)
                : MonitoringStatus::DOWN;
        }

        if ($monitoringStatus === MonitoringStatus::DOWN) {
            return MonitoringStatus::DOWN;
        }

        return $this->httpAvailability($monitoring, $monitoringStatus, $httpStatusCode, $vitalValues);
    }

    /** @param array<string, mixed> $vitalValues */
    private function connectionAvailability(?MonitoringStatus $monitoringStatus, array $vitalValues): MonitoringStatus
    {
        if (is_bool($vitalValues['connection_succeeded'] ?? null)) {
            return $vitalValues['connection_succeeded'] ? MonitoringStatus::UP : MonitoringStatus::DOWN;
        }

        return $monitoringStatus ?? MonitoringStatus::UNKNOWN;
    }

    /** @param array<string, mixed> $vitalValues */
    private function dnsAvailability(Monitoring $monitoring, ?MonitoringStatus $monitoringStatus, array $vitalValues): MonitoringStatus
    {
        $observedValues = $vitalValues['observed_values'] ?? null;

        if (! is_array($observedValues)) {
            return $monitoringStatus ?? MonitoringStatus::UNKNOWN;
        }

        $expectedValues = $monitoring->dns_expected_values ?? [];
        $normalizedObservedValues = array_map(static fn (mixed $value): string => mb_strtolower(mb_trim((string) $value)), $observedValues);

        foreach ($expectedValues as $expectedValue) {
            if (! in_array(mb_strtolower(mb_trim((string) $expectedValue)), $normalizedObservedValues, true)) {
                return MonitoringStatus::DOWN;
            }
        }

        return MonitoringStatus::UP;
    }

    /** @param array<string, mixed> $vitalValues */
    private function heartbeatAvailability(?MonitoringStatus $monitoringStatus, array $vitalValues): MonitoringStatus
    {
        if (($vitalValues['heartbeat_received'] ?? null) === true) {
            return MonitoringStatus::UP;
        }

        if (($vitalValues['heartbeat_overdue'] ?? null) === true) {
            return MonitoringStatus::DOWN;
        }

        return $monitoringStatus ?? MonitoringStatus::UNKNOWN;
    }

    /** @param array<string, mixed>|null $serverHealthMetrics */
    private function serverHealthAvailability(Monitoring $monitoring, ?MonitoringStatus $monitoringStatus, ?array $serverHealthMetrics): MonitoringStatus
    {
        if (! is_array($serverHealthMetrics) || $serverHealthMetrics === []) {
            return $monitoringStatus ?? MonitoringStatus::UNKNOWN;
        }

        foreach ([
            'cpu_usage_percent' => $monitoring->server_health_cpu_threshold_percent,
            'ram_usage_percent' => $monitoring->server_health_ram_threshold_percent,
            'storage_usage_percent' => $monitoring->server_health_storage_threshold_percent,
        ] as $metric => $threshold) {
            if (isset($serverHealthMetrics[$metric]) && is_numeric($serverHealthMetrics[$metric]) && (float) $serverHealthMetrics[$metric] >= (float) ($threshold ?? 90)) {
                return MonitoringStatus::DOWN;
            }
        }

        $serviceChecks = $serverHealthMetrics['service_checks'] ?? [];

        if (is_array($serviceChecks) && collect($serviceChecks)->contains(
            static fn (mixed $serviceCheck): bool => is_array($serviceCheck) && ($serviceCheck['success'] ?? true) === false,
        )) {
            return MonitoringStatus::DOWN;
        }

        $logicalCpuCount = $serverHealthMetrics['logical_cpu_count'] ?? null;
        $loadAverage = $serverHealthMetrics['load_average_1m'] ?? null;
        $loadThreshold = $monitoring->server_health_load_threshold_per_cpu;

        if (is_numeric($logicalCpuCount) && (int) $logicalCpuCount > 0 && is_numeric($loadAverage) && $loadThreshold !== null
            && ((float) $loadAverage / (int) $logicalCpuCount) >= $loadThreshold) {
            return MonitoringStatus::DOWN;
        }

        return MonitoringStatus::UP;
    }
}
