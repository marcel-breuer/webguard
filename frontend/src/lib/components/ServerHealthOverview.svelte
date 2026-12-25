<script lang="ts">
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import ChevronDownIcon from "@lucide/svelte/icons/chevron-down";
    import { page } from "$app/state";
    import { onMount } from "svelte";
    import { FirstPartyApiError } from "#lib/api/client.ts";
    import { formatDateTime, formatNumber, formatPercentage as formatLocalizedPercentage } from "#lib/i18n/format.ts";
    import { translate } from "#lib/i18n/localize.ts";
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
    let period = $state<TelemetryPeriod>(1);
    let loading = $state(false);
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
            month: "short", day: "numeric", year: "numeric", hour: "numeric", minute: "2-digit",
        });
    }

    function axisLabel(value: string): string {
        if (period === 1) return formatDateTime(value, "—", { hour: "2-digit", minute: "2-digit" });
        if (period === 7) return formatDateTime(value, "—", { weekday: "short", hour: "2-digit", minute: "2-digit" });

        return formatDateTime(value, "—", { month: "short", day: "numeric" });
    }

    function text(template: string, replacements: Record<string, string | number> = {}): string {
        return Object.entries(replacements).reduce(
            (message, [key, value]) => message.replaceAll(`:${key}`, String(value)),
            translate(template, page.data.locale, page.data.messages),
        );
    }

    function metricState(value: number | null, threshold: number | null): MetricState {
        if (value === null || threshold === null || threshold <= 0) return "neutral";
        if (value >= threshold) return "critical";
        if (value >= threshold * 0.8) return "warning";

        return "healthy";
    }

    function accentTone(state: MetricState): string {
        if (state === "critical") return "bg-wg-status-down-solid";
        if (state === "warning") return "bg-wg-status-degraded-solid";
        if (state === "healthy") return "bg-wg-status-up-solid";

        return "bg-wg-text-muted";
    }

    function barTone(state: MetricState): string {
        if (state === "critical") return "fill-wg-status-down-solid";
        if (state === "warning") return "fill-wg-status-degraded-solid";
        if (state === "healthy") return "fill-wg-status-up-solid";

        return "fill-wg-text-muted";
    }

    function statusText(state: MetricState): string {
        if (state === "critical") return text("Threshold reached");
        if (state === "warning") return text("Near threshold");
        if (state === "healthy") return text("Within limit");

        return text("No threshold");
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

    function metricBarWidth(value: number | null, threshold: number | null): number {
        if (value === null) return 0;

        return threshold !== null && threshold > 0 ? Math.min(100, Math.max(0, (value / threshold) * 100)) : Math.min(100, Math.max(0, value));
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
                    { label: text("CPU"), data: historyTelemetry.data.map((point) => point.cpu_usage_percent), borderColor: chartColor("--wg-accent", "#7e22ce"), backgroundColor: chartColor("--wg-accent", "#7e22ce"), borderWidth: 2, pointRadius, pointHoverRadius: 4, tension: 0.25, spanGaps: false },
                    { label: text("RAM"), data: historyTelemetry.data.map((point) => point.ram_usage_percent), borderColor: chartColor("--wg-status-degraded-solid", "#c98a10"), backgroundColor: chartColor("--wg-status-degraded-solid", "#c98a10"), borderWidth: 2, pointRadius, pointHoverRadius: 4, tension: 0.25, spanGaps: false },
                    { label: text("Storage"), data: historyTelemetry.data.map((point) => point.storage_usage_percent), borderColor: chartColor("--wg-status-up-solid", "#2a9d68"), backgroundColor: chartColor("--wg-status-up-solid", "#2a9d68"), borderWidth: 2, pointRadius, pointHoverRadius: 4, tension: 0.25, spanGaps: false },
                    { label: text("Load"), data: historyTelemetry.data.map((point) => point.normalized_load), borderColor: chartColor("--wg-text-muted", "#64748b"), backgroundColor: chartColor("--wg-text-muted", "#64748b"), borderWidth: 2, borderDash: [5, 4], pointRadius, pointHoverRadius: 4, tension: 0.25, spanGaps: false, yAxisID: "load" },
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
                            label: (context) => context.dataset.label === text("Load")
                                ? text("Load: :value", { value: formatLoad(Number(context.parsed.y)) })
                                : `${context.dataset.label ?? text("Metric")}: ${formatPercentage(Number(context.parsed.y))}`,
                        },
                    },
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { color: muted, maxTicksLimit: 6, font: { family: fontFamily, size: 11, weight: 600 } } },
                    y: { min: 0, max: 100, title: { display: true, text: text("Utilization (%)"), color: muted, font: { family: fontFamily, size: 11, weight: 600 } }, grid: { color: border }, border: { display: false }, ticks: { color: muted, font: { family: fontFamily, size: 11, weight: 600 }, callback: (value) => formatLocalizedPercentage(Number(value), 0) } },
                    load: { min: 0, position: "right", title: { display: true, text: text("Load per CPU"), color: muted, font: { family: fontFamily, size: 11, weight: 600 } }, grid: { drawOnChartArea: false }, border: { display: false }, ticks: { color: muted, font: { family: fontFamily, size: 11, weight: 600 }, callback: (value) => formatNumber(Number(value), { maximumFractionDigits: 2 }) } },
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

        // renderChart reads the points after an await, so they have to be tracked here.
        void historyTelemetry;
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

        const telemetry = await response.json() as ServerHealthTelemetry;
        if (requestedPeriod !== 1) return telemetry;

        // The endpoint works on whole calendar days, so a one-day range also holds most of yesterday.
        const start = Date.now() - 86_400_000;

        return { ...telemetry, data: telemetry.data.filter((point) => new Date(point.checked_at).getTime() >= start) };
    }

    function telemetryError(exception: unknown): string {
        return exception instanceof FirstPartyApiError ? exception.message : text("Server-health telemetry could not be loaded.");
    }

    async function loadTelemetry(requestedPeriod: TelemetryPeriod): Promise<void> {
        if (loading || requestedPeriod === period) return;

        loading = true;
        error = "";

        try {
            const telemetry = await requestTelemetry(requestedPeriod);
            summaryTelemetry = telemetry;
            historyTelemetry = telemetry;
            period = requestedPeriod;
        } catch (exception) {
            error = telemetryError(exception);
        } finally {
            loading = false;
        }
    }

    async function loadInitialTelemetry(): Promise<void> {
        loading = true;
        error = "";

        try {
            const telemetry = await requestTelemetry(1);
            summaryTelemetry = telemetry;
            historyTelemetry = telemetry;
            period = 1;
        } catch (exception) {
            error = telemetryError(exception);
        } finally {
            loading = false;
        }
    }

    async function changePeriod(value: string | string[]): Promise<void> {
        await loadTelemetry(Number(value) as TelemetryPeriod);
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

{#snippet metric(label: string, value: number | null, threshold: number | null, format: (value: number | null) => string)}
    <div class="min-w-0 px-4 py-4 sm:px-5">
        <dt class="flex items-center justify-between gap-2 text-sm font-medium text-wg-text-muted">
            {label}<span class={`size-2 shrink-0 rounded-full ${accentTone(metricState(value, threshold))}`} aria-label={statusText(metricState(value, threshold))}></span>
        </dt>
        <dd class="mt-2 font-mono text-2xl font-medium tabular-nums">{format(value)}</dd>
        <svg class="mt-3 h-1 w-full" viewBox="0 0 100 4" preserveAspectRatio="none" role="meter" aria-label={text(":label usage", { label })} aria-valuemin="0" aria-valuemax={threshold ?? 100} aria-valuenow={Math.min(threshold ?? 100, value ?? 0)}>
            <rect width="100" height="4" rx="2" class="fill-wg-surface-muted"></rect>
            <rect width={metricBarWidth(value, threshold)} height="4" rx="2" class={barTone(metricState(value, threshold))}></rect>
        </svg>
        <dd class="mt-2 flex items-center justify-between gap-2 text-xs text-wg-text-muted">
            <span>{text("Limit")}</span><span class="font-mono tabular-nums text-wg-text">{format(threshold)}</span>
        </dd>
    </div>
{/snippet}

<section class="mt-4" aria-labelledby="server-health-heading">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="server-health-heading" class="text-lg font-semibold">{text("Server health")}</h2>
        <div class="w-56 shrink-0">
            <Select width="full" density="compact" value={String(period)} onchange={(event) => changePeriod(event.currentTarget.value)} disabled={loading} class="font-semibold text-wg-text-muted" aria-label={text("Server health period")}>
                <option value="1">{text("Last 24 hours")}</option><option value="7">{text("Last 7 days")}</option><option value="30">{text("Last 30 days")}</option>
            </Select>
        </div>
    </div>
    {#if latest}
        <Surface class="mt-3 overflow-hidden">
            <dl class="grid grid-cols-2 divide-x divide-y divide-wg-border lg:grid-cols-4 lg:divide-y-0">
                {@render metric("CPU", latest.cpu_usage_percent, summaryTelemetry.thresholds.cpu_usage_percent, formatPercentage)}
                {@render metric("RAM", latest.ram_usage_percent, summaryTelemetry.thresholds.ram_usage_percent, formatPercentage)}
                {@render metric("Storage", latest.storage_usage_percent, summaryTelemetry.thresholds.storage_usage_percent, formatPercentage)}
                {@render metric(text("Load per CPU"), latest.normalized_load, summaryTelemetry.thresholds.load_per_cpu, formatLoad)}
            </dl>
        </Surface>
        <p class="mt-2 text-xs text-wg-text-muted">{text("Last report: :time", { time: timestamp(latest.checked_at) })}</p>
    {:else}
        <Surface class="mt-3 p-4 text-sm leading-6 text-wg-text-muted">{loading ? text("Loading server-health telemetry…") : text("Server metrics will appear after the monitoring receives its first report.")}</Surface>
    {/if}

    <div class="mt-5 flex flex-wrap items-baseline justify-between gap-2"><h3 class="text-base font-semibold">{text("Utilization history")}</h3><span class="text-xs text-wg-text-muted">{text(":count readings", { count: formatNumber(historyTelemetry.data.length) })}</span></div>
    <Surface role="article" class="mt-2 overflow-hidden" aria-busy={loading}>
        {#if hasChartData}
            <div class="h-64 p-4 sm:h-72 sm:p-5" role="img" aria-label={text("Server health history, :count readings over :days days", { count: historyTelemetry.data.length, days: period })}><canvas bind:this={canvas}></canvas></div>
            <details class="group mx-3 mb-3 rounded-lg border border-wg-border p-3">
                <summary class="flex min-h-10 cursor-pointer list-none items-center justify-between gap-3 font-semibold focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus"><span>{text("Show data table")}</span><ChevronDownIcon class="size-4 transition-transform group-open:rotate-180" aria-hidden="true" /></summary>
                <table class="mt-3 w-full text-left text-sm tabular-nums [&_td]:py-1.5 [&_th]:py-1.5 [&_th]:font-medium [&_tbody_tr]:border-t [&_tbody_tr]:border-wg-border"><caption class="sr-only">{text("Server health summary for the last :days days", { days: period })}</caption><thead><tr><th scope="col">{text("Metric")}</th><th scope="col">{text("Minimum")}</th><th scope="col">{text("Average")}</th><th scope="col">{text("Maximum")}</th><th scope="col">{text("Latest")}</th></tr></thead><tbody>{#each [{ label: "CPU (%)", key: "cpu_usage_percent" }, { label: "RAM (%)", key: "ram_usage_percent" }, { label: "Storage (%)", key: "storage_usage_percent" }, { label: "Load per CPU", key: "normalized_load" }] as metric}<tr><th scope="row">{metric.label}</th>{#each Object.values(metricSummary(metric.key as "cpu_usage_percent" | "ram_usage_percent" | "storage_usage_percent" | "normalized_load")) as value}<td class="font-mono tabular-nums">{value === null ? "—" : formatNumber(value, { maximumFractionDigits: 1 })}</td>{/each}</tr>{/each}</tbody></table>
            </details>
        {:else}
            <p class="p-4 text-sm leading-6 text-wg-text-muted">{loading ? text("Loading server-health telemetry…") : text("Server-health history will appear after the monitoring collects reports.")}</p>
        {/if}
    </Surface>
    {#if error}<Alert variant="destructive" class="mt-3 text-sm font-bold" role="alert">{error}</Alert>{/if}
</section>
