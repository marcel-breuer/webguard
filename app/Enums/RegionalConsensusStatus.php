<?php

declare(strict_types=1);

namespace App\Enums;

enum RegionalConsensusStatus: string
{
    case HEALTHY = 'healthy';
    case LOCALIZED = 'localized';
    case REGIONAL = 'regional';
    case GLOBAL = 'global';
    case UNKNOWN = 'unknown';

    /**
     * Overall availability derived from the consensus: a localized failure alone is not confirmed downtime.
     */
    public function monitoringStatus(): MonitoringStatus
    {
        return match ($this) {
            self::HEALTHY => MonitoringStatus::UP,
            self::REGIONAL, self::GLOBAL => MonitoringStatus::DOWN,
            self::LOCALIZED, self::UNKNOWN => MonitoringStatus::UNKNOWN,
        };
    }
}
