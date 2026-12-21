<?php

declare(strict_types=1);

namespace App\Services\Import;

class BetterStackImportParser extends AbstractMonitoringImportParser
{
    protected function convert(array $row): ?array
    {
        $name = $this->string($row, 'name');
        $providerType = strtolower($this->string($row, 'monitor_type') ?? $this->string($row, 'type') ?? 'status');
        if ($name === null) {
            return null;
        }
        $base = [
            'key' => $this->identity($row, 'betterstack', $name), 'name' => $name,
            'status' => filter_var($row['paused'] ?? false, FILTER_VALIDATE_BOOL) ? 'paused' : 'active',
            'preferred_location' => 'de-1', 'preferred_locations' => ['de-1'],
            'failure_confirmation_threshold' => 1, 'ssl_expiry_warning_days' => 14,
        ];
        if ($providerType === 'heartbeat') {
            $interval = $this->intervalMinutes($row['heartbeat_interval'] ?? null);
            if ($interval === null) {
                return null;
            }

            return [...$base, 'type' => 'heartbeat', 'heartbeat_interval_minutes' => $interval, 'heartbeat_grace_minutes' => 5];
        }
        $target = $this->string($row, 'url') ?? $this->string($row, 'url_or_ip');
        if (! in_array($providerType, ['status', 'website', 'http'], true) || $target === null) {
            return null;
        }

        return [...$base, 'type' => 'http', 'target' => $target, 'check_interval_minutes' => $this->intervalMinutes($row['check_frequency'] ?? null) ?? 5, 'timeout' => 10];
    }

    protected function unsupportedReason(array $row): string
    {
        return 'Only HTTP status monitors with a URL and heartbeats with an interval are supported.';
    }
}
