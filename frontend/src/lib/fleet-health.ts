export interface FleetHourPoint {
    date: string;
    uptime: number;
    downtime: number;
    unknown: number;
}

export type FleetHourState = "up" | "degraded" | "down" | "unknown" | "no-data";

export interface FleetHourMetrics {
    state: FleetHourState;
    uptimePercent: number | null;
    downtimePercent: number;
    unknownPercent: number;
    downtimeHeight: number;
    unknownHeight: number;
}

function safeMinutes(value: number): number {
    return Number.isFinite(value) ? Math.max(0, value) : 0;
}

export function fleetHourMetrics(
    point: Pick<FleetHourPoint, "uptime" | "downtime" | "unknown">,
    height = 56,
    minimumSegmentHeight = 4,
): FleetHourMetrics {
    const uptime = safeMinutes(point.uptime);
    const downtime = safeMinutes(point.downtime);
    const unknown = safeMinutes(point.unknown);
    const total = uptime + downtime + unknown;
    const known = uptime + downtime;

    const state: FleetHourState = total === 0
        ? "no-data"
        : known === 0
            ? "unknown"
            : downtime === 0
                ? "up"
                : uptime === 0 && unknown === 0 ? "down" : "degraded";

    const downtimeShare = total === 0 ? 0 : downtime / total;
    const unknownShare = total === 0 ? 0 : unknown / total;
    const availableHeight = downtimeShare === 1 ? height : Math.max(0, height - 1);
    const segmentCount = Number(downtimeShare > 0) + Number(unknownShare > 0);
    const minimumHeight = segmentCount > 0
        ? Math.min(Math.max(0, minimumSegmentHeight), Math.floor(availableHeight / segmentCount))
        : 0;
    const remainingHeight = Math.max(0, availableHeight - minimumHeight * segmentCount);
    const proportionalDowntimeHeight = downtimeShare > 0
        ? minimumHeight + Math.floor(remainingHeight * downtimeShare)
        : 0;
    const proportionalUnknownHeight = unknownShare > 0
        ? minimumHeight + Math.floor(remainingHeight * unknownShare)
        : 0;
    const roundingRemainder = uptime === 0
        ? Math.max(0, availableHeight - proportionalDowntimeHeight - proportionalUnknownHeight)
        : 0;
    const downtimeHeight = proportionalDowntimeHeight + (downtimeShare >= unknownShare ? roundingRemainder : 0);
    const unknownHeight = proportionalUnknownHeight + (unknownShare > downtimeShare ? roundingRemainder : 0);

    return {
        state,
        uptimePercent: known === 0 ? null : (uptime / known) * 100,
        downtimePercent: downtimeShare * 100,
        unknownPercent: unknownShare * 100,
        downtimeHeight,
        unknownHeight,
    };
}
