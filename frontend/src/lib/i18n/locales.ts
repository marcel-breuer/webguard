export interface LocaleOption {
    value: string;
    label: string;
    shortLabel: string;
}

/** Languages of the management interface. Keep in sync with App\Enums\SupportedLanguage. */
export const interfaceLocales: LocaleOption[] = [
    { value: "en", label: "English", shortLabel: "EN" },
    { value: "de", label: "Deutsch", shortLabel: "DE" },
    { value: "fr", label: "Français", shortLabel: "FR" },
    { value: "es", label: "Español", shortLabel: "ES" },
];

/** Languages of public status pages and emails. Keep in sync with App\Enums\PublicLanguage. */
export const publicLocales: LocaleOption[] = [
    ...interfaceLocales,
    { value: "it", label: "Italiano", shortLabel: "IT" },
    { value: "pt", label: "Português (Brasil)", shortLabel: "PT" },
];

/** Resolves the visitor language for a route: cookie first, then browser preference, then English. */
export function resolveLocale(
    routeId: string | null | undefined,
    cookieLocale: string | undefined,
    acceptLanguage: string | null,
): string {
    const available = (routeId?.startsWith("/status/") ? publicLocales : interfaceLocales).map(({ value }) => value);
    const preferences = (acceptLanguage ?? "").split(",").map((entry) => entry.trim().split(/[-;]/)[0].toLowerCase());

    return [cookieLocale, ...preferences].find((locale) => locale !== undefined && available.includes(locale)) ?? "en";
}
