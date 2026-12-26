<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

final class StorageTime
{
    public static function convert(mixed $value, ?string $timezone = null): ?CarbonInterface
    {
        if ($value === null) {
            return null;
        }

        return Date::parse($value, $timezone)->setTimezone(config('app.timezone'));
    }

    public static function convertRequired(mixed $value, ?string $timezone = null): CarbonInterface
    {
        return self::convert($value, $timezone) ?? throw new InvalidArgumentException('A storage time value is required.');
    }
}
