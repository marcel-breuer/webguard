<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { EmptyDescription } from "#lib/components/ui/empty/index.ts";
    import { page } from "$app/state";
    import { Field, FieldGroup, FieldLabel } from "#lib/components/ui/field/index.ts";
    import * as Table from "#lib/components/ui/table/index.ts";
    import Button from "#lib/components/Button.svelte";
    import { formatDateTime, formatNumber } from "#lib/i18n/format.ts";
    import { localized, translate } from "#lib/i18n/localize.ts";
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import Card from "#lib/components/Card.svelte";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import Input from "#lib/components/Input.svelte";
    import Pagination from "#lib/components/Pagination.svelte";
    import Select from "#lib/components/Select.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import type { AnalyticsDistribution, IncidentAnalyticsItem, IncidentAnalyticsResponse } from "#lib/api/incidents.ts";

    interface Props { data: { analytics: IncidentAnalyticsResponse }; }
    let { data }: Props = $props();
    const analytics = $derived(data.analytics.data);
    const pagination = $derived(data.analytics.meta.incident_pagination);
    const openIncidents = $derived(analytics.open_incidents);
    const trendPoints = $derived(analytics.trend.points.map((point) => `${point.x},${point.y}`).join(" "));
    const trendDateLabels = $derived(analytics.trend.points.filter((_, index, points) => {
        const lastIndex = points.length - 1;
        const labelIndexes = new Set([0, Math.round(lastIndex / 3), Math.round((lastIndex * 2) / 3), lastIndex]);
        return labelIndexes.has(index);
    }));
    let hoveredTrendIndex = $state<number | null>(null);
    const hoveredTrendPoint = $derived(hoveredTrendIndex === null ? null : analytics.trend.points[hoveredTrendIndex] ?? null);

    function text(value: string): string {
        return translate(value, page.data.locale, page.data.messages);
    }

    function dateTime(value: string | null): string {
        return formatDateTime(value, "Ongoing");
    }

    function duration(incident: IncidentAnalyticsItem): string {
        if (incident.duration_minutes === null) return text("Ongoing");
        if (incident.duration_minutes < 60) return localized(":minutes min", { minutes: formatNumber(incident.duration_minutes) }, page.data.locale, page.data.messages);

        const hours = Math.floor(incident.duration_minutes / 60);
        const minutes = incident.duration_minutes % 60;

        return minutes === 0
            ? localized(":hours h", { hours: formatNumber(hours) }, page.data.locale, page.data.messages)
            : localized(":hours h :minutes min", { hours: formatNumber(hours), minutes: formatNumber(minutes) }, page.data.locale, page.data.messages);
    }

    function paginationHref(page: number): string {
        const params = new URLSearchParams();
        const filters = analytics.filters;

        if (filters.days !== 90) params.set("days", String(filters.days));
        if (filters.incident_type) params.set("incident_type", filters.incident_type);
        if (filters.severity) params.set("severity", filters.severity);
        if (filters.customer_impact) params.set("customer_impact", filters.customer_impact);
        if (filters.affected_service) params.set("affected_service", filters.affected_service);
        if (filters.sort !== "down_at") params.set("sort", filters.sort);
        if (filters.direction !== "desc") params.set("direction", filters.direction);
        if (page > 1) params.set("page", String(page));

        const query = params.toString();

        return query ? `/incidents/analytics?${query}` : "/incidents/analytics";
    }

    function sortHref(sort: "status" | "affected_service" | "down_at" | "up_at"): string {
        const params = new URLSearchParams();
        const filters = analytics.filters;
        const direction = filters.sort === sort && filters.direction === "asc" ? "desc" : "asc";

        if (filters.days !== 90) params.set("days", String(filters.days));
        if (filters.incident_type) params.set("incident_type", filters.incident_type);
        if (filters.severity) params.set("severity", filters.severity);
        if (filters.customer_impact) params.set("customer_impact", filters.customer_impact);
        if (filters.affected_service) params.set("affected_service", filters.affected_service);
        if (sort !== "down_at") params.set("sort", sort);
        if (direction !== "desc") params.set("direction", direction);

        return params.size > 0 ? `/incidents/analytics?${params}` : "/incidents/analytics";
    }

    function sortLabel(sort: "status" | "affected_service" | "down_at" | "up_at"): string {
        if (analytics.filters.sort !== sort) return "";

        return analytics.filters.direction === "asc" ? " ↑" : " ↓";
    }

    function trendLabel(date: string | undefined): string {
        return date ? formatDateTime(date, "", { day: "numeric", month: "short" }) : "";
    }

