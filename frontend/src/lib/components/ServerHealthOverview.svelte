<script lang="ts">
    import { Separator } from "#lib/components/ui/separator/index.ts";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import * as Tooltip from "#lib/components/ui/tooltip/index.ts";
    import { Badge } from "#lib/components/ui/badge/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import { onMount } from "svelte";
    import { FirstPartyApiError } from "#lib/api/client.ts";
    import { formatDateTime, formatNumber, formatPercentage as formatLocalizedPercentage } from "#lib/i18n/format.ts";
    import type { MonitoringDetailData } from "#lib/api/monitoring.ts";
    import Select from "#lib/components/Select.svelte";

    type ServerHealthTelemetry = NonNullable<MonitoringDetailData["server_health_telemetry"]>;
    type TelemetryPeriod = 1 | 7 | 30;
    type MetricState = "healthy" | "warning" | "critical" | "neutral";

    interface Props {
        detail: MonitoringDetailData;
        monitoringId: string;
    }

    const fallbackTelemetry: ServerHealthTelemetry = {
        data: [],
        thresholds: { cpu_usage_percent: 90, ram_usage_percent: 90, storage_usage_percent: 90, load_per_cpu: null },
    };
    let { detail, monitoringId }: Props = $props();
    let summaryTelemetry = $state<ServerHealthTelemetry>(fallbackTelemetry);
    let historyTelemetry = $state<ServerHealthTelemetry>(fallbackTelemetry);
    let initialized = $state(false);
    let summaryPeriod = $state<TelemetryPeriod>(1);
    let historyPeriod = $state<TelemetryPeriod>(1);
    let summaryLoading = $state(false);
    let historyLoading = $state(false);
    let error = $state("");
    let canvas = $state<HTMLCanvasElement | null>(null);
    let chart: { destroy: () => void } | null = null;

    const latest = $derived(summaryTelemetry.data.at(-1) ?? null);
    const hasChartData = $derived(historyTelemetry.data.some((point) => [
        point.cpu_usage_percent,
        point.ram_usage_percent,
        point.storage_usage_percent,
        point.normalized_load,
    ].some((value) => value !== null)));

    $effect(() => {
        if (initialized) return;

        summaryTelemetry = detail.server_health_telemetry ?? fallbackTelemetry;
        historyTelemetry = detail.server_health_telemetry ?? fallbackTelemetry;
        initialized = true;
    });

    function formatPercentage(value: number | null): string {
        return value === null ? "—" : formatLocalizedPercentage(value, 1);
    }

    function formatLoad(value: number | null): string {
        return value === null ? "—" : `${formatNumber(value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}×`;
    }

    function timestamp(value: string | null): string {
        return formatDateTime(value, "—", {
            month: "short", day: "numeric", year: "numeric", hour: "2-digit", minute: "2-digit",
        });
    }

    function axisLabel(value: string): string {
        return formatDateTime(value, "—", historyPeriod === 1
            ? { hour: "2-digit" }
            : { day: "2-digit", month: "2-digit" });
    }

    function metricState(value: number | null, threshold: number | null): MetricState {
        if (value === null || threshold === null || threshold <= 0) return "neutral";
        if (value >= threshold) return "critical";
        if (value >= threshold * 0.8) return "warning";

        return "healthy";
    }

    function cardTone(state: MetricState): string {
        if (state === "critical") return "border-wg-status-down border-wg-status-down/70";
        if (state === "warning") return "border-wg-status-degraded border-wg-status-degraded/70";
        if (state === "healthy") return "border-wg-status-up border-wg-status-up/70";

        return "border-wg-border";
    }

    function accentTone(state: MetricState): string {
        if (state === "critical") return "bg-wg-status-down-solid";
        if (state === "warning") return "bg-wg-status-degraded-solid";
        if (state === "healthy") return "bg-wg-status-up-solid";

        return "bg-wg-text-muted";
    }

    function statusText(state: MetricState): string {
        if (state === "critical") return "Threshold reached";
        if (state === "warning") return "Near threshold";
        if (state === "healthy") return "Within limit";

        return "No threshold";
    }

    function chartColor(name: string, fallback: string): string {
        return getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
    }

    function chartFontFamily(): string {
        return getComputedStyle(document.documentElement).getPropertyValue("--wg-font-mono").trim() || "ui-monospace, SFMono-Regular, monospace";
    }

    function chartPointRadius(): number {
        return historyTelemetry.data.length === 1 ? 4 : 0;
    }

    function metricSummary(key: "cpu_usage_percent" | "ram_usage_percent" | "storage_usage_percent" | "normalized_load") {
        const values = historyTelemetry.data.map((point) => point[key]).filter((value): value is number => value !== null);
        return { min: values.length ? Math.min(...values) : null, avg: values.length ? values.reduce((sum, value) => sum + value, 0) / values.length : null, max: values.length ? Math.max(...values) : null, latest: values.at(-1) ?? null };
    }

    async function renderChart(): Promise<void> {
        if (!canvas || !hasChartData) return;

        const { createLineChart } = await import("#lib/line-chart.ts");
        chart?.destroy();

        const muted = chartColor("--wg-text-muted", "#64748b");
        const border = chartColor("--wg-border", "#d9e0ea");
        const fontFamily = chartFontFamily();
        const pointRadius = chartPointRadius();
        chart = createLineChart(canvas, {
            type: "line",
            data: {
                labels: historyTelemetry.data.map((point) => axisLabel(point.checked_at)),
                datasets: [
                    { label: "CPU", data: historyTelemetry.data.map((point) => point.cpu_usage_percent), borderColor: chartColor("--wg-accent", "#7e22ce"), backgroundColor: chartColor("--wg-accent", "#7e22ce"), borderWidth: 2, pointRadius, pointHoverRadius: 4, tension: 0.25, spanGaps: false },
                    { label: "RAM", data: historyTelemetry.data.map((point) => point.ram_usage_percent), borderColor: chartColor("--wg-status-degraded-solid", "#c98a10"), backgroundColor: chartColor("--wg-status-degraded-solid", "#c98a10"), borderWidth: 2, pointRadius, pointHoverRadius: 4, tension: 0.25, spanGaps: false },
                    { label: "Storage", data: historyTelemetry.data.map((point) => point.storage_usage_percent), borderColor: chartColor("--wg-status-up-solid", "#2a9d68"), backgroundColor: chartColor("--wg-status-up-solid", "#2a9d68"), borderWidth: 2, pointRadius, pointHoverRadius: 4, tension: 0.25, spanGaps: false },
                    { label: "Load", data: historyTelemetry.data.map((point) => point.normalized_load), borderColor: chartColor("--wg-text-muted", "#64748b"), backgroundColor: chartColor("--wg-text-muted", "#64748b"), borderWidth: 2, borderDash: [5, 4], pointRadius, pointHoverRadius: 4, tension: 0.25, spanGaps: false, yAxisID: "load" },
                ],
            },
            options: {
                animation: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? false : undefined,
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: "index", intersect: false },
                plugins: {
                    legend: { position: "top", labels: { color: muted, usePointStyle: true, pointStyle: "circle", boxWidth: 7, boxHeight: 7, padding: 20, font: { family: fontFamily, size: 12, weight: 600 } } },
                    tooltip: {
                        backgroundColor: chartColor("--wg-text", "#172033"),
                        titleColor: "#ffffff",
                        bodyColor: "#ffffff",
                        padding: 12,
                        callbacks: {
                            title: (contexts) => timestamp(historyTelemetry.data[contexts[0]?.dataIndex]?.checked_at ?? null),
                            label: (context) => context.dataset.label === "Load"
                                ? `Load: ${formatLoad(Number(context.parsed.y))}`
                                : `${context.dataset.label}: ${formatPercentage(Number(context.parsed.y))}`,
                        },
                    },
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { color: muted, maxTicksLimit: 6, font: { family: fontFamily, size: 11, weight: 600 } } },
                    y: { min: 0, max: 100, title: { display: true, text: "Utilization (%)", color: muted, font: { family: fontFamily, size: 11, weight: 600 } }, grid: { color: border }, border: { display: false }, ticks: { color: muted, font: { family: fontFamily, size: 11, weight: 600 }, callback: (value) => formatLocalizedPercentage(Number(value), 0) } },
                    load: { min: 0, position: "right", title: { display: true, text: "Load per CPU", color: muted, font: { family: fontFamily, size: 11, weight: 600 } }, grid: { drawOnChartArea: false }, border: { display: false }, ticks: { color: muted, font: { family: fontFamily, size: 11, weight: 600 }, callback: (value) => formatNumber(Number(value), { maximumFractionDigits: 2 }) } },
                },
            },
        });
    }

    $effect(() => {
        if (!canvas || !hasChartData) {
            chart?.destroy();
            chart = null;

            return;
        }

        void renderChart();
    });

    async function requestTelemetry(requestedPeriod: TelemetryPeriod): Promise<ServerHealthTelemetry> {
        const response = await fetch(
            `/api/monitorings/${encodeURIComponent(monitoringId)}/server-health-telemetry?days=${requestedPeriod}`,
            {
                credentials: "same-origin",
                headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
            },
        );

        if (!response.ok) {
            throw new FirstPartyApiError(response.status, await response.json().catch(() => ({})));
        }

        return await response.json() as ServerHealthTelemetry;
    }

    function telemetryError(exception: unknown): string {
        return exception instanceof FirstPartyApiError ? exception.message : "Server-health telemetry could not be loaded.";
    }

    async function loadSummaryTelemetry(requestedPeriod: TelemetryPeriod): Promise<void> {
        if (summaryLoading || requestedPeriod === summaryPeriod) return;

        summaryLoading = true;
        error = "";

        try {
            summaryTelemetry = await requestTelemetry(requestedPeriod);
            summaryPeriod = requestedPeriod;
        } catch (exception) {
            error = telemetryError(exception);
        } finally {
            summaryLoading = false;
        }
    }

    async function loadHistoryTelemetry(requestedPeriod: TelemetryPeriod): Promise<void> {
        if (historyLoading || requestedPeriod === historyPeriod) return;

        historyLoading = true;
        error = "";

        try {
            historyTelemetry = await requestTelemetry(requestedPeriod);
            historyPeriod = requestedPeriod;
        } catch (exception) {
            error = telemetryError(exception);
        } finally {
            historyLoading = false;
        }
    }

    async function loadInitialTelemetry(): Promise<void> {
        summaryLoading = true;
        historyLoading = true;
        error = "";

        try {
            const telemetry = await requestTelemetry(1);
            summaryTelemetry = telemetry;
            historyTelemetry = telemetry;
            summaryPeriod = 1;
            historyPeriod = 1;
        } catch (exception) {
            error = telemetryError(exception);
        } finally {
            summaryLoading = false;
            historyLoading = false;
        }
    }

    async function changeSummaryPeriod(value: string | string[]): Promise<void> {
        await loadSummaryTelemetry(Number(value) as TelemetryPeriod);
    }

    async function changeHistoryPeriod(value: string | string[]): Promise<void> {
        await loadHistoryTelemetry(Number(value) as TelemetryPeriod);
    }

    onMount(() => {
        void loadInitialTelemetry();
        const observer = new MutationObserver(() => void renderChart());
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ["class"] });

        return () => {
            observer.disconnect();
            chart?.destroy();
        };
    });
