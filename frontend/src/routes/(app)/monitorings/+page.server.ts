import type { DashboardResponse, MonitoringCardsResponse, MonitoringListResponse } from "#lib/api/monitoring.ts";

const lifecycleStatuses = new Set(["active", "paused"]);
const quickViews = new Set(["all", "attention", "paused", "maintenance"]);
const monitoringTypes = new Set(["http", "ping", "keyword", "port", "heartbeat", "server_health", "domain_expiration", "dns_record"]);
const sortOrders = new Set(["name_asc", "name_desc", "status"]);

function positiveInteger(value: string | null): number | null {
    const parsed = Number(value);

    return Number.isInteger(parsed) && parsed > 0 ? parsed : null;
}

export async function load({ fetch, url }) {
    const params = new URLSearchParams();
    const page = positiveInteger(url.searchParams.get("page"));
    const search = url.searchParams.get("search")?.trim() ?? "";
    const lifecycleStatus = url.searchParams.get("lifecycle_status");
    const tag = url.searchParams.get("tag")?.trim() ?? "";
    const quickView = url.searchParams.get("quick_view") ?? "all";
    const types = url.searchParams.getAll("types").concat(url.searchParams.getAll("types[]")).filter((type) => monitoringTypes.has(type));
    const requestedGroup = url.searchParams.get("group")?.trim() ?? "";
    const group = /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(requestedGroup) ? requestedGroup : "";
    const sort = url.searchParams.get("sort") ?? "name_asc";

    if (page !== null && page > 1) {
        params.set("page", String(page));
    }

    if (search !== "") {
        params.set("search", search.slice(0, 120));
    }

    if (lifecycleStatus !== null && lifecycleStatuses.has(lifecycleStatus)) {
        params.set("lifecycle_status", lifecycleStatus);
    }
    if (tag !== "") params.set("tag_ids[]", tag);
    if (quickViews.has(quickView) && quickView !== "all") params.set("quick_view", quickView);
    for (const type of types) params.append("types[]", type);
    if (group !== "") params.set("group", group);
    if (sortOrders.has(sort) && sort !== "name_asc") params.set("sort", sort);

    const query = params.size > 0 ? `?${params}` : "";
    const headers = { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" };
    const monitorings = fetch(`/api/monitorings${query}`, { headers })
        .then(async (response) => {
            if (!response.ok) return null;

            return await response.json() as MonitoringListResponse;
        })
        .catch(() => null);
    const dashboard = fetch("/api/dashboard", { headers })
        .then(async (dashboardResponse) => {
            if (!dashboardResponse.ok) return null;

            return await dashboardResponse.json() as DashboardResponse;
        })
        .catch(() => null);
    const cards = monitorings.then(async (monitoringList) => {
        if (monitoringList === null || monitoringList.data.length === 0) {
            return { data: {}, summary: { attention: 0, healthy: 0, paused: 0, maintenance: 0 } };
        }

        const cardParams = new URLSearchParams();
        for (const monitoring of monitoringList.data) {
            cardParams.append("ids[]", monitoring.id);
        }

        try {
            const cardsResponse = await fetch(`/api/monitorings/cards?${cardParams}`, { headers });

            return cardsResponse.ok
                ? await cardsResponse.json() as MonitoringCardsResponse
                : { data: {}, summary: { attention: 0, healthy: 0, paused: 0, maintenance: 0 } };
        } catch {
            return { data: {}, summary: { attention: 0, healthy: 0, paused: 0, maintenance: 0 } };
        }
    });

    return {
        filters: {
            lifecycleStatus: lifecycleStatus !== null && lifecycleStatuses.has(lifecycleStatus) ? lifecycleStatus : "",
            search,
            tag,
            quickView: quickViews.has(quickView) ? quickView : "all",
            types: [...new Set(types)],
            group,
            sort: sortOrders.has(sort) ? sort : "name_asc",
        },
        streamed: { monitorings, dashboard, cards },
    };
}
