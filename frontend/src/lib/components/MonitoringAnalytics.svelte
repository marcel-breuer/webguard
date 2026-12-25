<script lang="ts">
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import { EmptyDescription } from "#lib/components/ui/empty/index.ts";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import * as Tooltip from "#lib/components/ui/tooltip/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { page } from "$app/state";
    import { onMount, tick } from "svelte";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { formatDateTime, formatMonthYear, formatNumber, formatPercentage } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
    import type { MonitoringDetailData, MonitoringDetailMeta, RegionalConsensusSnapshot } from "#lib/api/monitoring.ts";
    import Button from "#lib/components/Button.svelte";
    import IncidentDiagnosisPanel from "#lib/components/IncidentDiagnosis.svelte";
    import Select from "#lib/components/Select.svelte";
    import AvailabilityRibbon from "#lib/components/AvailabilityRibbon.svelte";

    type Incident = MonitoringDetailData["incidents"][number];
    type RecentCheck = MonitoringDetailData["recent_checks"][number];
    type ConsensusLocation = NonNullable<RegionalConsensusSnapshot["locations"]>[number];
    type ResponseTimePeriod = 1 | 7 | 30;

    interface Props {
        detail: MonitoringDetailData;
        monitoringId: string;
        incidentsMeta: MonitoringDetailMeta["incidents"];
        recentChecksMeta: MonitoringDetailMeta["recent_checks"];
        uptimeCalendarMeta: MonitoringDetailMeta["uptime_calendar"];
        availabilityPoints: Array<"up" | "down" | "no-data">;
        locationLabels: Array<{ code: string; name: string }>;
    }

    let { detail, monitoringId, incidentsMeta, recentChecksMeta, uptimeCalendarMeta, availabilityPoints, locationLabels }: Props = $props();
    let incidents = $state<Incident[]>([]);
    let currentIncidentsMeta = $state<MonitoringDetailMeta["incidents"]>({ limit: 5, offset: 0, has_more: false, next_offset: null });
    let loadingIncidents = $state(false);
    let incidentsError = $state("");
    let acknowledgementError = $state("");
    let acknowledgingIncidentId = $state<string | null>(null);
    let checks = $state<RecentCheck[]>([]);
    let checksMeta = $state<MonitoringDetailMeta["recent_checks"]>({ limit: 5, has_more: false, next_offset: null });
    let loadingChecks = $state(false);
    let checksError = $state("");
    let responseTimes = $state<MonitoringDetailData["response_times"]>({
        data: [],
        aggregated: { avg: null, min: null, max: null },
    });
    let responseTimeDays = $state<ResponseTimePeriod>(1);
    let loadingResponseTimes = $state(false);
    let responseTimesError = $state("");
    let responseTimeCanvas = $state<HTMLCanvasElement | null>(null);
    let responseTimeChart: { destroy: () => void } | null = null;

    const points = $derived(responseTimes.data);
    const hasResponseTimeData = $derived(points.some((point) => point.avg !== null));
    let uptimeCalendar = $state<MonitoringDetailData["uptime_calendar"]>({});
    let loadingPreviousCalendarMonth = $state(false);
    let uptimeCalendarError = $state("");
    const calendarMonths = $derived(Object.entries(uptimeCalendar).sort(([left], [right]) => left.localeCompare(right)));
    let calendarCursor = $state<string | null>(null);
    const canLoadPreviousCalendarMonth = $derived(
        calendarCursor !== null
        && uptimeCalendarMeta.oldest_available_month !== null
        && calendarCursor > uptimeCalendarMeta.oldest_available_month,
    );

    $effect(() => {
        incidents = detail.incidents;
        currentIncidentsMeta = incidentsMeta;
        checks = detail.recent_checks;
        checksMeta = recentChecksMeta;
        responseTimes = detail.response_times;
        responseTimeDays = 1;
        uptimeCalendar = detail.uptime_calendar;
        calendarCursor = Object.keys(detail.uptime_calendar).sort()[0] ?? new Date().toISOString().slice(0, 7);
    });

    function timestamp(value: string | null): string {
        return formatDateTime(value, "—", {
            month: "2-digit", day: "2-digit", year: "numeric",
            hour: "2-digit", minute: "2-digit", second: "2-digit",
        });
    }

    function duration(incident: { down_at: string; up_at: string | null }): string {
        const end = incident.up_at ? new Date(incident.up_at) : new Date();
        const minutes = Math.max(0, Math.round((end.getTime() - new Date(incident.down_at).getTime()) / 60_000));
        return minutes >= 60 ? `${formatNumber(Math.floor(minutes / 60))}h ${formatNumber(minutes % 60)}m` : `${formatNumber(minutes)}m`;
    }

    function localized(template: string, replacements: Record<string, string | number> = {}): string {
        return Object.entries(replacements).reduce(
            (message, [key, value]) => message.replaceAll(":" + key, String(value)),
            translate(template, page.data.locale, page.data.messages),
        );
    }

    function locationEvidence(location: ConsensusLocation): string {
        if (location.availability === "stale") {
            return localized(":code — unavailable evidence (stale result; last checked :checked_at)", {
                code: location.code,
                checked_at: timestamp(location.checked_at),
            });
        }

        if (location.availability === "missing") {
            return localized(":code — unavailable evidence (no result received)", { code: location.code });
        }

        return localized(":code — :status · checked :checked_at", {
            code: location.code,
            status: localized(location.status === "up" ? "Up" : location.status === "down" ? "Down" : "Unknown"),
            checked_at: timestamp(location.checked_at),
        });
    }

    function locationStatus(location: ConsensusLocation): "up" | "down" | "unknown" {
        return location.availability === "reporting" ? location.status : "unknown";
    }

    function consensusStatusLabel(status: RegionalConsensusSnapshot["status"]): string {
        const labels: Record<RegionalConsensusSnapshot["status"], string> = {
            healthy: "Healthy",
            localized: "Localized degradation",
            regional: "Regional outage",
            global: "Global outage",
            unknown: "Awaiting consensus",
        };

        return localized(labels[status]);
    }

    function consensusExplanation(snapshot: RegionalConsensusSnapshot): string {
        const evidence = consensusEvidence(snapshot);

        return localized("Consensus is :classification: :failed_count of :reporting reporting locations failed; :required failures were required from :total selected locations.", {
            classification: consensusStatusLabel(snapshot.status),
            failed_count: evidence.affectedLocations.length,
            reporting: evidence.reportingLocations,
            required: evidence.requiredFailures,
            total: evidence.totalLocations,
        });
    }

    function consensusEvidence(snapshot: RegionalConsensusSnapshot) {
        const locations = snapshot.locations ?? [];
        const totalLocations = snapshot.total_locations ?? (locations.length > 0 ? locations.length : null);

        return {
            affectedLocations: snapshot.affected_locations ?? [],
            locations,
            reportingLocations: snapshot.reporting_locations ?? (locations.length > 0
                ? locations.filter((location) => location.status !== "unknown").length
                : "—"),
            requiredFailures: snapshot.required_failures ?? (totalLocations === null
                ? "—"
                : Math.floor(totalLocations / 2) + 1),
            totalLocations: totalLocations ?? "—",
        };
    }

    function statusTone(status: RecentCheck["status"]): string {
        return status === "up" ? "bg-wg-status-up text-wg-status-up-foreground" : status === "down" ? "bg-wg-status-down text-wg-status-down-foreground" : "bg-wg-status-degraded text-wg-status-degraded-foreground";
    }

    function timelineDotTone(status: RecentCheck["status"]): string {
        return status === "up"
            ? "border-wg-status-up bg-wg-status-up text-wg-status-up-foreground"
            : status === "down"
                ? "border-wg-status-down bg-wg-status-down text-wg-status-down-foreground"
                : "border-wg-status-degraded bg-wg-status-degraded text-wg-status-degraded-foreground";
    }

    function timelineConnectorTone(status: RecentCheck["status"]): string {
        return status === "up"
            ? "bg-wg-status-up"
            : status === "down"
                ? "bg-wg-status-down"
                : "bg-wg-status-degraded";
    }

    function uptimeTone(uptime: number | null): string {
        if (uptime === null) return "bg-wg-surface-muted";
        if (uptime >= 97.5) return "bg-wg-status-up-solid";
        if (uptime >= 90) return "bg-wg-status-degraded-solid";
        return "bg-wg-status-down-solid";
    }

    function calendarOffset(value: string): number[] {
        const day = new Date(value).getDay();
        return Array.from({ length: (day + 6) % 7 });
    }

    function calendarDayLabel(value: string): string {
        return formatDateTime(value, "—", {
            month: "short", day: "numeric", year: "numeric",
        });
    }

    function uptimePercentage(uptime: number | null): string {
        return uptime === null ? "No data" : formatPercentage(uptime);
    }

    function previousMonthRange(month: string): { startDate: string; endDate: string } {
        const year = Number(month.slice(0, 4));
        const monthNumber = Number(month.slice(5, 7));
        const previousMonthEnd = new Date(Date.UTC(year, monthNumber - 1, 0));
        const previousMonth = String(previousMonthEnd.getUTCMonth() + 1).padStart(2, "0");
        const previousYear = previousMonthEnd.getUTCFullYear();

        return {
            startDate: `${previousYear}-${previousMonth}-01`,
            endDate: previousMonthEnd.toISOString().slice(0, 10),
        };
    }

    function responseTimeAxisLabel(value: string): string {
        return formatDateTime(value, "—", responseTimeDays === 1
            ? { hour: "2-digit", minute: "2-digit" }
            : { day: "2-digit", month: "2-digit" });
    }

    async function loadPreviousCalendarMonth(): Promise<void> {
        if (loadingPreviousCalendarMonth || !canLoadPreviousCalendarMonth || calendarCursor === null) return;

        loadingPreviousCalendarMonth = true;
        uptimeCalendarError = "";
        const range = previousMonthRange(calendarCursor);

        try {
            const response = await fetch(
                `/api/monitorings/${encodeURIComponent(monitoringId)}/uptime-calendar?${new URLSearchParams({
                    start_date: range.startDate,
                    end_date: range.endDate,
                })}`,
                {
                    credentials: "same-origin",
                    headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
                },
            );

            if (!response.ok) {
                throw new FirstPartyApiError(response.status, await response.json().catch(() => ({})));
            }

            uptimeCalendar = { ...(await response.json() as MonitoringDetailData["uptime_calendar"]), ...uptimeCalendar };
            calendarCursor = range.startDate.slice(0, 7);
        } catch (error) {
            uptimeCalendarError = error instanceof FirstPartyApiError ? error.message : "Previous uptime data could not be loaded.";
        } finally {
            loadingPreviousCalendarMonth = false;
        }
    }

    function chartColor(name: string, fallback: string): string {
        return getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
    }

    function chartFontFamily(): string {
        return getComputedStyle(document.documentElement).getPropertyValue("--wg-font-mono").trim() || "ui-monospace, SFMono-Regular, monospace";
    }

    async function renderResponseTimeChart(): Promise<void> {
        const canvas = responseTimeCanvas;
        if (!canvas || !hasResponseTimeData) return;

        const { createLineChart } = await import("#lib/line-chart.ts");
        responseTimeChart?.destroy();

        const accent = chartColor("--wg-accent", "#7e22ce");
        const muted = chartColor("--wg-text-muted", "#64748b");
        const border = chartColor("--wg-border", "#d9e0ea");
        const fontFamily = chartFontFamily();

        responseTimeChart = createLineChart(canvas, {
            type: "line",
            data: {
                labels: points.map((point) => responseTimeAxisLabel(point.date)),
                datasets: [
                    { label: "Avg. Response Time", data: points.map((point) => point.avg), borderColor: accent, borderWidth: 2, pointRadius: 0, pointHoverRadius: 4, tension: 0.2, spanGaps: false },
                ],
            },
            options: {
                animation: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? false : undefined,
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: "index", intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: chartColor("--wg-text", "#1d1f2b"),
                        titleColor: "#ffffff",
                        bodyColor: "#ffffff",
                        padding: 12,
                        displayColors: true,
                        callbacks: {
                            title: (contexts) => timestamp(points[contexts[0]?.dataIndex]?.date ?? null),
                            label: (context) => context.parsed.y === null ? localized("No response-time data") : `${context.dataset.label}: ${formatNumber(Math.round(Number(context.parsed.y)))} ms`,
                        },
                    },
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { color: muted, maxTicksLimit: 6, font: { family: fontFamily, size: 11, weight: 600 } } },
                    y: { title: { display: true, text: "ms", color: muted, font: { family: fontFamily, size: 11, weight: 600 } }, grid: { color: border }, border: { display: false }, ticks: { color: muted, font: { family: fontFamily, size: 11, weight: 600 }, callback: (value) => formatNumber(Number(value)) } },
                },
            },
        });
    }

    $effect(() => {
        if (!responseTimeCanvas || !hasResponseTimeData) {
            responseTimeChart?.destroy();
            responseTimeChart = null;

            return;
        }

        void renderResponseTimeChart();
    });

    onMount(() => {
        const observer = new MutationObserver(() => void renderResponseTimeChart());
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ["class"] });

        return () => {
            observer.disconnect();
            responseTimeChart?.destroy();
        };
    });

    async function loadMoreChecks(): Promise<void> {
        if (loadingChecks || checksMeta.next_offset === null) return;

        loadingChecks = true;
        checksError = "";

        try {
            const payload = await requestFirstPartyApi<MonitoringDetailData, MonitoringDetailMeta>(
                `/api/monitorings/${encodeURIComponent(monitoringId)}/detail-data?checks_offset=${checksMeta.next_offset}`,
            );
            checks = [...checks, ...payload.data.recent_checks];
            checksMeta = payload.meta?.recent_checks ?? { ...checksMeta, has_more: false, next_offset: null };
        } catch (error) {
            checksError = error instanceof FirstPartyApiError ? error.message : "Additional checks could not be loaded.";
        } finally {
            loadingChecks = false;
        }
    }

    async function changeResponseTimePeriod(value: string | string[]): Promise<void> {
        const requestedDays = Number(value) as ResponseTimePeriod;
        if (loadingResponseTimes || requestedDays === responseTimeDays) return;

        loadingResponseTimes = true;
        responseTimesError = "";

        try {
            const payload = await requestFirstPartyApi<MonitoringDetailData, MonitoringDetailMeta>(
                `/api/monitorings/${encodeURIComponent(monitoringId)}/detail-data?response_time_days=${requestedDays}`,
            );
            responseTimes = payload.data.response_times;
            responseTimeDays = payload.meta?.response_times?.days ?? requestedDays;
            await tick();
            await renderResponseTimeChart();
        } catch (error) {
            responseTimesError = error instanceof FirstPartyApiError ? error.message : "Response-time data could not be loaded.";
        } finally {
            loadingResponseTimes = false;
        }
    }

    async function loadMoreIncidents(): Promise<void> {
        if (loadingIncidents || currentIncidentsMeta.next_offset === null) return;

        loadingIncidents = true;
        incidentsError = "";

        try {
            const payload = await requestFirstPartyApi<MonitoringDetailData, MonitoringDetailMeta>(
                `/api/monitorings/${encodeURIComponent(monitoringId)}/detail-data?incident_offset=${currentIncidentsMeta.next_offset}`,
            );
            incidents = [...incidents, ...payload.data.incidents];
            currentIncidentsMeta = payload.meta?.incidents ?? { ...currentIncidentsMeta, has_more: false, next_offset: null };
        } catch (error) {
            incidentsError = error instanceof FirstPartyApiError ? error.message : "Additional incidents could not be loaded.";
        } finally {
            loadingIncidents = false;
        }
    }

    async function acknowledgeIncident(incidentId: string): Promise<void> {
        if (acknowledgingIncidentId !== null) return;
        acknowledgingIncidentId = incidentId;
        acknowledgementError = "";
        try {
            await requestFirstPartyApi(`/api/incidents/${encodeURIComponent(incidentId)}/acknowledge`, { method: "POST" });
            const payload = await requestFirstPartyApi<MonitoringDetailData, MonitoringDetailMeta>(
                `/api/monitorings/${encodeURIComponent(monitoringId)}/detail-data?incident_offset=0`,
            );
            incidents = payload.data.incidents;
            currentIncidentsMeta = payload.meta?.incidents ?? currentIncidentsMeta;
        } catch (error) {
            acknowledgementError = error instanceof FirstPartyApiError ? error.message : localized("The incident could not be acknowledged.");
        } finally {
            acknowledgingIncidentId = null;
        }
    }