</script>

{#snippet metricCard(label: string, value: number | null, threshold: number | null, format: (value: number | null) => string)}
    {@const state = metricState(value, threshold)}
    {@const status = statusText(state)}
    <Surface class={`relative p-5 ${cardTone(state)}`}>
        <span class={`absolute inset-x-0 top-0 h-1 ${accentTone(state)}`}></span>
        <dt class="flex items-center justify-between gap-2 text-sm font-medium text-wg-text-muted">
            {label}
            <Tooltip.Root>
                <Tooltip.Trigger class="flex size-6 shrink-0 items-center justify-center rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus" aria-label={status}><span class={`size-2.5 rounded-full ${accentTone(state)}`} aria-hidden="true"></span></Tooltip.Trigger>
                <Tooltip.Content portalProps={{ to: "#localized-app" }}>{status}</Tooltip.Content>
            </Tooltip.Root>
        </dt>
        <dd class="mt-5 text-4xl leading-none font-semibold tabular-nums">{format(value)}</dd>
        <dd class="mt-5 flex items-center justify-between border-t border-wg-border/70 pt-3 text-sm text-wg-text-muted">
            <span>Limit</span><span class="font-bold text-wg-text">{format(threshold)}</span>
        </dd>
    </Surface>
{/snippet}

<section class="mt-6" aria-labelledby="server-health-heading">
    <Surface class="relative overflow-hidden px-5 py-5 sm:px-6">
        <div class="absolute inset-y-0 left-0 w-1 bg-wg-border"></div>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-wg-surface-muted" aria-hidden="true"><span class="size-2.5 rounded-full bg-wg-text-tertiary ring-4 ring-wg-border"></span></span>
                <div><p class="text-sm font-medium text-wg-text-muted">Live server metrics</p><h2 id="server-health-heading" class="mt-0.5 text-2xl font-semibold">Server health</h2></div>
            </div>
            <div class="flex flex-wrap items-center gap-2"><Badge variant="neutral" class="w-fit rounded-full px-3 py-1.5 text-sm leading-normal font-medium" role="status" aria-live="polite">{latest ? `Last report ${timestamp(latest.checked_at)}` : "Waiting for the first server report"}</Badge><Select width="compact" density="compact" value={String(summaryPeriod)} onchange={(event) => changeSummaryPeriod(event.currentTarget.value)} disabled={summaryLoading} class="font-semibold text-wg-text-muted" aria-label="Server health metrics period"><option value="1">Last 24 hours</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option></Select></div>
        </div>
    </Surface>

    {#if latest}
        <Tooltip.Provider>
            <dl class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {@render metricCard("CPU", latest.cpu_usage_percent, summaryTelemetry.thresholds.cpu_usage_percent, formatPercentage)}
                {@render metricCard("RAM", latest.ram_usage_percent, summaryTelemetry.thresholds.ram_usage_percent, formatPercentage)}
                {@render metricCard("Storage", latest.storage_usage_percent, summaryTelemetry.thresholds.storage_usage_percent, formatPercentage)}
                {@render metricCard("Load per CPU", latest.normalized_load, summaryTelemetry.thresholds.load_per_cpu, formatLoad)}
            </dl>
        </Tooltip.Provider>
    {:else}
        <Surface class="mt-4 p-6 text-sm leading-6 text-wg-text-muted">Server metrics will appear after the monitoring receives its first report.</Surface>
    {/if}

    <div class="mt-7 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-sm font-medium text-wg-text-muted">Telemetry trend</p><h3 class="mt-0.5 text-xl font-semibold">Utilization history</h3></div><Select width="compact" density="compact" value={String(historyPeriod)} onchange={(event) => changeHistoryPeriod(event.currentTarget.value)} disabled={historyLoading} class="font-medium text-wg-text-muted" aria-label="Server health history period"><option value="1">Last 24 hours</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option></Select></div>
    <Surface role="article" class="mt-3 overflow-hidden" aria-busy={historyLoading}>
        <div class="flex items-center justify-between gap-3 bg-wg-surface-muted/50 px-5 py-3 text-xs font-bold text-wg-text-muted"><span>CPU · RAM · Storage · Load</span><span class="flex items-center gap-2"><span class="size-2 rounded-full bg-wg-status-up-solid"></span>{historyLoading ? "Updating" : "Reported values"}</span></div>
        <Separator class="bg-wg-border" />
        {#if hasChartData}<div class="h-64 p-4 sm:h-96 sm:p-6" role="img" aria-label={`Server CPU, RAM, storage, and load history with ${historyTelemetry.data.length} readings over ${historyPeriod} days`}><canvas bind:this={canvas}></canvas></div>
        <details class="group mx-4 mb-4 rounded-lg border border-wg-border p-3"><summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 font-semibold focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>Show data table</span><ChevronDownIcon class="size-4 transition-transform group-open:rotate-180" aria-hidden="true" /></summary><p class="sr-only">Server health values for the last {historyPeriod} days.</p><table class="mt-3 w-full text-left text-sm"><caption class="sr-only">Server health summary for the last {historyPeriod} days</caption><thead><tr><th scope="col">Metric</th><th scope="col">Minimum</th><th scope="col">Average</th><th scope="col">Maximum</th><th scope="col">Latest</th></tr></thead><tbody>{#each [{ label: "CPU (%)", key: "cpu_usage_percent" }, { label: "RAM (%)", key: "ram_usage_percent" }, { label: "Storage (%)", key: "storage_usage_percent" }, { label: "Load per CPU", key: "normalized_load" }] as metric}<tr><th scope="row">{metric.label}</th>{#each Object.values(metricSummary(metric.key as "cpu_usage_percent" | "ram_usage_percent" | "storage_usage_percent" | "normalized_load")) as value}<td>{value === null ? "—" : formatNumber(value, { maximumFractionDigits: 1 })}</td>{/each}</tr>{/each}</tbody></table></details>
        {:else}<p class="p-6 text-sm leading-6 text-wg-text-muted">{historyLoading ? "Loading server-health telemetry…" : "Server-health history will appear after the monitoring collects reports."}</p>{/if}
    </Surface>
    {#if error}<Alert variant="destructive" class="mt-3 text-sm font-bold" role="alert">{error}</Alert>{/if}
</section>
