import { describe, expect, it } from "bun:test";
import {
    groupResolvedIncidentsByDay,
    publicAvailabilityWindow,
    publicDurationParts,
    publicStatusHeadlineKey,
} from "../../src/lib/public-status-display.ts";
import type { PublicDailyAvailabilityDay, PublicIncident } from "../../src/lib/api/public-status.ts";

describe("public status headlines", () => {
    it("uses partial outage wording when only some status page services are down", () => {
        expect(publicStatusHeadlineKey("down", "status_page", [
            { id: "one", status: "down" },
            { id: "two", status: "up" },
        ])).toBe("Partial service disruption");
    });

    it("uses major outage wording when every distinct status page service is down", () => {
        expect(publicStatusHeadlineKey("down", "status_page", [
            { id: "one", status: "down" },
            { id: "one", status: "down" },
        ])).toBe("Major service outage");
    });

    it("does not report all systems operational while an incident is open", () => {
        expect(publicStatusHeadlineKey("up", "status_page", [{ id: "one", status: "up" }], true)).toBe("Partial service disruption");
        expect(publicStatusHeadlineKey("up", "status_page", [{ id: "one", status: "up" }])).toBe("All systems operational");
    });
});

describe("public status availability windows", () => {
    const daily: PublicDailyAvailabilityDay[] = Array.from({ length: 90 }, (_, index) => ({
        date: `2026-01-${String(index + 1).padStart(2, "0")}`,
        uptime_percentage: 100,
    }));

    it("shows 90 days on wide layouts and 30 days on compact layouts", () => {
        expect(publicAvailabilityWindow(daily, 90)).toMatchObject({ daysAgoLabel: "90 days ago", endLabel: "Today" });
        expect(publicAvailabilityWindow(daily, 90).days).toHaveLength(90);
        expect(publicAvailabilityWindow(daily, 30)).toMatchObject({ daysAgoLabel: "30 days ago", endLabel: "Today" });
        expect(publicAvailabilityWindow(daily, 30).days).toHaveLength(30);
    });
});

describe("public incident durations and day groups", () => {
    it("formats resolved and running incident durations from timestamps", () => {
        const now = new Date("2026-12-26T12:05:00Z");
        expect(publicDurationParts("2026-12-26T10:00:00Z", "2026-12-26T11:05:00Z", now)).toEqual([
            { unit: "hour", value: 1 },
            { unit: "minute", value: 5 },
        ]);
        expect(publicDurationParts("2026-12-25T10:00:00Z", null, now)).toEqual([
            { unit: "day", value: 1 },
            { unit: "hour", value: 2 },
            { unit: "minute", value: 5 },
        ]);
    });

    it("groups resolved incidents by resolution day", () => {
        const incidents: PublicIncident[] = [
            { monitoring_name: "Payment API", down_at: "2026-12-25T10:00:00Z", up_at: "2026-12-25T11:00:00Z", updates: [] },
            { monitoring_name: "Search", down_at: "2026-12-26T09:00:00Z", up_at: "2026-12-26T09:30:00Z", updates: [] },
            { monitoring_name: "Identity", down_at: "2026-12-26T10:00:00Z", up_at: null, updates: [] },
        ];

        expect(groupResolvedIncidentsByDay(incidents, (value) => value.slice(0, 10))).toEqual([
            { label: "2026-12-26", incidents: [incidents[1]] },
            { label: "2026-12-25", incidents: [incidents[0]] },
        ]);
    });
});
