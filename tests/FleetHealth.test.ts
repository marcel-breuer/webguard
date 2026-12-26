import { describe, expect, test } from "bun:test";
import { fleetHourMetrics } from "../frontend/src/lib/fleet-health";

describe("fleet hourly availability", () => {
    test("keeps small downtime proportional and visible", () => {
        const metrics = fleetHourMetrics({ uptime: 59, downtime: 1, unknown: 0 });

        expect(metrics.state).toBe("degraded");
        expect(metrics.uptimePercent).toBe(59 / 60 * 100);
        expect(metrics.downtimePercent).toBeCloseTo(100 / 60);
        expect(metrics.downtimeHeight).toBe(4);
    });

    test("fills the bar only when all recorded time is down", () => {
        const metrics = fleetHourMetrics({ uptime: 0, downtime: 60, unknown: 0 });

        expect(metrics.state).toBe("down");
        expect(metrics.downtimePercent).toBe(100);
        expect(metrics.downtimeHeight).toBe(56);
    });

    test("leaves a visible healthy edge unless all recorded time is down", () => {
        const metrics = fleetHourMetrics({ uptime: 0, downtime: 59, unknown: 1 });

        expect(metrics.downtimePercent).toBeLessThan(100);
        expect(metrics.downtimeHeight).toBeGreaterThanOrEqual(4);
        expect(metrics.unknownHeight).toBeGreaterThanOrEqual(4);
        expect(metrics.downtimeHeight + metrics.unknownHeight).toBe(55);
    });

    test("separates unknown time from a fully missing hour", () => {
        const unknown = fleetHourMetrics({ uptime: 0, downtime: 0, unknown: 60 });
        const missing = fleetHourMetrics({ uptime: 0, downtime: 0, unknown: 0 });

        expect(unknown.state).toBe("unknown");
        expect(unknown.uptimePercent).toBeNull();
        expect(unknown.downtimeHeight).toBe(0);
        expect(unknown.unknownHeight).toBe(55);
        expect(missing.state).toBe("no-data");
        expect(missing.unknownHeight).toBe(0);
    });

    test("uses the hourly total for visual segments without counting unknown time as uptime", () => {
        const metrics = fleetHourMetrics({ uptime: 90, downtime: 10, unknown: 20 });

        expect(metrics.uptimePercent).toBe(90);
        expect(metrics.downtimePercent + metrics.unknownPercent).toBeCloseTo(25);
        expect(metrics.downtimeHeight + metrics.unknownHeight).toBeLessThan(56);
    });
});
