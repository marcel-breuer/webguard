import { error } from "@sveltejs/kit";
import { publicLocales } from "#lib/i18n/locales.ts";
import type { RequestHandler } from "./$types";

/** Stores the visitor language. Laravel sets this cookie as HttpOnly on sign-in, so browser scripts cannot replace it. */
export const POST: RequestHandler = async ({ cookies, request, url }) => {
    const payload = await request.json().catch(() => null) as { locale?: unknown } | null;
    const locale = publicLocales.find(({ value }) => value === payload?.locale)?.value;

    if (!locale) error(422, "Unsupported language.");

    cookies.set("webguard_locale", locale, {
        maxAge: 60 * 60 * 24 * 365,
        path: "/",
        sameSite: "lax",
        secure: url.protocol === "https:",
    });

    return new Response(null, { status: 204 });
};
