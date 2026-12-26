<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MonitoringType;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use Illuminate\Support\Carbon;

final class MonitoringTypeResultService
{
    /** @return array<string, mixed> */
    public function for(Monitoring $monitoring): array
    {
        $locations = $monitoring->preferredLocationCodes();
        $type = $monitoring->type;
        $results = $this->latestResults($monitoring, $locations);

        return [
            'type' => $type->value,
            'dns_record_type' => $type === MonitoringType::DNS_RECORD ? $monitoring->dns_record_type : null,
            'expected_values' => $type === MonitoringType::DNS_RECORD ? array_values($monitoring->dns_expected_values ?? []) : [],
            'expected_http_statuses' => in_array($type, [MonitoringType::HTTP, MonitoringType::KEYWORD], true) ? ($monitoring->expected_http_statuses ?: '200-399') : null,
            'keyword' => $type === MonitoringType::KEYWORD ? $monitoring->keyword : null,
            'port' => $type === MonitoringType::PORT ? $monitoring->port : null,
            'heartbeat_interval_minutes' => $type === MonitoringType::HEARTBEAT ? $monitoring->heartbeat_interval_minutes : null,
            'heartbeat_grace_minutes' => $type === MonitoringType::HEARTBEAT ? $monitoring->heartbeat_grace_minutes : null,
            'heartbeat_last_signal_at' => $type === MonitoringType::HEARTBEAT ? $monitoring->heartbeat_last_ping_at?->toIso8601String() : null,
            'heartbeat_next_deadline_at' => $type === MonitoringType::HEARTBEAT && $monitoring->heartbeat_last_ping_at !== null && $monitoring->heartbeat_interval_minutes !== null
                ? $monitoring->heartbeat_last_ping_at->copy()->addMinutes($monitoring->heartbeat_interval_minutes + ($monitoring->heartbeat_grace_minutes ?? 0))->toIso8601String()
                : null,
            'domain_expires_at' => $type === MonitoringType::DOMAIN_EXPIRATION ? $monitoring->domainResult?->expires_at?->toIso8601String() : null,
            'domain_days_left' => $type === MonitoringType::DOMAIN_EXPIRATION ? $this->daysLeft($monitoring->domainResult?->expires_at) : null,
            'domain_registrar' => $type === MonitoringType::DOMAIN_EXPIRATION ? $monitoring->domainResult?->registrar : null,
            'domain_checked_at' => $type === MonitoringType::DOMAIN_EXPIRATION ? $monitoring->domainResult?->checked_at?->toIso8601String() : null,
            'ssl_days_left' => in_array($type, [MonitoringType::HTTP, MonitoringType::KEYWORD], true) ? $this->daysLeft($monitoring->sslResult?->expires_at) : null,
            'ssl_expiry_warning_days' => $monitoring->ssl_expiry_warning_days ?? 7,
            'locations' => collect($results)->map(static function (?MonitoringResponse $response, string $code) use ($type): array {
                $vitalValues = is_array($response?->vital_values) ? $response->vital_values : [];

                return [
                    'code' => $code,
                    'checked_at' => $response?->created_at?->toIso8601String(),
                    'status' => $response?->status?->value,
                    'http_status_code' => $response?->http_status_code,
                    'transport_succeeded' => in_array($type, [MonitoringType::HTTP, MonitoringType::KEYWORD], true) && is_bool($vitalValues['transport_succeeded'] ?? null)
                        ? $vitalValues['transport_succeeded']
                        : null,
                    'observed_values' => $type === MonitoringType::DNS_RECORD && is_array($vitalValues['observed_values'] ?? null)
                        ? array_values(array_filter($vitalValues['observed_values'], 'is_string'))
                        : null,
                    'keyword_matched' => $type === MonitoringType::KEYWORD && is_bool($vitalValues['keyword_matched'] ?? null)
                        ? $vitalValues['keyword_matched']
                        : null,
                    'connection_succeeded' => $type === MonitoringType::PORT && is_bool($vitalValues['connection_succeeded'] ?? null)
                        ? $vitalValues['connection_succeeded']
                        : null,
                ];
            })->values()->all(),
        ];
    }

    /**
     * Domain and heartbeat checks describe the monitoring itself, so they have no result per location.
     *
     * @param  array<int, string>  $locations
     * @return array<string, MonitoringResponse|null>
     */
    private function latestResults(Monitoring $monitoring, array $locations): array
    {
        if (in_array($monitoring->type, [MonitoringType::DOMAIN_EXPIRATION, MonitoringType::HEARTBEAT], true)) {
            return [];
        }

        $latest = $monitoring->latestResponseResult;
        if ($locations === []) {
            return $latest === null ? [] : [(string) $latest->location_code => $latest];
        }

        // Older results have no location; with a single location they can only belong to it.
        if (count($locations) === 1 && $latest !== null && in_array($latest->location_code, [null, $locations[0]], true)) {
            return [$locations[0] => $latest];
        }

        $results = [];
        foreach ($locations as $location) {
            $results[$location] = $monitoring->responseResults()
                ->where('location_code', $location)
                ->latest('created_at')
                ->orderByDesc('id')
                ->first();
        }

        return $results;
    }

    private function daysLeft(?Carbon $expiration): ?int
    {
        return $expiration === null ? null : (int) now()->startOfDay()->diffInDays($expiration->copy()->startOfDay(), false);
    }
}
