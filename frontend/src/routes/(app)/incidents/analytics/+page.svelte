<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { EmptyDescription } from "#lib/components/ui/empty/index.ts";
    import { page } from "$app/state";
    import { Field, FieldGroup, FieldLabel } from "#lib/components/ui/field/index.ts";
    import * as Table from "#lib/components/ui/table/index.ts";
    import Button from "#lib/components/Button.svelte";
    import { formatDateTime, formatNumber } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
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
    const openIncidents = $derived(analytics.incidents.filter((incident) => incident.status === "open"));
    const resolvedIncidents = $derived(analytics.incidents.filter((incident) => incident.status === "resolved"));
    const trendPoints = $derived(analytics.trend.points.map((point) => `${point.x},${point.y}`).join(" "));

    function text(value: string): string {
        return translate(value, page.data.locale, page.data.messages);
    }

    function dateTime(value: string | null): string {
        return formatDateTime(value, "Ongoing");
    }

    function duration(incident: IncidentAnalyticsItem): string {
        if (incident.duration_minutes === null) return "Ongoing";
        if (incident.duration_minutes < 60) return `${formatNumber(incident.duration_minutes)} min`;

        const hours = Math.floor(incident.duration_minutes / 60);
        const minutes = incident.duration_minutes % 60;

        return minutes === 0 ? `${formatNumber(hours)} h` : `${formatNumber(hours)} h ${formatNumber(minutes)} min`;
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
</script>

<svelte:head><title>{text("Incidents")} | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title={text("Incidents")} description={text("Review open incidents and recent history.")} />

    <section aria-labelledby="open-incidents-heading">
        <div class="mb-3 flex items-baseline justify-between gap-3"><h2 id="open-incidents-heading" class="m-0 text-lg font-semibold">{text("Open incidents")}</h2><span class="font-mono text-sm tabular-nums text-wg-text-muted">{formatNumber(analytics.metrics.open)}</span></div>
        {#if openIncidents.length === 0}<p class="m-0 border-y border-wg-border py-3 text-sm text-wg-text-muted">{text("No open incidents.")}</p>
        {:else}<ul class="m-0 divide-y divide-wg-border border-y border-wg-border p-0">{#each openIncidents as incident (incident.id)}<li class="grid gap-2 py-3 sm:grid-cols-[minmax(12rem,1fr)_minmax(9rem,1.3fr)_auto_auto] sm:items-center"><div><StatusBadge tone="danger" label={text("Open incident")} /><a class="ml-2 font-semibold text-wg-text underline-offset-4 hover:underline" href={`/monitorings/${incident.monitoring_id}`}>{incident.monitoring_name}</a></div><span class="text-sm text-wg-text-muted">{incident.affected_service}</span><time class="text-sm tabular-nums text-wg-text-muted" datetime={incident.down_at}>{dateTime(incident.down_at)}</time><a class="text-sm font-semibold text-wg-text underline-offset-4 hover:underline" href={`/incidents/${encodeURIComponent(incident.id)}`}>{text("Incident details")}</a></li>{/each}</ul>{/if}
    </section>

    <section class="mt-6" aria-labelledby="incident-history-heading">
        <div class="mb-3 flex items-baseline justify-between gap-3"><h2 id="incident-history-heading" class="m-0 text-lg font-semibold">{text("Incident history")}</h2><span class="text-sm text-wg-text-muted">{formatNumber(pagination.total)} {text("incidents")}</span></div>
        <form class="mb-4 border-y border-wg-border py-3" method="GET" action="/incidents/analytics">
            <FieldGroup class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6 lg:items-end">
                <Field><FieldLabel for="incidents-days">Period</FieldLabel><Select id="incidents-days" name="days" value={String(analytics.filters.days)}><option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="365">Last 365 days</option></Select></Field>
                <Field><FieldLabel for="incidents-incident_type">Type</FieldLabel><Select id="incidents-incident_type" name="incident_type"><option value="">All</option>{#each analytics.filter_options.incident_types as option}<option value={option.value} selected={analytics.filters.incident_type === option.value}>{option.label}</option>{/each}</Select></Field>
                <Field><FieldLabel for="incidents-severity">Severity</FieldLabel><Select id="incidents-severity" name="severity"><option value="">All</option>{#each analytics.filter_options.severities as option}<option value={option.value} selected={analytics.filters.severity === option.value}>{option.label}</option>{/each}</Select></Field>
                <Field><FieldLabel for="incidents-customer_impact">Customer impact</FieldLabel><Select id="incidents-customer_impact" name="customer_impact"><option value="">All</option>{#each analytics.filter_options.customer_impacts as option}<option value={option.value} selected={analytics.filters.customer_impact === option.value}>{option.label}</option>{/each}</Select></Field>
                <Field class="sm:col-span-2"><FieldLabel for="incidents-affected_service">Affected service</FieldLabel><Input id="incidents-affected_service" name="affected_service" value={analytics.filters.affected_service ?? ""} type="search" /></Field>
                <div class="lg:col-span-6 lg:flex lg:justify-end"><Button class="w-full lg:w-auto" type="submit">Apply filters</Button></div>
            </FieldGroup>
            <input name="sort" type="hidden" value={analytics.filters.sort} /><input name="direction" type="hidden" value={analytics.filters.direction} />
        </form>
        <Card title="Incidents in selected period" description={pagination.total === 0 ? "No incidents match the selected filters." : `${formatNumber(pagination.from ?? 0)}–${formatNumber(pagination.to ?? 0)} of ${formatNumber(pagination.total)} incidents`}>
            {#if resolvedIncidents.length === 0}<EmptyState title={text("No resolved incidents match the selected filters.")} description={text("Try a broader period or remove one of the filters.")} />{:else}<!-- svelte-ignore a11y_no_noninteractive_tabindex: the scrollable table needs keyboard focus on narrow screens -->
                <div class="-mx-2 overflow-x-auto px-2 focus-visible:rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" role="region" aria-label="Incidents in selected period" tabindex="0"><Table.Root class="w-full min-w-190 border-collapse text-left text-sm"><Table.Header class="border-b border-wg-border text-wg-text-muted"><Table.Row><Table.Head class="px-3 py-3 font-bold"><a class="text-wg-text-muted no-underline hover:text-wg-text focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" href={sortHref("status")}>Status{sortLabel("status")}</a></Table.Head><Table.Head class="px-3 py-3 font-bold">Monitoring</Table.Head><Table.Head class="px-3 py-3 font-bold"><a class="text-wg-text-muted no-underline hover:text-wg-text focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" href={sortHref("affected_service")}>Affected service{sortLabel("affected_service")}</a></Table.Head><Table.Head class="px-3 py-3 font-bold"><a class="text-wg-text-muted no-underline hover:text-wg-text focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" href={sortHref("down_at")}>Started{sortLabel("down_at")}</a></Table.Head><Table.Head class="px-3 py-3 font-bold"><a class="text-wg-text-muted no-underline hover:text-wg-text focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" href={sortHref("up_at")}>Resolved{sortLabel("up_at")}</a></Table.Head><Table.Head class="px-3 py-3 font-bold">Duration</Table.Head><Table.Head class="px-3 py-3 font-bold">Details</Table.Head></Table.Row></Table.Header><Table.Body class="divide-y divide-wg-border">{#each resolvedIncidents as incident (incident.id)}<Table.Row><Table.Cell class="px-3 py-4"><StatusBadge tone="healthy" label={text("Resolved incident")} /></Table.Cell><Table.Cell class="px-3 py-4"><a class="font-bold text-wg-text no-underline hover:text-wg-text" href={`/monitorings/${incident.monitoring_id}`}>{incident.monitoring_name}</a></Table.Cell><Table.Cell class="px-3 py-4 text-wg-text-muted">{incident.affected_service}</Table.Cell><Table.Cell class="px-3 py-4 text-wg-text-muted">{dateTime(incident.down_at)}</Table.Cell><Table.Cell class="px-3 py-4 text-wg-text-muted">{dateTime(incident.up_at)}</Table.Cell><Table.Cell class="px-3 py-4 font-mono tabular-nums">{duration(incident)}</Table.Cell><Table.Cell class="px-3 py-4"><a class="font-semibold text-wg-text underline-offset-4 hover:underline focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" href={`/incidents/${encodeURIComponent(incident.id)}`}>{text("Incident details")}</a></Table.Cell></Table.Row>{/each}</Table.Body></Table.Root></div><div class="mt-5"><Pagination page={pagination.current_page} pages={pagination.last_page} href={paginationHref} /></div>{/if}
        </Card>
    </section>

    <section class="mt-6" aria-label="Incident metrics and trends">
        <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"><Card title="Incidents"><p class="text-3xl font-semibold font-mono tabular-nums">{formatNumber(analytics.metrics.total)}</p></Card><Card title="Resolved"><p class="text-3xl font-semibold font-mono tabular-nums">{formatNumber(analytics.metrics.resolved)}</p></Card><Card title="Open incidents"><p class="text-3xl font-semibold font-mono tabular-nums">{formatNumber(analytics.metrics.open)}</p></Card><Card title="Average MTTR"><p class="text-3xl font-semibold font-mono tabular-nums">{analytics.metrics.mttr_minutes === null ? "n/a" : `${formatNumber(analytics.metrics.mttr_minutes)} min`}</p></Card></dl>

        <div class="mt-6 grid gap-6 xl:grid-cols-[1.7fr_1fr]"><Card title="Incidents over time" description={`Last ${formatNumber(analytics.filters.days)} days`}>
            {#if analytics.metrics.total === 0}<EmptyDescription class="text-sm text-wg-text-muted">No incidents were recorded in the selected period.</EmptyDescription>{:else}<svg class="h-56 w-full overflow-visible text-wg-accent" viewBox="0 0 100 86" aria-hidden="true"><line class="stroke-wg-border" x1="0" y1="20" x2="100" y2="20" stroke-dasharray="1 2" /><line class="stroke-wg-border" x1="0" y1="49" x2="100" y2="49" stroke-dasharray="1 2" /><line class="stroke-wg-border" x1="0" y1="78" x2="100" y2="78" /><polyline class="fill-wg-accent/10 stroke-none" points={`0,78 ${trendPoints} 100,78`} /><polyline class="fill-none stroke-current" points={trendPoints} stroke-width="1.3" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" />{#each analytics.trend.points as point}<circle class="fill-current" cx={point.x} cy={point.y} r="1.5" />{/each}</svg><p class="sr-only">Incident counts from {analytics.trend.points[0]?.label} to {analytics.trend.points.at(-1)?.label}; {analytics.metrics.total} incidents in total.</p><details class="group mt-3 rounded-lg border border-wg-border p-3"><summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 font-semibold focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Show chart data</span><ChevronDownIcon class="size-4 transition-transform group-open:rotate-180" aria-hidden="true" /></summary><Table.Root class="mt-2"><Table.Header><Table.Row><Table.Head scope="col">Date</Table.Head><Table.Head scope="col">Incidents</Table.Head></Table.Row></Table.Header><Table.Body>{#each analytics.trend.points as point}<Table.Row><Table.Cell>{point.label}</Table.Cell><Table.Cell>{formatNumber(point.y)}</Table.Cell></Table.Row>{/each}</Table.Body></Table.Root></details><div class="mt-2 flex justify-between gap-2 text-xs text-wg-text-muted">{#each analytics.trend.points as point}<span>{point.label}</span>{/each}</div>{/if}
        </Card><Card title="Recurring services" description="Services with more than one incident in this period.">{#if analytics.repeat_services.length === 0}<EmptyDescription class="text-sm text-wg-text-muted">No recurring services in this period.</EmptyDescription>{:else}<dl class="divide-y divide-wg-border">{#each analytics.repeat_services as service}<div class="flex items-center justify-between gap-3 py-3 text-sm"><dt class="truncate text-wg-text-muted">{service.service}</dt><dd class="font-extrabold">{formatNumber(service.count)}</dd></div>{/each}</dl>{/if}</Card></div>

        <div class="mt-6 grid gap-4 md:grid-cols-3">{@render DistributionCard("By type", analytics.distributions.by_type)}{@render DistributionCard("By severity", analytics.distributions.by_severity)}{@render DistributionCard("By customer impact", analytics.distributions.by_impact)}</div>

    </section>
</PageContainer>

{#snippet DistributionCard(title: string, items: AnalyticsDistribution[])}
    <Card {title}>{#if items.length === 0}<EmptyDescription class="text-sm text-wg-text-muted">No incidents match the selected filters.</EmptyDescription>{:else}<dl class="divide-y divide-wg-border">{#each items as item}<div class="flex items-center justify-between gap-3 py-2 text-sm"><dt class="text-wg-text-muted">{item.label}</dt><dd class="font-extrabold">{formatNumber(item.count)}</dd></div>{/each}</dl>{/if}</Card>
{/snippet}