</script>

<section class="mt-5" aria-labelledby="response-time-heading">
    <div class="flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between"><h2 id="response-time-heading" class="shrink-0 text-2xl font-extrabold">Response Time</h2><Select width="compact" density="compact" value={String(responseTimeDays)} onchange={(event) => changeResponseTimePeriod(event.currentTarget.value)} disabled={loadingResponseTimes} class="font-semibold text-wg-text-muted" aria-label="Response time period"><option value="1">Daily</option><option value="7">Weekly</option><option value="30">Monthly</option></Select></div>
    <Surface role="article" class="mt-3 p-4 sm:p-6">
        {#if hasResponseTimeData}
            <div class="h-64 sm:h-72" aria-hidden="true"><canvas bind:this={responseTimeCanvas}></canvas></div>
            {#if responseTimeDays === 1}<AvailabilityRibbon class="mt-3" points={availabilityPoints} ariaLabel={localized("Last 24 hours availability")} />{/if}
            <details class="group mt-3 rounded-lg border border-wg-border p-3">
                <summary class="flex min-h-10 cursor-pointer list-none items-center justify-between gap-3 rounded-md px-1 font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Show chart data</span><ChevronDownIcon class="size-4 shrink-0 transition-transform group-open:rotate-180" aria-hidden="true" /></summary>
                <p class="sr-only">Average response time {points.length > 1 && (points.at(-1)?.avg ?? 0) > (points[0]?.avg ?? 0) ? "increased" : "decreased or stayed level"} over the selected period. Minimum {responseTimes.aggregated.min === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.min))} milliseconds, average {responseTimes.aggregated.avg === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.avg))} milliseconds, maximum {responseTimes.aggregated.max === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.max))} milliseconds.</p>
                <table class="mt-3 w-full text-left text-sm"><caption class="sr-only">Response time chart data, milliseconds</caption><thead><tr><th scope="col">Time</th><th scope="col">Minimum</th><th scope="col">Average</th><th scope="col">Maximum</th></tr></thead><tbody>{#each points as point}<tr><th scope="row">{timestamp(point.date)}</th><td>{point.min === null ? "—" : formatNumber(Math.round(point.min))}</td><td>{point.avg === null ? "—" : formatNumber(Math.round(point.avg))}</td><td>{point.max === null ? "—" : formatNumber(Math.round(point.max))}</td></tr>{/each}</tbody></table>
            </details>
            <p class="mt-3 text-right text-xs text-wg-text-muted">{localized("Min. :value ms", { value: responseTimes.aggregated.min === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.min)) })}<span class="px-2">·</span>{localized("Avg. :value ms", { value: responseTimes.aggregated.avg === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.avg)) })}<span class="px-2">·</span>{localized("Max. :value ms", { value: responseTimes.aggregated.max === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.max)) })}</p>
        {:else}<p class="text-sm leading-6 text-wg-text-muted">{loadingResponseTimes ? "Loading response-time data…" : "Response-time data will appear after the monitoring collects results."}</p>{/if}
    </Surface>
    {#if responseTimesError}<Alert variant="destructive" class="mt-3 text-sm font-bold">{responseTimesError}</Alert>{/if}
</section>

<section class="mt-4 grid gap-4 lg:grid-cols-2" aria-label={localized("Location status and recent events")}>
    <Surface as="section" class="p-4 sm:p-5" aria-labelledby="location-status-heading">
        <h2 id="location-status-heading" class="text-base font-semibold">{localized("Location status")}</h2>
        {#if detail.current_check.regional_consensus?.locations?.length}
            <ul class="mt-2 divide-y divide-wg-border">
                {#each detail.current_check.regional_consensus.locations as location (location.code)}
                    <li class="flex min-h-9 items-center justify-between gap-3 py-2 text-sm">
                        <span class="min-w-0 truncate">{locationLabels.find((item) => item.code === location.code)?.name ?? location.code}</span>
                        <span class="flex shrink-0 items-center gap-2 text-wg-text-muted">
                            <span class={`size-2 rounded-full ${locationStatus(location) === "up" ? "bg-wg-status-up-solid" : locationStatus(location) === "down" ? "bg-wg-status-down-solid" : "bg-wg-surface-muted"}`} aria-hidden="true"></span>
                            {localized(locationStatus(location) === "up" ? "Up" : locationStatus(location) === "down" ? "Down" : "Unknown")}
                        </span>
                    </li>
                {/each}
            </ul>
        {:else}
            <p class="mt-2 text-sm text-wg-text-muted">{localized("No location status data available.")}</p>
        {/if}
    </Surface>
    <Surface as="section" class="p-4 sm:p-5" aria-labelledby="recent-events-heading">
        <h2 id="recent-events-heading" class="text-base font-semibold">{localized("Recent events")}</h2>
        {#if incidents.length > 0}
            <ul class="mt-2 divide-y divide-wg-border">
                {#each incidents.slice(0, 4) as incident (incident.id)}
                    <li class="flex min-h-9 items-center justify-between gap-3 py-2 text-sm">
                        <span class="flex min-w-0 items-center gap-2">
                            <span class={`size-2 shrink-0 rounded-full ${incident.up_at ? "bg-wg-status-up-solid" : "bg-wg-status-down-solid"}`} aria-hidden="true"></span>
                            <span class="truncate">{localized(incident.up_at ? "Recovered" : "Active incident")}</span>
                        </span>
                        <time class="shrink-0 font-mono text-xs tabular-nums text-wg-text-muted" datetime={incident.up_at ?? incident.down_at}>{timestamp(incident.up_at ?? incident.down_at)}</time>
                    </li>
                {/each}
            </ul>
        {:else}
            <p class="mt-2 text-sm text-wg-text-muted">{localized("No recent events.")}</p>
        {/if}
    </Surface>
</section>

<section class="mt-7" aria-labelledby="uptime-calendar-heading">
    <h2 id="uptime-calendar-heading" class="text-2xl font-extrabold">Uptime Calendar</h2>
    {#if canLoadPreviousCalendarMonth}
        <div class="mt-3 flex justify-start">
            <Button
                variant="secondary"
                class="size-11 px-0"
                loading={loadingPreviousCalendarMonth}
                onclick={loadPreviousCalendarMonth}
                aria-label="Load previous month"
                title="Load previous month"
            >
                <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="m12.5 15-5-5 5-5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </Button>
        </div>
    {/if}
    {#if calendarMonths.length > 0}
        <Tooltip.Provider>
            <div class="mt-3 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {#each calendarMonths as [month, value]}
                    <Surface role="article" class="w-full p-6">
                        <div class="flex items-baseline gap-2"><h3 class="text-lg font-extrabold">{formatMonthYear(new Date(`${month}-01T00:00:00`))}</h3><span class="text-xs font-bold text-wg-text-muted">({value.monthly_average_uptime === null ? "—" : formatPercentage(value.monthly_average_uptime)})</span></div>
                        <div class="mt-4 grid grid-cols-7 gap-1.5 text-center text-[0.625rem] text-wg-text-muted" aria-hidden="true"><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span><span>Sun</span></div>
                        <div class="mt-2 grid grid-cols-7 gap-1.5" aria-label={`Availability for ${month}`}>
                            {#each calendarOffset(value.days[0]?.date ?? "") as _}
                                <span class="aspect-square"></span>
                            {/each}
                            {#each value.days as day}
                                <Tooltip.Root>
                                    <Tooltip.Trigger
                                        class={`relative aspect-square rounded-[0.2rem] ${uptimeTone(day.uptime_percentage)} focus-visible:z-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus`}
                                    >
                                        <span class="sr-only">{calendarDayLabel(day.date)} · {uptimePercentage(day.uptime_percentage)} <span>Uptime</span></span>
                                    </Tooltip.Trigger>
                                    <Tooltip.Content portalProps={{ to: "#localized-app" }} sideOffset={8} class="flex-col gap-0.5 text-center font-bold">
                                        <span>{calendarDayLabel(day.date)}</span>
                                        <span class="text-sm">{uptimePercentage(day.uptime_percentage)} <span>Uptime</span></span>
                                    </Tooltip.Content>
                                </Tooltip.Root>
                            {/each}
                        </div>
                    </Surface>
                {/each}
            </div>
        </Tooltip.Provider>
    {:else}<p class="mt-3 text-sm leading-6 text-wg-text-muted">Daily availability will appear after a full monitoring day.</p>{/if}
    {#if uptimeCalendarError}<Alert variant="destructive" class="mt-3 text-sm font-bold">{uptimeCalendarError}</Alert>{/if}
    <Surface role="article" class="mt-4 px-4 py-4 sm:px-6"><div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-xs text-wg-text-muted"><span class="inline-flex items-center gap-2"><span class="size-3 rounded-sm bg-wg-status-up-solid"></span>≥ 97.5 %</span><span class="inline-flex items-center gap-2"><span class="size-3 rounded-sm bg-wg-status-degraded-solid"></span>≥ 90 % and &lt; 97.5 %</span><span class="inline-flex items-center gap-2"><span class="size-3 rounded-sm bg-wg-status-down-solid"></span>&lt; 90 %</span><span class="inline-flex items-center gap-2"><span class="size-3 rounded-sm bg-wg-surface-muted"></span>N/A</span></div></Surface>
</section>

<section class="mt-7" aria-labelledby="incidents-heading">
    <h2 id="incidents-heading" class="text-2xl font-extrabold">Incidents</h2>
    {#if incidents.length > 0}
        <ul class="mt-3 grid gap-3 p-0">
            {#each incidents as incident}
                <li class="list-none">
                    <Surface class="p-4">
                        <p class="font-bold">{incident.up_at ? "Resolved incident" : "Open incident"}</p>
                        <p class="mt-1 text-sm text-wg-text-muted">{timestamp(incident.down_at)} · {duration(incident)}</p>
                        {#if incident.acknowledgement.acknowledged_at}<p class="mt-2 text-sm text-wg-text-muted">{localized("Acknowledged by :name", { name: incident.acknowledgement.acknowledged_by ?? localized("a team member") })}</p>
                        {:else if !incident.up_at}<p class="mt-2 text-sm text-wg-text-muted">{localized("Waiting for acknowledgement")}</p>{/if}
                        {#if incident.escalation.step_count > 0}<p class="mt-1 text-sm text-wg-text-muted">{localized("Escalation step :step of :total", { step: incident.escalation.step, total: incident.escalation.step_count })}{#if incident.escalation.next_at} · {localized("Next at :time", { time: timestamp(incident.escalation.next_at) })}{/if}</p>{/if}
                        {#if incident.acknowledgement.can_acknowledge}<Button class="mt-3" type="button" disabled={acknowledgingIncidentId !== null} aria-busy={acknowledgingIncidentId === incident.id} onclick={() => void acknowledgeIncident(incident.id)}>{localized(acknowledgingIncidentId === incident.id ? "Acknowledging…" : "Acknowledge incident")}</Button>{/if}
                        <a class="mt-2 inline-flex text-sm font-semibold text-wg-text underline-offset-4 hover:underline" href={`/incidents/${encodeURIComponent(incident.id)}`}>{localized("Incident details")}</a>
                        {#if incident.diagnosis || !incident.up_at}
                            <IncidentDiagnosisPanel incidentId={incident.id} diagnosis={incident.diagnosis} />
                        {/if}
                        {#if incident.consensus_snapshot}
                            {@const consensus = incident.consensus_snapshot}
                            {@const evidence = consensusEvidence(consensus)}
                            <Surface variant="inset" class="mt-4 rounded-xl border border-wg-border bg-wg-surface-muted/40 shadow-none p-4">
                                <h3 class="font-bold">Decision evidence</h3>
                                <p class="mt-2 text-sm leading-6 text-wg-text-muted">
                                    {localized("Incident opened as :classification because :failed_count of :reporting fresh results failed; :required failures were required from :total selected locations.", {
                                        classification: localized(consensus.status === "global" ? "Global outage" : "Regional outage"),
                                        failed_count: evidence.affectedLocations.length,
                                        reporting: evidence.reportingLocations,
                                        required: evidence.requiredFailures,
                                        total: evidence.totalLocations,
                                    })}
                                </p>
                                <p class="mt-3 text-sm"><span class="font-semibold">Failed locations:</span> {evidence.affectedLocations.join(", ") || "—"}</p>
                                <p class="mt-3 text-sm font-semibold">Location evidence</p>
                                <ul class="mt-1 grid gap-1 pl-5 text-sm text-wg-text-muted">
                                    {#each evidence.locations as location (location.code)}
                                        <li>{locationEvidence(location)}</li>
                                    {/each}
                                </ul>
                        </Surface>
                    {/if}
                    </Surface>
                </li>
            {/each}
        </ul>
    {:else}
        <EmptyDescription class="mt-3 text-sm text-wg-text-muted">No incidents recorded in this period.</EmptyDescription>
    {/if}
    {#if incidentsError}<Alert variant="destructive" class="mt-3 text-sm font-bold">{incidentsError}</Alert>{/if}
    {#if acknowledgementError}<Alert variant="destructive" class="mt-3 text-sm font-bold">{acknowledgementError}</Alert>{/if}
    {#if currentIncidentsMeta.has_more}<div class="mt-5 flex justify-center"><Button variant="secondary" loading={loadingIncidents} onclick={loadMoreIncidents}>Load more</Button></div>{/if}
</section>

{#if detail.current_check.regional_consensus}
    {@const consensus = detail.current_check.regional_consensus}
    {@const evidence = consensusEvidence(consensus)}
    <Surface as="section" class="mt-7 p-4 sm:p-6" aria-labelledby="regional-consensus-heading">
        <h2 id="regional-consensus-heading" class="text-2xl font-extrabold">Current regional consensus</h2>
        <p class="mt-2 text-sm leading-6 text-wg-text-muted">{consensusExplanation(consensus)}</p>
        <p class="mt-3 text-sm"><span class="font-semibold">Failed locations:</span> {evidence.affectedLocations.join(", ") || "None"}</p>
        <p class="mt-3 text-sm font-semibold">Location evidence</p>
        <ul class="mt-1 grid gap-1 pl-5 text-sm text-wg-text-muted">
            {#each evidence.locations as location (location.code)}
                <li>{locationEvidence(location)}</li>
            {/each}
        </ul>
    </Surface>
{/if}

<section class="mt-7" aria-labelledby="recent-checks-heading">
    <div><h2 id="recent-checks-heading" class="text-2xl font-extrabold">Recent Checks</h2><p class="mt-1 text-sm text-wg-text-muted">{formatNumber(checks.length)} loaded checks · Live and archived data</p></div>
    {#if checks.length > 0}
        <Surface class="relative mt-3 overflow-hidden">
            {#each checks as check, index (check.id)}
                <article class="relative z-10 grid grid-cols-[1.25rem_minmax(0,1fr)] gap-x-3 gap-y-3 px-4 py-4 transition-colors hover:bg-wg-surface-muted/50 sm:grid-cols-[1.5rem_minmax(11rem,0.9fr)_minmax(0,1.6fr)_auto] sm:items-center sm:gap-4 sm:px-5 sm:py-5">
                    {#if index < checks.length - 1}<span class={`pointer-events-none absolute top-[1.625rem] bottom-[-1.625rem] left-[1.625rem] z-[-1] w-px sm:left-8 ${timelineConnectorTone(check.status)}`} aria-hidden="true"></span>{/if}
                    <div class="row-span-3 flex justify-center pt-0.5 sm:row-span-1 sm:pt-0"><span class={`grid size-5 shrink-0 place-items-center rounded-full border ${timelineDotTone(check.status)}`} aria-label={check.status}>{#if check.status === "unknown"}<span class="text-xs font-extrabold" aria-hidden="true">!</span>{:else}<svg class="size-3" viewBox="0 0 16 16" aria-hidden="true"><path fill="currentColor" d={check.status === "up" ? "M6.35 11.15 2.9 7.7l1.05-1.05 2.4 2.4 5.7-5.7L13.1 4.4z" : "m4.05 3 3.95 3.95L11.95 3 13 4.05 9.05 8 13 11.95 11.95 13 8 9.05 4.05 13 3 11.95 6.95 8 3 4.05z"} /></svg>{/if}</span></div>
                    <div class="min-w-0"><p class="text-sm font-extrabold">{timestamp(check.checked_at)}</p><p class="mt-1 text-xs text-wg-text-muted">{check.source === "live" ? "Live" : "Archived"}</p></div>
                    <dl class="col-start-2 mt-0 grid min-w-0 grid-cols-2 gap-x-4 gap-y-3 text-sm sm:col-start-auto sm:grid-cols-3 sm:gap-x-5"><div><dt class="text-xs font-medium text-wg-text-muted">Status code</dt><dd class="mt-1 font-semibold tabular-nums">{check.http_status_code ?? "—"}</dd></div><div><dt class="text-xs font-medium text-wg-text-muted">Response time</dt><dd class="mt-1 font-semibold tabular-nums text-wg-text">{check.response_time === null ? "—" : `${formatNumber(Math.round(check.response_time))} ms`}</dd></div><div><dt class="text-xs font-medium text-wg-text-muted">Raw status</dt><dd class="mt-1 font-semibold">{check.status}</dd></div></dl>
                    <Badge variant="outline" class={`col-start-2 mt-0 inline-flex w-fit max-w-full items-center justify-self-start whitespace-nowrap rounded-lg px-2.5 py-1 text-xs font-medium sm:col-start-auto sm:justify-self-end ${statusTone(check.status)}`}>{check.status === "up" ? "Successful" : check.status}</Badge>
                </article>
            {/each}
        </Surface>
        {#if checksError}<Alert variant="destructive" class="mt-3 text-sm font-bold">{checksError}</Alert>{/if}
        {#if checksMeta.has_more}<div class="mt-5 flex justify-center"><Button variant="secondary" loading={loadingChecks} onclick={loadMoreChecks}>Load more</Button></div>{/if}
    {:else}<EmptyDescription class="mt-3 text-sm text-wg-text-muted">No checks have been recorded yet.</EmptyDescription>{/if}
</section>
