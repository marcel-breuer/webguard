import type { LayoutServerLoad } from "./$types";
import { resolveLocale } from "#lib/i18n/locales.ts";
import type { TranslationMessages } from "#lib/i18n/localize.ts";

interface TranslationResponse {
    data?: {
        messages?: TranslationMessages;
    };
}

export const load: LayoutServerLoad = async ({ cookies, fetch, request, route }) => {
    const locale = resolveLocale(route.id, cookies.get("webguard_locale"), request.headers.get("accept-language"));
    let messages: TranslationMessages = {};

    try {
        const response = await fetch(`/api/translations?locale=${locale}`, {
            headers: { Accept: "application/json" },
        });

        if (response.ok) {
            const payload = await response.json() as TranslationResponse;
            messages = payload.data?.messages ?? {};
        }
    } catch {
        // Keep the English source text as the safe fallback if Laravel is unavailable.
    }

    return {
        locale,
        messages,
        formatLocale: null,
    };
};
