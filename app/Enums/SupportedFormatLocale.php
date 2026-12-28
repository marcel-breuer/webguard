<?php

declare(strict_types=1);

namespace App\Enums;

enum SupportedFormatLocale: string
{
    case DE_DE = 'de-DE';
    case EN_GB = 'en-GB';
    case EN_US = 'en-US';
    case FR_FR = 'fr-FR';
    case ES_ES = 'es-ES';
    case IT_IT = 'it-IT';
    case PT_BR = 'pt-BR';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
