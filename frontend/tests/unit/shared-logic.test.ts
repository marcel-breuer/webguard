import { afterEach, describe, expect, it } from "bun:test";
import { availabilityState } from "../../src/lib/availability.ts";
import { fromLocalInput, toLocalInput } from "../../src/lib/date-time.ts";
import {
    formatDateTimeForLocale,
    formatMonthYearForLocale,
    formatNumberForLocale,
    formatPercentageForLocale,
    resolveFormatLocale,
} from "../../src/lib/i18n/formatters.ts";
import { resolveLocale } from "../../src/lib/i18n/locales.ts";
import { localized, translate } from "../../src/lib/i18n/localize.ts";
import { POST as storeLocale } from "../../src/routes/locale/+server.ts";
import { monitoringTypeName } from "../../src/lib/monitoring-type.ts";

describe("availabilityState", () => {
    it("returns no-data when there is no uptime or downtime", () => {
        expect(availabilityState({ uptime: 0, downtime: 0 })).toBe("no-data");
    });

    it("returns up when downtime is zero", () => {
        expect(availabilityState({ uptime: 1, downtime: 0 })).toBe("up");
    });

    it("treats equal uptime and downtime as degraded", () => {
        expect(availabilityState({ uptime: 1, downtime: 1 })).toBe("degraded");
    });

    it("treats any downtime above uptime as down", () => {
        expect(availabilityState({ uptime: 1, downtime: 1.01 })).toBe("down");
    });

    it("treats positive downtime below uptime as degraded", () => {
        expect(availabilityState({ uptime: 1.01, downtime: 1 })).toBe("degraded");
    });
});

describe("monitoringTypeName", () => {
    it.each([
        ["http", "HTTP"],
        ["ping", "Ping"],
        ["keyword", "Keyword"],
        ["port", "Port"],
        ["heartbeat", "Heartbeat"],
        ["server_health", "Server health"],
        ["domain_expiration", "Domain expiration"],
        ["dns_record", "DNS record"],
    ])("names %s", (type, name) => {
        expect(monitoringTypeName(type)).toBe(name);
    });

    it.each([null, undefined, "unknown"])("uses the fallback for %s", (type) => {
        expect(monitoringTypeName(type)).toBe("Monitoring");
    });
});

describe("resolveLocale", () => {
    it.each([
        ["/status/[id]", undefined, "fr-CA,fr;q=0.9,en;q=0.8", "fr"],
        ["/status/[id]", "es", "de-DE", "es"],
        ["/status/[id]/subscribers/unsubscribe/[token]", undefined, "nl,es;q=0.5", "es"],
        ["/status/[id]", undefined, "nl-NL", "en"],
        ["/status/[id]", undefined, "it-IT", "it"],
        ["/status/[id]", undefined, "pt-BR,en;q=0.5", "pt"],
        ["/status/[id]", "xx", null, "en"],
        ["/login", "nl", "nl-NL,de;q=0.5", "de"],
        ["/login", undefined, "pt-BR,pt;q=0.9", "pt"],
        ["/login", "fr", "de-DE", "fr"],
        [null, "de", null, "de"],
    ])("resolves %s with cookie %s and header %s to %s", (routeId, cookie, header, expected) => {
        expect(resolveLocale(routeId, cookie, header)).toBe(expected);
    });
});

describe("translate", () => {
    it("uses the catalog and falls back to the source text", () => {
        expect(translate(" Today ", "fr", { Today: "Aujourd’hui" })).toBe(" Aujourd’hui ");
        expect(translate("Incident status: monitoring", "en", { "Incident status: monitoring": "Monitoring" })).toBe("Monitoring");
        expect(translate("Today", "en")).toBe("Today");
    });

});

describe("localized", () => {
    const messages = {
        ":count incident": ":count Vorfall",
        ":count incidents": ":count Vorfälle",
        "Last checked :value": "Zuletzt geprüft :value",
        ":name | Status pages | WebGuard": ":name | Statusseiten | WebGuard",
    };
    const englishMessages = {
        ":count incident": ":count incident",
        ":count incidents": ":count incidents",
        "Last checked :value": "Last checked :value",
    };

    it("translates templates before inserting formatted replacements", () => {
        expect(localized("Last checked :value", { value: "28.12.2026, 14:30" }, "de", messages))
            .toBe("Zuletzt geprüft 28.12.2026, 14:30");
        expect(localized("Last checked :value", { value: "12/28/2026, 2:30 PM" }, "en", englishMessages))
            .toBe("Last checked 12/28/2026, 2:30 PM");
    });

    it("supports caller-selected singular and plural templates", () => {
        expect(localized(":count incident", { count: "1" }, "de", messages)).toBe("1 Vorfall");
        expect(localized(":count incidents", { count: "1.234" }, "de", messages)).toBe("1.234 Vorfälle");
        expect(localized(":count incidents", { count: "1,234" }, "en", englishMessages)).toBe("1,234 incidents");
    });

    it("keeps localized interpolated text stable when translated again", () => {
        const title = localized(":name | Status pages | WebGuard", { name: "Acme" }, "de", messages);

        expect(title).toBe("Acme | Statusseiten | WebGuard");
        expect(translate(title, "de", messages)).toBe(title);
        expect(translate(title, "fr", messages)).toBe(title);
    });
});

