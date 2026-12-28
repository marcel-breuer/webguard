<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Http\Request;

/**
 * Languages of public status pages and emails. A new language can start here before SupportedLanguage adds it to the interface.
 */
enum PublicLanguage: string
{
    case EN = 'en';
    case DE = 'de';
    case FR = 'fr';
    case ES = 'es';
    case IT = 'it';
    // Brazilian Portuguese; visitors from Portugal get it too.
    case PT = 'pt';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function fromRequest(Request $request): self
    {
        $cookieLocale = $request->cookie(SupportedLanguage::cookieName());

        return (is_string($cookieLocale) ? self::tryFrom($cookieLocale) : null)
            ?? self::tryFrom((string) $request->getPreferredLanguage(self::values()))
            ?? self::EN;
    }
}
