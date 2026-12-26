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
    import type { AvailabilityState } from "#lib/availability.ts";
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
        availabilityPoints: AvailabilityState[];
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
    const calendarWeekdays = $derived(Array.from({ length: 7 }, (_, index) => new Intl.DateTimeFormat(page.data.formatLocale ?? page.data.locale, { weekday: "short", timeZone: "UTC" }).format(new Date(Date.UTC(2024, 0, index + 1)))));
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
            month: "short", day: "numeric", year: "numeric",
            hour: "numeric", minute: "2-digit",
        });
    }

    function duration(incident: { down_at: string; up_at: string | null }): string {
        const end = incident.up_at ? new Date(incident.up_at) : new Date();
        const minutes = Math.max(0, Math.round((end.getTime() - new Date(incident.down_at).getTime()) / 60_000));
        return minutes >= 60
            ? localized(":hours h :minutes min", { hours: formatNumber(Math.floor(minutes / 60)), minutes: formatNumber(minutes % 60) })
            : localized(":minutes min", { minutes: formatNumber(minutes) });
    }

    function localized(template: string, replacements: Record<string, string | number> = {}): string {
        return Object.entries(replacements).reduce(
            (message, [key, value]) => message.replaceAll(":" + key, String(value)),
            translate(template, page.data.locale, page.data.messages),
        );
    }

    function locationName(code: string): string {
        return locationLabels.find((location) => location.code === code)?.name ?? code;
    }

    function locationResult(location: ConsensusLocation): string {
        if (location.availability === "stale") return localized("Stale result");
        if (location.availability === "missing") return localized("No result");

        return localized(location.status === "up" ? "Up" : location.status === "down" ? "Down" : "Unknown");
    }

    function locationStatus(location: ConsensusLocation): "up" | "down" | "unknown" {
        return location.availability === "reporting" ? location.status : "unknown";
    }

    const hasCurrentLocationResult = $derived(Boolean(detail.current_check.regional_consensus?.locations?.some((location) => locationStatus(location) !== "unknown")));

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
        const day = new Date(value).getUTCDay();
        return Array.from({ length: (day + 6) % 7 });
    }

    function calendarDayLabel(value: string): string {
        return formatDateTime(value, "—", {
            month: "short", day: "numeric", year: "numeric",
        });
    }

    function uptimePercentage(uptime: number | null): string {
        return uptime === null ? localized("No data") : formatPercentage(uptime);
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
        const surface = chartColor("--wg-surface", "#ffffff");
        const foreground = chartColor("--wg-text", "#13141d");
        const muted = chartColor("--wg-text-muted", "#64748b");
        const border = chartColor("--wg-border", "#d9e0ea");
        const fontFamily = chartFontFamily();

        responseTimeChart = createLineChart(canvas, {
            type: "line",
            data: {
                labels: points.map((point) => responseTimeAxisLabel(point.date)),
                datasets: [
                    {
                        label: localized("Average response time"),
                        data: points.map((point) => point.avg),
                        borderColor: accent,
                        borderWidth: 2,
                        pointRadius: (context) => context.dataIndex === points.length - 1 ? 4 : 0,
                        pointHoverRadius: 4,
                        pointBorderColor: accent,
                        pointBorderWidth: 2,
                        pointBackgroundColor: surface,
                        tension: 0.2,
                        spanGaps: false,
                        fill: { target: "origin" },
                        backgroundColor: ({ chart }) => {
                            const { ctx, chartArea } = chart;
                            if (!chartArea) return `${accent}1f`;

                            const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                            gradient.addColorStop(0, `${accent}1f`);
                            gradient.addColorStop(1, `${accent}00`);

                            return gradient;
                        },
                    },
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
                        backgroundColor: surface,
                        titleColor: foreground,
                        bodyColor: foreground,
                        borderColor: border,
                        borderWidth: 1,
                        cornerRadius: 8,
                        caretPadding: 8,
                        padding: 12,
                        displayColors: false,
                        titleFont: { family: fontFamily, size: 12, weight: 600 },
                        bodyFont: { family: fontFamily, size: 12, weight: 500 },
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

{#if detail.type_results.type !== "domain_expiration" && (detail.type_results.type !== "heartbeat" || detail.response_times.data.some((point) => point.avg !== null))}
<section class="mt-5" aria-labelledby="response-time-heading">
    <div class="flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between"><h2 id="response-time-heading" class="shrink-0 text-lg font-semibold">{localized("Response time")}</h2><div class="w-40 shrink-0"><Select width="full" density="compact" value={String(responseTimeDays)} onchange={(event) => changeResponseTimePeriod(event.currentTarget.value)} disabled={loadingResponseTimes} class="font-semibold text-wg-text-muted" aria-label={localized("Response time period")}><option value="1">{localized("24 hours")}</option><option value="7">{localized("Last 7 days")}</option><option value="30">{localized("Last 30 days")}</option></Select></div></div>
    <Surface role="article" class="mt-3 p-4 sm:p-6">
        {#if hasResponseTimeData}
            <div class="h-64 sm:h-72" aria-hidden="true"><canvas bind:this={responseTimeCanvas}></canvas></div>
            {#if responseTimeDays === 1}
                <div class="mt-3">
                    <p class="text-xs font-medium text-wg-text-muted">{localized("Availability · last 24 hours")}</p>
                    <AvailabilityRibbon class="mt-1" points={availabilityPoints} ariaLabel={localized("Last 24 hours availability")} />
                    <div class="mt-1 flex justify-between font-mono text-[0.625rem] tabular-nums text-wg-text-muted"><span>{localized("24 hours ago")}</span><span>{localized("Now")}</span></div>
                </div>
            {/if}
            <details class="group mt-3 rounded-lg border border-wg-border p-3">
                <summary class="flex min-h-10 cursor-pointer list-none items-center justify-between gap-3 rounded-md px-1 font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>{localized("Show chart data")}</span><ChevronDownIcon class="size-4 shrink-0 transition-transform group-open:rotate-180" aria-hidden="true" /></summary>
                <p class="sr-only">{localized("Average response time summary: minimum :minimum ms, average :average ms, maximum :maximum ms.", { minimum: responseTimes.aggregated.min === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.min)), average: responseTimes.aggregated.avg === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.avg)), maximum: responseTimes.aggregated.max === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.max)) })}</p>
                <table class="mt-3 w-full text-left text-sm tabular-nums [&_td]:py-1.5 [&_th]:py-1.5 [&_th]:font-medium [&_tbody_tr]:border-t [&_tbody_tr]:border-wg-border"><caption class="sr-only">{localized("Response time chart data, milliseconds")}</caption><thead><tr><th scope="col">{localized("Time")}</th><th scope="col">{localized("Minimum")}</th><th scope="col">{localized("Average")}</th><th scope="col">{localized("Maximum")}</th></tr></thead><tbody>{#each points as point}<tr><th scope="row">{timestamp(point.date)}</th><td>{point.min === null ? "—" : formatNumber(Math.round(point.min))}</td><td>{point.avg === null ? "—" : formatNumber(Math.round(point.avg))}</td><td>{point.max === null ? "—" : formatNumber(Math.round(point.max))}</td></tr>{/each}</tbody></table>
            </details>
            <p class="mt-3 text-right text-xs text-wg-text-muted">{localized("Min. :value ms", { value: responseTimes.aggregated.min === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.min)) })}<span class="px-2">·</span>{localized("Avg. :value ms", { value: responseTimes.aggregated.avg === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.avg)) })}<span class="px-2">·</span>{localized("Max. :value ms", { value: responseTimes.aggregated.max === null ? "—" : formatNumber(Math.round(responseTimes.aggregated.max)) })}</p>
        {:else}<p class="text-sm leading-6 text-wg-text-muted">{loadingResponseTimes ? localized("Loading response-time data…") : localized("Response-time data will appear after the monitoring collects results.")}</p>{/if}
    </Surface>
    {#if responseTimesError}<Alert variant="destructive" class="mt-3 text-sm font-bold">{responseTimesError}</Alert>{/if}
</section>
{/if}

<section class="mt-4 grid gap-4 lg:grid-cols-2" aria-label={localized("Location status and recent events")}>
    <Surface as="section" class="p-4 sm:p-5" aria-labelledby="location-status-heading">
        <h2 id="location-status-heading" class="text-base font-semibold">{localized("Location status")}</h2>
        {#if detail.current_check.regional_consensus?.locations?.length && hasCurrentLocationResult}
            <ul class="mt-2 divide-y divide-wg-border">
                {#each detail.current_check.regional_consensus.locations as location (location.code)}
                    <li class="flex min-h-9 items-center justify-between gap-3 py-2 text-sm">
                        <span class="min-w-0 truncate">{locationName(location.code)}</span>
                        <span class="flex shrink-0 items-center gap-2 text-wg-text-muted">
                            <span class={`size-2 rounded-full ${locationStatus(location) === "up" ? "bg-wg-status-up-solid" : locationStatus(location) === "down" ? "bg-wg-status-down-solid" : "bg-wg-surface-muted"}`} aria-hidden="true"></span>
                            {localized(locationStatus(location) === "up" ? "Up" : locationStatus(location) === "down" ? "Down" : "Unknown")}
                        </span>
                    </li>
                {/each}
            </ul>
        {:else}
            <p class="mt-2 text-sm text-wg-text-muted">{localized("No current location results are available.")}</p>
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
    <div class="flex items-center justify-between gap-3">
        <h2 id="uptime-calendar-heading" class="text-lg font-semibold">{localized("Uptime calendar")}</h2>
        {#if canLoadPreviousCalendarMonth}
            <Button variant="secondary" class="size-8 px-0" loading={loadingPreviousCalendarMonth} onclick={loadPreviousCalendarMonth} aria-label={localized("Load previous month")} title={localized("Load previous month")}>
                <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12.5 15-5-5 5-5" stroke-linecap="round" stroke-linejoin="round" /></svg>
            </Button>
        {/if}
    </div>
    {#if calendarMonths.length > 0}
        <Tooltip.Provider>
            <Surface class="mt-2 p-3 sm:p-4">
                <div class="grid grid-cols-2 gap-x-3 gap-y-4 xl:grid-cols-4">
                {#each calendarMonths as [month, value]}
                    <section class="min-w-0" aria-label={localized("Availability for :month", { month: formatMonthYear(new Date(`${month}-01T00:00:00`)) })}>
                        <div class="flex min-w-0 items-baseline justify-between gap-1"><h3 class="truncate text-xs font-semibold">{formatMonthYear(new Date(`${month}-01T00:00:00`))}</h3><span class="shrink-0 font-mono text-[0.625rem] tabular-nums text-wg-text-muted">{value.monthly_average_uptime === null ? "—" : formatPercentage(value.monthly_average_uptime)}</span></div>
                        <div class="mx-auto mt-2 grid max-w-40 grid-cols-7 gap-0.5 text-center text-[0.5rem] text-wg-text-muted" aria-hidden="true">{#each calendarWeekdays as weekday}<span>{weekday}</span>{/each}</div>
                        <div class="mx-auto mt-1 grid max-w-40 grid-cols-7 gap-0.5">
                            {#each calendarOffset(value.days[0]?.date ?? "") as _}
                                <span></span>
                            {/each}
                            {#each value.days as day}
                                <Tooltip.Root>
                                    <Tooltip.Trigger
                                        class={`relative aspect-square min-h-0! w-full min-w-0! rounded-[2px] ${uptimeTone(day.uptime_percentage)} focus-visible:z-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus`}
                                    >
                                        <span class="sr-only">{localized(":date · :percentage uptime", { date: calendarDayLabel(day.date), percentage: uptimePercentage(day.uptime_percentage) })}</span>
                                    </Tooltip.Trigger>
                                    <Tooltip.Content portalProps={{ to: "#localized-app" }} sideOffset={8} class="flex-col gap-0.5 text-center font-bold">
                                        <span>{calendarDayLabel(day.date)}</span>
                                        <span class="text-sm">{uptimePercentage(day.uptime_percentage)} {localized("Uptime")}</span>
                                    </Tooltip.Content>
                                </Tooltip.Root>
                            {/each}
                        </div>
                    </section>
                {/each}
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-wg-border pt-3 text-[0.625rem] text-wg-text-muted">
                    <span class="inline-flex items-center gap-1"><span class="size-2 rounded-sm bg-wg-status-up-solid"></span>≥ 97.5%</span>
                    <span class="inline-flex items-center gap-1"><span class="size-2 rounded-sm bg-wg-status-degraded-solid"></span>≥ 90%</span>
                    <span class="inline-flex items-center gap-1"><span class="size-2 rounded-sm bg-wg-status-down-solid"></span>&lt; 90%</span>
                    <span class="inline-flex items-center gap-1"><span class="size-2 rounded-sm bg-wg-surface-muted"></span>{localized("No data")}</span>
                </div>
            </Surface>
        </Tooltip.Provider>
    {:else}<p class="mt-2 text-sm leading-6 text-wg-text-muted">{localized("Daily availability will appear after a full monitoring day.")}</p>{/if}
    {#if uptimeCalendarError}<Alert variant="destructive" class="mt-3 text-sm font-bold">{uptimeCalendarError}</Alert>{/if}
</section>

<section class="mt-7" aria-labelledby="incidents-heading">
    <h2 id="incidents-heading" class="text-lg font-semibold">{localized("Incidents")}</h2>
    {#if incidents.length > 0}
        <ul class="mt-2 divide-y divide-wg-border">
            {#each incidents as incident (incident.id)}
                <li class="py-3">
                    <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center sm:gap-4">
                        <div class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1">
                            <span class={`size-2 shrink-0 rounded-full ${incident.up_at ? "bg-wg-status-up-solid" : "bg-wg-status-down-solid"}`} aria-hidden="true"></span>
                            <span class="font-medium">{localized(incident.up_at ? "Resolved incident" : "Open incident")}</span>
                            <time class="font-mono text-xs tabular-nums text-wg-text-muted" datetime={incident.down_at}>{timestamp(incident.down_at)}</time>
                            <span class="font-mono text-xs tabular-nums text-wg-text-muted">{duration(incident)}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            {#if incident.acknowledgement.can_acknowledge}<Button type="button" variant="secondary" class="min-h-8 px-3 text-xs" disabled={acknowledgingIncidentId !== null} aria-busy={acknowledgingIncidentId === incident.id} onclick={() => void acknowledgeIncident(incident.id)}>{localized(acknowledgingIncidentId === incident.id ? "Acknowledging…" : "Acknowledge incident")}</Button>{/if}
                            <a class="text-sm font-semibold text-wg-text underline-offset-4 hover:underline" href={`/incidents/${encodeURIComponent(incident.id)}`}>{localized("Incident details")}</a>
                        </div>
                    </div>
                    {#if incident.acknowledgement.acknowledged_at}<p class="mt-1 text-xs text-wg-text-muted">{localized("Acknowledged by :name", { name: incident.acknowledgement.acknowledged_by ?? localized("a team member") })}</p>
                    {:else if !incident.up_at}<p class="mt-1 text-xs text-wg-text-muted">{localized("Waiting for acknowledgement")}</p>{/if}
                    {#if incident.escalation.step_count > 0}<p class="mt-1 text-xs text-wg-text-muted">{localized("Escalation step :step of :total", { step: incident.escalation.step, total: incident.escalation.step_count })}{#if incident.escalation.next_at} · {localized("Next at :time", { time: timestamp(incident.escalation.next_at) })}{/if}</p>{/if}
                    {#if incident.consensus_snapshot}
                        <details class="mt-2 border-t border-wg-border pt-2" open={consensusEvidence(incident.consensus_snapshot).affectedLocations.length > 0}>
                            <summary class="min-h-8 cursor-pointer text-sm font-medium focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus">{localized("Decision evidence")}</summary>
                            <p class="mt-1 text-sm leading-5 text-wg-text-muted">{localized("Incident opened as :classification because :failed_count of :reporting fresh results failed; :required failures were required from :total selected locations.", { classification: localized(incident.consensus_snapshot.status === "global" ? "Global outage" : "Regional outage"), failed_count: consensusEvidence(incident.consensus_snapshot).affectedLocations.length, reporting: consensusEvidence(incident.consensus_snapshot).reportingLocations, required: consensusEvidence(incident.consensus_snapshot).requiredFailures, total: consensusEvidence(incident.consensus_snapshot).totalLocations })}</p>
                            <p class="mt-2 text-xs text-wg-text-muted">{localized("Failed locations")}: {consensusEvidence(incident.consensus_snapshot).affectedLocations.map(locationName).join(", ") || "—"}</p>
                            <table class="mt-2 w-full text-left text-xs [&_td]:py-1.5 [&_td]:pr-4 [&_th]:py-1.5 [&_th]:pr-4 [&_th]:font-medium [&_tbody_tr]:border-t [&_tbody_tr]:border-wg-border"><thead class="text-wg-text-muted"><tr><th scope="col">{localized("Location")}</th><th scope="col">{localized("Result")}</th><th scope="col">{localized("Last check")}</th></tr></thead><tbody>{#each consensusEvidence(incident.consensus_snapshot).locations as location (location.code)}<tr><th scope="row">{locationName(location.code)}</th><td>{locationResult(location)}</td><td class="font-mono tabular-nums">{timestamp(location.checked_at)}</td></tr>{/each}</tbody></table>
                        </details>
                    {/if}
                    {#if incident.diagnosis || !incident.up_at}<IncidentDiagnosisPanel incidentId={incident.id} diagnosis={incident.diagnosis} />{/if}
                </li>
            {/each}
        </ul>
    {:else}
        <EmptyDescription class="mt-2 text-sm text-wg-text-muted">{localized("No incidents recorded in this period.")}</EmptyDescription>
    {/if}
    {#if incidentsError}<Alert variant="destructive" class="mt-2 text-sm font-bold">{incidentsError}</Alert>{/if}
    {#if acknowledgementError}<Alert variant="destructive" class="mt-2 text-sm font-bold">{acknowledgementError}</Alert>{/if}
    {#if currentIncidentsMeta.has_more}<div class="mt-3 flex justify-center"><Button variant="secondary" loading={loadingIncidents} onclick={loadMoreIncidents}>{localized("Load more")}</Button></div>{/if}
</section>

{#if detail.current_check.regional_consensus}
    <Surface as="section" class="mt-5 p-4 sm:p-5" aria-labelledby="regional-consensus-heading">
        <details open={consensusEvidence(detail.current_check.regional_consensus).affectedLocations.length > 0}>
            <summary id="regional-consensus-heading" class="cursor-pointer text-base font-semibold focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus">{localized("Current regional consensus")} · {consensusStatusLabel(detail.current_check.regional_consensus.status)}</summary>
            <p class="mt-2 text-sm leading-5 text-wg-text-muted">{consensusExplanation(detail.current_check.regional_consensus)}</p>
            <p class="mt-2 text-xs text-wg-text-muted">{localized("Failed locations")}: {consensusEvidence(detail.current_check.regional_consensus).affectedLocations.map(locationName).join(", ") || localized("None")}</p>
            <table class="mt-2 w-full text-left text-xs [&_td]:py-1.5 [&_td]:pr-4 [&_th]:py-1.5 [&_th]:pr-4 [&_th]:font-medium [&_tbody_tr]:border-t [&_tbody_tr]:border-wg-border"><thead class="text-wg-text-muted"><tr><th scope="col">{localized("Location")}</th><th scope="col">{localized("Result")}</th><th scope="col">{localized("Last check")}</th></tr></thead><tbody>{#each consensusEvidence(detail.current_check.regional_consensus).locations as location (location.code)}<tr><th scope="row">{locationName(location.code)}</th><td>{locationResult(location)}</td><td class="font-mono tabular-nums">{timestamp(location.checked_at)}</td></tr>{/each}</tbody></table>
        </details>
    </Surface>
{/if}

<section class="mt-7" aria-labelledby="recent-checks-heading">
    <div><h2 id="recent-checks-heading" class="text-lg font-semibold">{localized("Recent Checks")}</h2><p class="mt-1 text-sm text-wg-text-muted">{localized(":count loaded checks · Live and archived data", { count: formatNumber(checks.length) })}</p></div>
    {#if checks.length > 0}
        <div class="mt-3 overflow-hidden rounded-xl border border-wg-border bg-wg-surface">
            <table class="w-full table-fixed text-left text-sm">
                <thead class="hidden border-b border-wg-border bg-wg-surface-muted text-xs text-wg-text-muted sm:table-header-group"><tr><th scope="col" class="px-4 py-3 font-semibold">{localized("Last check")}</th><th scope="col" class="px-4 py-3 font-semibold">{localized("Status")}</th><th scope="col" class="px-4 py-3 font-semibold">{localized("Status code")}</th><th scope="col" class="px-4 py-3 font-semibold">{localized("Response time")}</th></tr></thead>
                <tbody class="divide-y divide-wg-border">
                    {#each checks as check (check.id)}
                        <tr class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-2 px-4 py-3 sm:table-row sm:px-0 sm:py-0">
                            <th scope="row" class="min-w-0 text-left font-medium sm:px-4 sm:py-3"><time datetime={check.checked_at}>{timestamp(check.checked_at)}</time><span class="mt-1 block text-xs font-normal text-wg-text-muted sm:hidden">{localized(check.source === "live" ? "Live" : "Archived")}</span></th>
                            <td class="justify-self-end sm:px-4 sm:py-3"><Badge variant="outline" class={`inline-flex w-fit items-center whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium ${statusTone(check.status)}`}>{localized(check.status === "up" ? "Successful" : check.status === "down" ? "Down" : "Unknown")}</Badge></td>
                            <td class="col-start-1 row-start-2 text-xs text-wg-text-muted sm:px-4 sm:py-3 sm:text-sm"><span class="sm:hidden">{localized("Status code")}:{" "}</span><span class="font-mono tabular-nums text-wg-text">{check.http_status_code ?? "—"}</span></td>
                            <td class="col-start-2 row-start-2 text-right text-xs text-wg-text-muted sm:px-4 sm:py-3 sm:text-left sm:text-sm"><span class="sm:hidden">{localized("Response time")}:{" "}</span><span class="font-mono tabular-nums text-wg-text">{check.response_time === null ? "—" : `${formatNumber(Math.round(check.response_time))} ms`}</span></td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
        {#if checksError}<Alert variant="destructive" class="mt-3 text-sm font-bold">{checksError}</Alert>{/if}
        {#if checksMeta.has_more}<div class="mt-5 flex justify-center"><Button variant="secondary" loading={loadingChecks} onclick={loadMoreChecks}>Load more</Button></div>{/if}
    {:else}<EmptyDescription class="mt-3 text-sm text-wg-text-muted">{localized("No checks have been recorded yet.")}</EmptyDescription>{/if}
</section>