describe("locale formatting", () => {
    it("derives the regional format from the language", () => {
        expect(resolveFormatLocale(null, "fr")).toBe("fr-FR");
        expect(resolveFormatLocale(null, "es")).toBe("es-ES");
        expect(resolveFormatLocale(null, "pt")).toBe("pt-BR");
        expect(resolveFormatLocale("en-GB", "fr")).toBe("en-GB");
        expect(resolveFormatLocale(null, "en")).toBe("en-US");
    });

    it("formats numbers in German and English", () => {
        expect(formatNumberForLocale("de-DE", 1234.5)).toBe("1.234,5");
        expect(formatNumberForLocale("en-US", 1234.5)).toBe("1,234.5");
    });

    it("formats fixed precision percentages in German and English", () => {
        expect(formatPercentageForLocale("de-DE", 12.5)).toBe("12,50\u00a0%");
        expect(formatPercentageForLocale("en-US", 12.5)).toBe("12.50%");
    });

    it("formats dates in German and English with an explicit time zone", () => {
        const options: Intl.DateTimeFormatOptions = {
            day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit",
            timeZone: "Europe/Berlin", hourCycle: "h23",
        };
        expect(formatDateTimeForLocale("de-DE", "2024-01-02T14:04:00Z", "fallback", options)).toBe("02.01.2024, 15:04");
        expect(formatDateTimeForLocale("en-US", "2024-01-02T14:04:00Z", "fallback", options)).toBe("01/02/2024, 15:04");
    });

    it("formats month and year in German and English", () => {
        const month = new Date("2024-01-15T12:00:00Z");
        expect(formatMonthYearForLocale("de-DE", month)).toBe("Januar 2024");
        expect(formatMonthYearForLocale("en-US", month)).toBe("January 2024");
    });

    it("uses the fallback for missing and invalid date values", () => {
        expect(formatDateTimeForLocale("de-DE", null, "Kein Datum")).toBe("Kein Datum");
        expect(formatDateTimeForLocale("en-US", "not a date", "No date")).toBe("No date");
    });
});

describe("local date and time conversion", () => {
    const machineTimeZone = process.env.TZ;
    afterEach(() => {
        if (machineTimeZone === undefined) delete process.env.TZ;
        else process.env.TZ = machineTimeZone;
    });

    it("converts Berlin winter and summer time in both directions", () => {
        process.env.TZ = "Europe/Berlin";
        expect(fromLocalInput("2024-01-15T13:34")).toBe("2024-01-15T12:34:00.000Z");
        expect(toLocalInput(new Date("2024-01-15T12:34:00Z"))).toBe("2024-01-15T13:34");
        expect(fromLocalInput("2024-07-15T13:34")).toBe("2024-07-15T11:34:00.000Z");
        expect(toLocalInput(new Date("2024-07-15T11:34:00Z"))).toBe("2024-07-15T13:34");
    });

    it("moves a time in Berlin's skipped spring hour forward", () => {
        process.env.TZ = "Europe/Berlin";
        expect(fromLocalInput("2024-03-31T02:30")).toBe("2024-03-31T01:30:00.000Z");
        expect(toLocalInput(new Date("2024-03-31T00:59:00Z"))).toBe("2024-03-31T01:59");
        expect(toLocalInput(new Date("2024-03-31T01:00:00Z"))).toBe("2024-03-31T03:00");
    });

    it("uses the first pass of Berlin's repeated autumn hour", () => {
        process.env.TZ = "Europe/Berlin";
        expect(fromLocalInput("2024-10-27T02:30")).toBe("2024-10-27T00:30:00.000Z");
        expect(toLocalInput(new Date("2024-10-27T00:30:00Z"))).toBe("2024-10-27T02:30");
        expect(toLocalInput(new Date("2024-10-27T01:30:00Z"))).toBe("2024-10-27T02:30");
    });

    it("converts in a time zone without daylight saving", () => {
        process.env.TZ = "Asia/Tokyo";
        expect(fromLocalInput("2024-07-15T21:15")).toBe("2024-07-15T12:15:00.000Z");
        expect(toLocalInput(new Date("2024-07-15T12:15:00Z"))).toBe("2024-07-15T21:15");
    });
});

describe("visitor language", () => {
    const store = async (body: string) => {
        const stored: unknown[][] = [];
        const event = {
            cookies: { set: (...cookie: unknown[]) => stored.push(cookie) },
            request: new Request("https://webguard.test/locale", { body, method: "POST" }),
            url: new URL("https://webguard.test/locale"),
        };
        const response = await storeLocale(event as unknown as Parameters<typeof storeLocale>[0]);

        return { status: response.status, stored };
    };

    it("stores a supported language in a server-set cookie", async () => {
        const { status, stored } = await store('{"locale":"it"}');

        expect(status).toBe(204);
        expect(stored).toEqual([["webguard_locale", "it", { maxAge: 31536000, path: "/", sameSite: "lax", secure: true }]]);
    });

    it("rejects unsupported and malformed values", async () => {
        for (const body of ['{"locale":"nl"}', "null", "x"]) {
            await expect(store(body)).rejects.toMatchObject({ status: 422 });
        }
    });
});
