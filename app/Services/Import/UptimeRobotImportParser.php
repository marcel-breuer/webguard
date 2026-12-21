<?php

declare(strict_types=1);

namespace App\Services\Import;

class UptimeRobotImportParser extends AbstractMonitoringImportParser
{
    protected function convert(array $row): ?array
    {
        $name = $this->string($row, 'friendly_name') ?? $this->string($row, 'name');
        $target = $this->string($row, 'url');
        $providerType = strtolower($this->string($row, 'type') ?? 'http');
        $type = match ($providerType) {
            'https', 'http(s)', 'http(s) keyword' => 'http',
            'http keyword', 'keyword' => 'keyword',
            'ping' => 'ping',
            'http' => 'http',
            default => null,
        };
        if ($name === null || $target === null || $type === null) {
            return null;
        }
        $interval = $this->intervalMinutes($row['interval'] ?? null) ?? 5;
        $monitoring = [
            'key' => $this->identity($row, 'uptimerobot', $name), 'name' => $name,
            'type' => $type === 'https' ? 'http' : $type, 'target' => $target,
            'status' => strtolower((string) ($row['status'] ?? 'up')) === 'paused' ? 'paused' : 'active',
            'preferred_location' => 'de-1', 'preferred_locations' => ['de-1'],
            'failure_confirmation_threshold' => 1, 'ssl_expiry_warning_days' => 14,
            'check_interval_minutes' => $interval, 'timeout' => 10,
        ];
        if ($type === 'keyword' || str_contains($providerType, 'keyword')) {
            $monitoring['type'] = 'keyword';
            $keyword = $this->string($row, 'keyword');
            if ($keyword === null) {
                return null;
            }
            $monitoring['keyword'] = $keyword;
        }

        return $monitoring;
    }

    protected function unsupportedReason(array $row): string
    {
        return 'Only HTTP, HTTPS, ping, and keyword monitors with the required fields are supported.';
    }
}