</script>

<svelte:head><title>{text("Incidents")} | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title={text("Incidents")} description={text("Review open incidents and recent history.")} />

    <section class="wg-panel overflow-hidden" aria-labelledby="open-incidents-heading">
        <div class="flex items-baseline justify-between gap-3 border-b border-wg-border px-5 py-4"><h2 id="open-incidents-heading" class="m-0 text-base font-semibold">{text("Open incidents")}</h2><span class="font-mono text-sm tabular-nums text-wg-text-muted">{formatNumber(analytics.metrics.open)}</span></div>
        {#if openIncidents.length === 0}<p class="m-0 px-5 py-4 text-sm text-wg-text-muted">{text("No open incidents.")}</p>
        {:else}<ul class="m-0 divide-y divide-wg-border p-0">{#each openIncidents as incident (incident.id)}<li class="grid gap-2 px-5 py-3 sm:grid-cols-[minmax(12rem,1fr)_minmax(9rem,1.3fr)_auto_auto] sm:items-center"><div><StatusBadge tone="danger" label={text("Open incident")} /><a class="ml-2 font-semibold text-wg-text underline-offset-4 hover:underline" href={`/monitorings/${incident.monitoring_id}`}>{incident.monitoring_name}</a></div><span class="text-sm text-wg-text-muted">{incident.affected_service}</span><time class="text-sm tabular-nums text-wg-text-muted" datetime={incident.down_at}>{dateTime(incident.down_at)}</time><a class="text-sm font-semibold text-wg-text underline-offset-4 hover:underline" href={`/incidents/${encodeURIComponent(incident.id)}`}>{text("Incident details")}</a></li>{/each}</ul>{/if}
    </section>

    <section class="mt-5" aria-labelledby="incident-history-heading">
        <div class="mb-3 flex items-baseline justify-between gap-3"><h2 id="incident-history-heading" class="m-0 text-lg font-semibold">{text("Incident history")}</h2><span class="text-sm text-wg-text-muted">{formatNumber(pagination.total)} {text("incidents")}</span></div>
        <form class="wg-panel mb-4 p-4 sm:p-5" method="GET" action="/incidents/analytics">
            <FieldGroup class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1.2fr_1.4fr_auto] lg:items-end">
                <Field><FieldLabel class="text-sm text-wg-text-muted" for="incidents-days">Period</FieldLabel><Select id="incidents-days" name="days" value={String(analytics.filters.days)}><option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="365">Last 365 days</option></Select></Field>
                <Field><FieldLabel class="text-sm text-wg-text-muted" for="incidents-incident_type">Type</FieldLabel><Select id="incidents-incident_type" name="incident_type"><option value="">All</option>{#each analytics.filter_options.incident_types as option}<option value={option.value} selected={analytics.filters.incident_type === option.value}>{text(option.label)}</option>{/each}</Select></Field>
                <Field><FieldLabel class="text-sm text-wg-text-muted" for="incidents-severity">Severity</FieldLabel><Select id="incidents-severity" name="severity"><option value="">All</option>{#each analytics.filter_options.severities as option}<option value={option.value} selected={analytics.filters.severity === option.value}>{text(option.label)}</option>{/each}</Select></Field>
                <Field><FieldLabel class="text-sm text-wg-text-muted" for="incidents-customer_impact">Customer impact</FieldLabel><Select id="incidents-customer_impact" name="customer_impact"><option value="">All</option>{#each analytics.filter_options.customer_impacts as option}<option value={option.value} selected={analytics.filters.customer_impact === option.value}>{text(option.label)}</option>{/each}</Select></Field>
                <Field><FieldLabel class="text-sm text-wg-text-muted" for="incidents-affected_service">{text("Affected service")}</FieldLabel><Input class="lg:min-h-0 lg:leading-5!" id="incidents-affected_service" name="affected_service" value={analytics.filters.affected_service ?? ""} type="search" /></Field>
                <div><Button class="min-h-11 w-full text-sm lg:w-auto" type="submit">Apply filters</Button></div>
            </FieldGroup>
            <input name="sort" type="hidden" value={analytics.filters.sort} /><input name="direction" type="hidden" value={analytics.filters.direction} />
        </form>
        <dl class="wg-panel mb-4 grid grid-cols-2 gap-x-4 gap-y-3 px-4 py-4 sm:grid-cols-4 sm:divide-x sm:divide-wg-border sm:gap-0" aria-label={text("Incident metrics")}>
            <div class="min-w-0 sm:px-3"><dt class="text-xs text-wg-text-muted">{text("Incidents")}</dt><dd class="m-0 mt-1 font-mono text-xl tabular-nums">{formatNumber(analytics.metrics.total)}</dd></div>
            <div class="min-w-0 sm:px-3"><dt class="text-xs text-wg-text-muted">{text("Resolved")}</dt><dd class="m-0 mt-1 font-mono text-xl tabular-nums">{formatNumber(analytics.metrics.resolved)}</dd></div>
            <div class="min-w-0 sm:px-3"><dt class="text-xs text-wg-text-muted">{text("Open incidents")}</dt><dd class="m-0 mt-1 font-mono text-xl tabular-nums">{formatNumber(analytics.metrics.open)}</dd></div>
            <div class="min-w-0 sm:px-3"><dt class="text-xs text-wg-text-muted">{text("Average MTTR")}</dt><dd class="m-0 mt-1 font-mono text-xl tabular-nums">{analytics.metrics.mttr_minutes === null ? "n/a" : `${formatNumber(analytics.metrics.mttr_minutes)} min`}</dd></div>
        </dl>
        <p class="mb-3 text-sm text-wg-text-muted">{pagination.total === 0 ? text("No incidents match the selected filters.") : localized(":from–:to of :total incidents", { from: formatNumber(pagination.from ?? 0), to: formatNumber(pagination.to ?? 0), total: formatNumber(pagination.total) }, page.data.locale, page.data.messages)}</p>
        {#if analytics.incidents.length === 0}<div class="wg-panel mt-3 p-5"><EmptyState title={text("No incidents match the selected filters.")} description={text("Try a broader period or remove one of the filters.")} /></div>{:else}
            <div class="wg-panel mt-3 overflow-hidden">
                <div class="mb-0 flex flex-wrap gap-x-4 gap-y-2 border-b border-wg-border px-5 py-3 text-xs md:hidden" aria-label={text("Sort incidents")}>
                    <a class="inline-flex min-h-11 items-center text-wg-text-muted underline-offset-4 hover:underline" href={sortHref("status")}>{text("Status")}{sortLabel("status")}</a>
                    <a class="inline-flex min-h-11 items-center text-wg-text-muted underline-offset-4 hover:underline" href={sortHref("affected_service")}>{text("Affected service")}{sortLabel("affected_service")}</a>
                    <a class="inline-flex min-h-11 items-center text-wg-text-muted underline-offset-4 hover:underline" href={sortHref("down_at")}>{text("Started")}{sortLabel("down_at")}</a>
                    <a class="inline-flex min-h-11 items-center text-wg-text-muted underline-offset-4 hover:underline" href={sortHref("up_at")}>{text("Resolved")}{sortLabel("up_at")}</a>
                </div>
                <ul class="m-0 list-none divide-y divide-wg-border px-5 md:hidden">
                    {#each analytics.incidents as incident (incident.id)}
                        <li class="list-none py-3"><div class="flex flex-wrap items-center justify-between gap-2"><StatusBadge tone={incident.status === "open" ? "danger" : "healthy"} label={text(incident.status === "open" ? "Open incident" : "Resolved incident")} /><span class="font-mono text-sm tabular-nums">{duration(incident)}</span></div><a class="mt-2 block font-semibold text-wg-text no-underline hover:underline" href={`/monitorings/${incident.monitoring_id}`}>{incident.monitoring_name}</a><p class="mt-1 text-sm text-wg-text-muted">{incident.affected_service}</p><dl class="mt-2 grid grid-cols-2 gap-3 text-xs"><div><dt class="text-wg-text-muted">{text("Started")}</dt><dd class="m-0 text-wg-text">{dateTime(incident.down_at)}</dd></div><div><dt class="text-wg-text-muted">{text("Resolved")}</dt><dd class="m-0 text-wg-text">{dateTime(incident.up_at)}</dd></div></dl><a class="mt-2 inline-flex text-sm font-semibold text-wg-text underline-offset-4 hover:underline" href={`/incidents/${encodeURIComponent(incident.id)}`}>{text("Incident details")}</a></li>
                    {/each}
                </ul>
                <div class="hidden overflow-x-auto md:block"><Table.Root class="w-full [&_tr>:first-child]:pl-5 [&_tr>:last-child]:pr-5 [&_tbody>tr:last-child]:border-b-0 min-w-[48rem] border-collapse text-left text-sm"><Table.Header class="border-b border-wg-border text-wg-text-muted"><Table.Row><Table.Head class="py-3 font-semibold"><a class="text-wg-text-muted no-underline hover:text-wg-text focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" href={sortHref("status")}>{text("Status")}{sortLabel("status")}</a></Table.Head><Table.Head class="py-3 font-semibold">{text("Monitoring")}</Table.Head><Table.Head class="py-3 font-semibold"><a class="text-wg-text-muted no-underline hover:text-wg-text focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" href={sortHref("affected_service")}>{text("Affected service")}{sortLabel("affected_service")}</a></Table.Head><Table.Head class="py-3 font-semibold"><a class="text-wg-text-muted no-underline hover:text-wg-text focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" href={sortHref("down_at")}>{text("Started")}{sortLabel("down_at")}</a></Table.Head><Table.Head class="py-3 font-semibold"><a class="text-wg-text-muted no-underline hover:text-wg-text focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" href={sortHref("up_at")}>{text("Resolved")}{sortLabel("up_at")}</a></Table.Head><Table.Head class="py-3 font-semibold">{text("Duration")}</Table.Head><Table.Head class="py-3 font-semibold">{text("Details")}</Table.Head></Table.Row></Table.Header><Table.Body class="divide-y divide-wg-border">{#each analytics.incidents as incident (incident.id)}<Table.Row><Table.Cell class="py-3"><StatusBadge tone={incident.status === "open" ? "danger" : "healthy"} label={text(incident.status === "open" ? "Open incident" : "Resolved incident")} /></Table.Cell><Table.Cell class="py-3"><a class="font-semibold text-wg-text no-underline hover:underline" href={`/monitorings/${incident.monitoring_id}`}>{incident.monitoring_name}</a></Table.Cell><Table.Cell class="py-3 text-wg-text-muted">{incident.affected_service}</Table.Cell><Table.Cell class="py-3 text-wg-text-muted">{dateTime(incident.down_at)}</Table.Cell><Table.Cell class="py-3 text-wg-text-muted">{dateTime(incident.up_at)}</Table.Cell><Table.Cell class="py-3 font-mono tabular-nums">{duration(incident)}</Table.Cell><Table.Cell class="py-3"><a class="font-semibold text-wg-text underline-offset-4 hover:underline" href={`/incidents/${encodeURIComponent(incident.id)}`}>{text("Incident details")}</a></Table.Cell></Table.Row>{/each}</Table.Body></Table.Root></div>
                {#if pagination.last_page > 1}<div class="border-t border-wg-border px-5 py-3"><Pagination page={pagination.current_page} pages={pagination.last_page} href={paginationHref} /></div>{/if}
            </div>
        {/if}
    </section>

    <section class="mt-6" aria-label="Incident metrics and trends">
        <div class="mt-6 grid gap-6 xl:grid-cols-[1.7fr_1fr]"><Card title={text("Incidents over time")} description={localized("Last :value days", { value: formatNumber(analytics.filters.days) }, page.data.locale, page.data.messages)}>
            {#if analytics.metrics.total === 0}<EmptyDescription class="text-sm text-wg-text-muted">{text("No incidents were recorded in the selected period.")}</EmptyDescription>{:else}<div class="px-5"><div class="relative h-56">
                <svg class="block h-full w-full overflow-visible text-wg-accent" viewBox="0 0 100 86" preserveAspectRatio="none" aria-hidden="true">
                    <defs><linearGradient id="incident-trend-area" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="currentColor" stop-opacity="0.12" /><stop offset="100%" stop-color="currentColor" stop-opacity="0" /></linearGradient></defs>
                    <line class="stroke-wg-border" x1="0" y1="20" x2="100" y2="20" stroke-dasharray="1 2" />
                    <line class="stroke-wg-border" x1="0" y1="49" x2="100" y2="49" stroke-dasharray="1 2" />
                    <line class="stroke-wg-border" x1="0" y1="78" x2="100" y2="78" />
                    <polyline fill="url(#incident-trend-area)" stroke="none" points={`0,78 ${trendPoints} 100,78`} />
                    <polyline class="fill-none stroke-current" points={trendPoints} stroke-width="2" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" />
                    {#each analytics.trend.points as point, index}
                        <path d={`M${point.x} ${point.y}h0`} class="fill-none stroke-current" stroke-width={index === analytics.trend.points.length - 1 ? 8 : 5} stroke-linecap="round" vector-effect="non-scaling-stroke" role="presentation" onpointerenter={() => (hoveredTrendIndex = index)} onpointerleave={() => (hoveredTrendIndex = null)} />
                    {/each}
                </svg>
                {#if hoveredTrendPoint}
                    <div id="incident-trend-tooltip" class="pointer-events-none absolute right-2 top-2 z-10 wg-panel px-3 py-2 text-xs shadow-md" role="tooltip">
                        <p class="m-0 text-wg-text-muted">{trendLabel(hoveredTrendPoint.date)}</p>
                        <p class="m-0 mt-1 font-mono font-medium tabular-nums text-wg-text">{localized(hoveredTrendPoint.count === 1 ? ":count incident" : ":count incidents", { count: formatNumber(hoveredTrendPoint.count) }, page.data.locale, page.data.messages)}</p>
                    </div>
                {/if}
            </div><p class="sr-only">{localized("Incident counts from :from to :to; :total incidents in total.", { from: trendLabel(analytics.trend.points[0]?.date), to: trendLabel(analytics.trend.points.at(-1)?.date), total: formatNumber(analytics.metrics.total) }, page.data.locale, page.data.messages)}</p><div class="mt-1 flex h-4 justify-between gap-2 overflow-hidden text-[10px] text-wg-text-muted" aria-hidden="true">{#each trendDateLabels as point}<span class="truncate whitespace-nowrap">{trendLabel(point.date)}</span>{/each}</div></div><details class="group mt-3 rounded-lg border border-wg-border p-3"><summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 font-semibold focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>{text("Show chart data")}</span><ChevronDownIcon class="size-4 transition-transform group-open:rotate-180" aria-hidden="true" /></summary><Table.Root class="mt-2"><Table.Header><Table.Row><Table.Head scope="col">{text("Date")}</Table.Head><Table.Head scope="col">{text("Incidents")}</Table.Head></Table.Row></Table.Header><Table.Body>{#each analytics.trend.points as point}<Table.Row><Table.Cell>{trendLabel(point.date)}</Table.Cell><Table.Cell>{formatNumber(point.count)}</Table.Cell></Table.Row>{/each}</Table.Body></Table.Root></details>{/if}
            {#if analytics.repeat_services.length === 0}<p class="mb-0 mt-4 border-t border-wg-border pt-3 text-sm text-wg-text-muted">{text("No recurring services in this period.")}</p>{:else}<div class="mt-4 border-t border-wg-border pt-3"><h3 class="m-0 text-sm font-semibold">{text("Recurring services")}</h3><dl class="divide-y divide-wg-border">{#each analytics.repeat_services as service}<div class="flex items-center justify-between gap-3 py-2 text-sm"><dt class="truncate text-wg-text-muted">{service.service}</dt><dd class="font-mono tabular-nums">{formatNumber(service.count)}</dd></div>{/each}</dl></div>{/if}
        </Card><Card title={text("Incident breakdown")}>
            <div class="grid gap-5 md:grid-cols-3 xl:grid-cols-1">
                {@render DistributionColumn("By type", analytics.distributions.by_type)}
                {@render DistributionColumn("By severity", analytics.distributions.by_severity)}
                {@render DistributionColumn("By customer impact", analytics.distributions.by_impact)}
            </div>
        </Card></div>

    </section>
</PageContainer>

{#snippet DistributionColumn(title: string, items: AnalyticsDistribution[])}
    <section class="min-w-0"><h3 class="mb-2 mt-0 text-sm font-semibold">{text(title)}</h3>{#if items.length === 0}<p class="m-0 text-sm text-wg-text-muted">{text("No incidents match the selected filters.")}</p>{:else}<dl class="divide-y divide-wg-border">{#each items as item}<div class="flex items-center justify-between gap-3 py-2 text-sm"><dt class="text-wg-text-muted">{text(item.label)}</dt><dd class="font-mono tabular-nums">{formatNumber(item.count)}</dd></div>{/each}</dl>{/if}</section>
{/snippet}
