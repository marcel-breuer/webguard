export type AvailabilityState = "up" | "down" | "degraded" | "no-data";

/** A single failed location or check degrades a period; only more downtime than uptime marks it as down. */
export function availabilityState({ uptime, downtime }: { uptime: number; downtime: number }): AvailabilityState {
    if (uptime + downtime === 0) return "no-data";
    if (downtime > uptime) return "down";
    return downtime > 0 ? "degraded" : "up";
}
