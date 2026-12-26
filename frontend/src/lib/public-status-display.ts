import type { PublicDailyAvailabilityDay, PublicIncident } from "#lib/api/public-status.ts";

export type PublicStatusHeadlineKey =
    | "All systems operational"
    | "Partial service disruption"
    | "Major service outage"
    | "Status unavailable";

export function publicStatusHeadlineKey(
    status: "up" | "down" | "unknown",
    kind: "status_page" | "monitoring",
    services: Array<{ id: string; status: "up" | "down" | "unknown" }> = [],
    hasOpenIncident = false,
): PublicStatusHeadlineKey {
    // An incident can stay open after the checks recover.
    if (status === "up") return hasOpenIncident ? "Partial service disruption" : "All systems operational";
    if (status === "unknown") return "Status unavailable";
    if (kind !== "status_page") return "Major service outage";

    const distinctServices = [...new Map(services.map((service) => [service.id, service])).values()];
    return distinctServices.length > 0 && distinctServices.every((service) => service.status === "down")
        ? "Major service outage"
        : "Partial service disruption";
}

export function publicAvailabilityWindow(
    daily: PublicDailyAvailabilityDay[],
    days: 30 | 90,
): { days: PublicDailyAvailabilityDay[]; daysAgoLabel: "30 days ago" | "90 days ago"; endLabel: "Today" } {
    return {
        days: daily.slice(-days),
        daysAgoLabel: days === 30 ? "30 days ago" : "90 days ago",
        endLabel: "Today",
    };
}

export function publicDurationParts(
    startedAt: string | null,
    endedAt: string | null,
    now: Date = new Date(),
): Array<{ unit: "day" | "hour" | "minute"; value: number }> {
    const start = startedAt === null ? Number.NaN : Date.parse(startedAt);
    const end = endedAt === null ? now.getTime() : Date.parse(endedAt);
    if (!Number.isFinite(start) || !Number.isFinite(end)) return [{ unit: "minute", value: 0 }];

    const totalMinutes = Math.floor(Math.max(0, end - start) / 60_000);
    const days = Math.floor(totalMinutes / 1_440);
    const hours = Math.floor((totalMinutes % 1_440) / 60);
    const minutes = totalMinutes % 60;
    const parts = [
        { unit: "day" as const, value: days },
        { unit: "hour" as const, value: hours },
        { unit: "minute" as const, value: minutes },
    ].filter((part) => part.value > 0);

    return parts.length > 0 ? parts : [{ unit: "minute", value: 0 }];
}

export function groupResolvedIncidentsByDay(
    incidents: PublicIncident[],
    dayLabel: (value: string) => string,
): Array<{ label: string; incidents: PublicIncident[] }> {
    const groups = new Map<string, PublicIncident[]>();
    const resolved = incidents
        .filter((incident) => incident.up_at !== null)
        .sort((left, right) => Date.parse(right.up_at ?? "") - Date.parse(left.up_at ?? ""));

    for (const incident of resolved) {
        const label = dayLabel(incident.up_at ?? "");
        groups.set(label, [...(groups.get(label) ?? []), incident]);
    }

    return [...groups].map(([label, groupedIncidents]) => ({ label, incidents: groupedIncidents }));
}
