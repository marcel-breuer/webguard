<script lang="ts">
    import CheckCircle2Icon from "@lucide/svelte/icons/circle-check";
    import ChevronRightIcon from "@lucide/svelte/icons/chevron-right";
    import CircleHelpIcon from "@lucide/svelte/icons/circle-help";
    import CirclePauseIcon from "@lucide/svelte/icons/circle-pause";
    import CircleXIcon from "@lucide/svelte/icons/circle-x";
    import TriangleAlertIcon from "@lucide/svelte/icons/triangle-alert";
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Button as LinkButton } from "#lib/components/ui/button/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { goto, invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { appRoutes } from "#lib/routes.ts";
    import { formatDateTime, formatNumber, formatPercentage } from "#lib/i18n/format.ts";
    import { localized, translate, type TranslationMessages } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import Card from "#lib/components/Card.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import FirstRunOnboarding from "#lib/components/FirstRunOnboarding.svelte";
    import MonitoringForm from "#lib/components/MonitoringForm.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import type { DashboardResponse, MonitoringFormOptions, MonitoringMutationResult } from "#lib/api/monitoring.ts";
    import type { FirstPartySession } from "#lib/api/models.ts";

    interface Props {
        data: {
            locale: string;
            messages: TranslationMessages;
            streamed: { dashboard: Promise<DashboardResponse | null> };
            session: FirstPartySession;
        };
    }

    type AttentionRow = {
        type: string;
        monitoring_id: string | null;
        monitoring_name: string | null;
        monitoring_target: string | null;
        reason: string;
        since: string | null;
        days_left: number | null;
        href: string;
    };

    let { data }: Props = $props();
    let dashboardResponse = $state<DashboardResponse | null>(null);
    const dashboard = $derived(dashboardResponse?.data ?? null);
    let dashboardLoadFailed = $state(false);
    let createOpen = $state(false);
    let createForm = $state<MonitoringFormOptions | null>(null);
    let createdMonitoring = $state<MonitoringMutationResult | null>(null);
    let createLoading = $state(false);
    let createError = $state("");
    const onboardingVisible = $derived(data.session.user.role === "regular"
        && data.session.user.onboarding.completed_at === null
        && data.session.user.onboarding.dismissed_at === null);

    $effect(() => {
        let active = true;
        void data.streamed.dashboard.then((response) => {
            if (active) {
                dashboardResponse = response;
                dashboardLoadFailed = response === null;
            }
        });

        return () => { active = false; };
    });

    const attentionRows = $derived.by((): AttentionRow[] => {
        if (!dashboard) return [];

        const details = dashboard.attention_details.map((item): AttentionRow => ({
            type: item.type,
            monitoring_id: item.monitoring_id,
            monitoring_name: item.monitoring_name,
            monitoring_target: item.monitoring_target,
            reason: item.reason,
            since: item.since,
            days_left: item.days_left,
            href: item.incident_id ? `/incidents/${encodeURIComponent(item.incident_id)}` : `/monitorings/${item.monitoring_id}`,
        }));
        const specificMonitoringIds = new Set(details
            .filter((item) => ["incident", "down", "certificate", "domain", "performance"].includes(item.type))
            .map((item) => item.monitoring_id));
        const primaryDetails = details.filter((item) => !["unknown", "stale"].includes(item.type)
            || item.monitoring_id === null
            || !specificMonitoringIds.has(item.monitoring_id));
        const deliveries = dashboard.attention
            .filter((item) => item.type === "delivery")
            .map((item): AttentionRow => ({
                type: item.type,
                monitoring_id: null,
                monitoring_name: null,
                monitoring_target: null,
                reason: text(":count failed notification deliveries").replace(":count", formatNumber(item.count ?? 0)),
                since: null,
                days_left: null,
                href: appRoutes.notifications,
            }));
        const rank = (item: AttentionRow): number => item.type === "incident" ? 0
            : item.type === "down" ? 1
                : isCritical(item) ? 2
                    : item.type === "unknown" || item.type === "stale" ? 3
                        : item.type === "certificate" || item.type === "domain" ? 4
                            : item.type === "performance" ? 5 : 6;

        return [...primaryDetails, ...deliveries]
            .sort((left, right) => rank(left) - rank(right) || (left.days_left ?? 0) - (right.days_left ?? 0) || (left.since ?? "").localeCompare(right.since ?? ""));
    });
    let showAllAttention = $state(false);
    const visibleAttentionRows = $derived(showAllAttention ? attentionRows : attentionRows.slice(0, 8));

    // Real outages move availability by fractions of a percent, so the scale starts just below the lowest day.
    const trendFloor = $derived(Math.min(99, ...(dashboard?.trend ?? []).map((point) => Math.floor(point.uptime_percentage ?? 100))));

    const trendPath = $derived.by(() => {
        let connected = false;
        return (dashboard?.trend ?? []).map((point, index) => {
            if (point.uptime_percentage === null) {
                connected = false;
                return "";
            }
            const command = `${connected ? "L" : "M"}${chartX(index)} ${chartY(point.uptime_percentage)}`;
            connected = true;
            return command;
        }).join("");
    });

    const trendAreaPath = $derived.by(() => {
        const paths: string[] = [];
        let segment: string[] = [];
        let firstX = 0;
        let lastX = 0;

        const closeSegment = (): void => {
            if (segment.length === 0) return;
            paths.push(`M${firstX} 72 L${segment.join(" L")} L${lastX} 72 Z`);
            segment = [];
        };

        for (const [index, point] of (dashboard?.trend ?? []).entries()) {
            if (point.uptime_percentage === null) {
                closeSegment();
                continue;
            }

            const x = chartX(index);
            if (segment.length === 0) firstX = x;
            lastX = x;
            segment.push(`${x} ${chartY(point.uptime_percentage)}`);
        }

        closeSegment();
        return paths.join(" ");
    });
    const latestTrendIndex = $derived((dashboard?.trend ?? []).reduce(
        (latestIndex, point, index) => point.uptime_percentage === null ? latestIndex : index,
        -1,
    ));

    function chartX(index: number): number {
        return 50 + index * 100;
    }

    function chartY(percentage: number): number {
        return 8 + ((100 - percentage) / (100 - trendFloor)) * 64;
    }

    function trendMarker(index: number, percentage: number): string {
        return `M${chartX(index)} ${chartY(percentage)}h0`;
    }

    function isCritical(item: AttentionRow): boolean {
        return item.type === "incident" || item.type === "down" || item.reason === "Expired" || item.reason === "Invalid";
    }

    function text(key: string): string {
        return translate(key, data.locale, data.messages);
    }

    function healthTone(): "healthy" | "degraded" | "danger" | "neutral" {
        if (!dashboard) return "neutral";
        if (dashboard.summary.down > 0) return "danger";
        if (dashboard.summary.unknown > 0) return "degraded";
        if (dashboard.summary.healthy > 0) return "healthy";
        return "neutral";
    }

    function healthLabel(): string {
        if (!dashboard) return text("Loading");
        if (dashboard.summary.down > 0) return text("Action needed");
        if (dashboard.summary.unknown > 0) return text("Some websites need a recent check");
        if (dashboard.summary.healthy > 0) return text("All checked websites are working");
        if (dashboard.summary.maintenance > 0) return text("Maintenance");
        return text("Paused");
    }

    function countTone(count: number, nonZeroTone = "text-wg-text"): string {
        return count === 0 ? "text-wg-text-muted" : nonZeroTone;
    }

    function statusHref(filter: "attention" | "maintenance" | "paused"): string {
        return `${appRoutes.monitorings}?quick_view=${filter}`;
    }

    function attentionReason(item: AttentionRow): string {
        if (item.type === "certificate" || item.type === "domain") {
            if (item.reason === "Invalid") return text(item.type === "certificate" ? "Certificate invalid" : "Domain invalid");
            if (item.reason === "Expired") return text(item.type === "certificate" ? "Certificate expired" : "Domain expired");
            return `${item.type === "certificate" ? text("Certificate expires") : text("Domain expires")} · ${text(":days days left").replace(":days", formatNumber(item.days_left ?? 0))}`;
        }
        if (item.type === "performance") return text("Slower response times");
        if (item.type === "delivery") return item.reason;
        const label = text(item.type === "down" ? "Down" : item.reason);
        return item.since ? `${label} · ${formatDateTime(item.since, "—")}` : label;
    }

    async function openCreateModal(): Promise<void> {
        if (createLoading) return;
        createLoading = true;
        createError = "";
        createdMonitoring = null;
        try {
            createForm = (await requestFirstPartyApi<MonitoringFormOptions>("/api/monitorings/form-options")).data;
            createOpen = true;
        } catch (exception) {
            createError = exception instanceof FirstPartyApiError ? exception.message : text("The monitoring form could not be loaded.");
        } finally {
            createLoading = false;
        }
    }

    function handleCreateSuccess(monitoring: MonitoringMutationResult): void {
        createdMonitoring = monitoring;
    }

    async function finishCreate(): Promise<void> {
        createOpen = false;
        createdMonitoring = null;
        await invalidateAll();
    }

    function handleCreateDialogClose(): void {
        if (createdMonitoring) void finishCreate();
    }
</script>

<svelte:head><title>{text("Monitoring overview")} | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title={text("Monitoring overview")} description={text("A clear view of your monitoring health and the actions that need attention.")} stackActionsBelowXl>
        {#snippet actions()}
            <div class="flex flex-wrap gap-2 sm:justify-end">
                {#if dashboard?.capabilities.can_create_monitoring && dashboard.summary.total > 0 && !onboardingVisible}<Button class="min-h-9" type="button" loading={createLoading} onclick={openCreateModal}>{text("Add your website")}</Button>{/if}
                {#if dashboard?.capabilities.can_manage_maintenance}<LinkButton variant="outline" href={appRoutes.maintenance}>{text("Schedule maintenance")}</LinkButton>{/if}
                <LinkButton variant="outline" href={appRoutes.statusPages}>{text("Post a status update")}</LinkButton>
                <LinkButton variant="outline" href={appRoutes.incidents}>{text("Review incidents")}</LinkButton>
                <LinkButton variant="outline" href={appRoutes.profile}>{text("Connect an AI assistant")}</LinkButton>
            </div>
        {/snippet}
    </PageHeader>

    {#if createError}<Alert variant="destructive" class="mb-6 text-sm font-bold">{createError}</Alert>{/if}

    {#if dashboard === null}
        <section class="wg-panel mt-5 p-5" aria-busy={!dashboardLoadFailed}>
            <Alert variant="inline" role={dashboardLoadFailed ? "alert" : "status"} aria-live="polite">
                {dashboardLoadFailed ? text("Dashboard data could not be loaded. Refresh to try again.") : text("Loading your website health and recent activity…")}
            </Alert>
        </section>
    {:else}
        {#if onboardingVisible}
            <FirstRunOnboarding onboarding={data.session.user.onboarding} hasActiveMonitoring={dashboard.summary.total > dashboard.summary.paused} firstMonitoringId={dashboard.services[0]?.id ?? null} onAddWebsite={openCreateModal} />
        {/if}

        {#if dashboard.summary.total === 0}
            {#if !onboardingVisible}
                <EmptyState title={text("No websites yet")} description={text("Add your website and WebGuard will check it automatically.")}>
                    {#snippet action()}<Button type="button" loading={createLoading} onclick={openCreateModal}>{text("Add your website")}</Button>{/snippet}
                </EmptyState>
            {/if}
        {:else}
            <section class={`wg-panel mb-5 p-4 sm:p-5 ${dashboard.summary.down > 0 ? "bg-wg-status-down" : ""}`} aria-label={text("Website health")}>
                <div class="flex items-center gap-3">
                    <div class={`flex size-12 shrink-0 items-center justify-center rounded-xl ${healthTone() === "danger" ? "bg-wg-surface text-wg-status-down-foreground" : healthTone() === "degraded" ? "bg-wg-status-degraded text-wg-status-degraded-foreground" : healthTone() === "healthy" ? "bg-wg-status-up text-wg-status-up-foreground" : "bg-wg-surface-muted text-wg-text-muted"}`}>
                        {#if dashboard.summary.down > 0}<CircleXIcon class="size-6" aria-hidden="true" />
                        {:else if dashboard.summary.unknown > 0}<TriangleAlertIcon class="size-6" aria-hidden="true" />
                        {:else if dashboard.summary.healthy > 0}<CheckCircle2Icon class="size-6" aria-hidden="true" />
                        {:else if dashboard.summary.maintenance > 0}<CircleHelpIcon class="size-6" aria-hidden="true" />
                        {:else}<CirclePauseIcon class="size-6" aria-hidden="true" />{/if}
                    </div>
                    <p class="m-0 text-2xl font-semibold leading-tight">{healthLabel()}</p>
                </div>
                <nav class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6" aria-label={text("Monitoring overview")}>
                    <a class="wg-inset flex min-h-14 flex-col justify-center gap-1 px-3 py-2 no-underline transition-colors hover:border-wg-focus focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus motion-reduce:transition-none" href={statusHref("attention")}>
                        <span class="text-xs text-wg-text-muted">{text("Down")}</span>
                        <span class={`font-mono text-lg font-semibold leading-none tabular-nums ${countTone(dashboard.summary.down, "text-wg-status-down-foreground")}`}>{formatNumber(dashboard.summary.down)}</span>
                    </a>
                    <a class="wg-inset flex min-h-14 flex-col justify-center gap-1 px-3 py-2 no-underline transition-colors hover:border-wg-focus focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus motion-reduce:transition-none" href={appRoutes.monitorings} aria-label={localized(":count monitorings", { count: formatNumber(dashboard.summary.total) }, data.locale, data.messages)}>
                        <span class="text-xs text-wg-text-muted">{text("All monitorings")}</span>
                        <span class="font-mono text-lg font-semibold leading-none tabular-nums text-wg-text">{formatNumber(dashboard.summary.total)}</span>
                    </a>
                    <a class="wg-inset flex min-h-14 flex-col justify-center gap-1 px-3 py-2 no-underline transition-colors hover:border-wg-focus focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus motion-reduce:transition-none" href={appRoutes.monitorings}>
                        <span class="text-xs text-wg-text-muted">{text("Working")}</span>
                        <span class={`font-mono text-lg font-semibold leading-none tabular-nums ${countTone(dashboard.summary.healthy)}`}>{formatNumber(dashboard.summary.healthy)}</span>
                    </a>
                    <a class="wg-inset flex min-h-14 flex-col justify-center gap-1 px-3 py-2 no-underline transition-colors hover:border-wg-focus focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus motion-reduce:transition-none" href={statusHref("attention")}>
                        <span class="text-xs text-wg-text-muted">{text("Needs a check")}</span>
                        <span class={`font-mono text-lg font-semibold leading-none tabular-nums ${countTone(dashboard.summary.unknown)}`}>{formatNumber(dashboard.summary.unknown)}</span>
                    </a>
                    <a class="wg-inset flex min-h-14 flex-col justify-center gap-1 px-3 py-2 no-underline transition-colors hover:border-wg-focus focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus motion-reduce:transition-none" href={statusHref("paused")}>
                        <span class="text-xs text-wg-text-muted">{text("Paused")}</span>
                        <span class={`font-mono text-lg font-semibold leading-none tabular-nums ${countTone(dashboard.summary.paused)}`}>{formatNumber(dashboard.summary.paused)}</span>
                    </a>
                    <a class="wg-inset flex min-h-14 flex-col justify-center gap-1 px-3 py-2 no-underline transition-colors hover:border-wg-focus focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-wg-focus motion-reduce:transition-none" href={statusHref("maintenance")}>
                        <span class="text-xs text-wg-text-muted">{text("Maintenance")}</span>
                        <span class={`font-mono text-lg font-semibold leading-none tabular-nums ${countTone(dashboard.summary.maintenance)}`}>{formatNumber(dashboard.summary.maintenance)}</span>
                    </a>
                </nav>
            </section>

            <section class="wg-panel mb-5 overflow-hidden" aria-labelledby="attention-heading">
                <div class="flex items-baseline justify-between gap-3 px-5 py-4">
                    <h2 id="attention-heading" class="m-0 text-base font-semibold">{text("Needs attention")}</h2>
                    {#if attentionRows.length > 8 && !showAllAttention}<Button class="h-auto min-h-9 shrink-0 p-0 text-sm! font-normal whitespace-nowrap" variant="quiet" type="button" onclick={() => (showAllAttention = true)}>{text("View all")} ({formatNumber(attentionRows.length)})</Button>{/if}
                </div>
                {#if attentionRows.length === 0}
                    <p class="m-0 border-t border-wg-border px-5 py-3 text-sm text-wg-text-muted">{text("No websites need attention.")}</p>
                {:else}
                    <ul class="m-0 divide-y divide-wg-border border-t border-wg-border p-0">
                        {#each visibleAttentionRows as item (`${item.type}-${item.href}`)}
                            <li>
                                <a class="group grid min-h-14 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 px-5 py-3 text-sm text-wg-text no-underline transition-colors hover:bg-wg-surface-muted focus-visible:outline-2 focus-visible:outline-wg-focus motion-reduce:transition-none" href={item.href}>
                                    {#if isCritical(item)}<CircleXIcon class="size-4 shrink-0 text-wg-status-down-foreground" aria-hidden="true" />{:else}<TriangleAlertIcon class="size-4 shrink-0 text-wg-status-degraded-foreground" aria-hidden="true" />{/if}
                                    <span class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                                        <span class="min-w-0 truncate font-medium">{item.monitoring_name ?? text("Notification deliveries")}</span>
                                        <span class={`text-xs font-medium sm:whitespace-nowrap ${isCritical(item) ? "text-wg-status-down-foreground" : "text-wg-status-degraded-foreground"}`}>{attentionReason(item)}</span>
                                    </span>
                                    <ChevronRightIcon class="size-4 shrink-0 text-wg-text-muted transition-colors group-hover:text-wg-text motion-reduce:transition-none" aria-hidden="true" />
                                </a>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </section>

            <div class="grid min-w-0 gap-4 xl:grid-cols-3">
                <section class="wg-panel min-w-0 overflow-hidden xl:col-span-2" aria-labelledby="availability-heading">
                    <h2 id="availability-heading" class="m-0 border-b border-wg-border px-5 py-4 text-base font-semibold">{text("7-day availability")}</h2>
                    <div class="p-5">
                            <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3">
                                <div class="flex h-20 flex-col justify-between text-right text-xs text-wg-text-muted tabular-nums" aria-hidden="true"><span>{formatPercentage(100, 0)}</span><span>{formatPercentage(trendFloor, 0)}</span></div>
                                <svg class="block h-20 w-full text-wg-accent" viewBox="0 0 700 80" preserveAspectRatio="none" role="img" aria-label={text("Availability across the last 7 days")}>
                                    <defs><linearGradient id="dashboard-availability-area" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="currentColor" stop-opacity="0.12" /><stop offset="100%" stop-color="currentColor" stop-opacity="0" /></linearGradient></defs>
                                    <path d={trendAreaPath} fill="url(#dashboard-availability-area)" aria-hidden="true" />
                                    <line x1="0" y1="8" x2="700" y2="8" class="stroke-wg-border" vector-effect="non-scaling-stroke" />
                                    <line x1="0" y1="72" x2="700" y2="72" class="stroke-wg-border" vector-effect="non-scaling-stroke" />
                                    <path d={trendPath} class="fill-none stroke-wg-accent stroke-2" vector-effect="non-scaling-stroke" />
                                    {#each dashboard.trend as point, index (`${point.date}-${index}`)}
                                        {#if point.uptime_percentage !== null}
                                            {#if index === latestTrendIndex}<path d={trendMarker(index, point.uptime_percentage)} class="fill-none stroke-wg-accent stroke-[9]" stroke-linecap="round" vector-effect="non-scaling-stroke" aria-hidden="true" /><path d={trendMarker(index, point.uptime_percentage)} class="fill-none stroke-wg-surface stroke-[4]" stroke-linecap="round" vector-effect="non-scaling-stroke" aria-hidden="true" />
                                            {:else}<path d={trendMarker(index, point.uptime_percentage)} class="fill-none stroke-wg-accent stroke-[6]" stroke-linecap="round" vector-effect="non-scaling-stroke" aria-hidden="true" />{/if}
                                        {/if}
                                    {/each}
                                </svg>
                                <ol class="col-start-2 m-0 grid list-none grid-cols-7 p-0 text-center text-[9px] text-wg-text-muted min-[360px]:text-[10px] sm:text-xs">
                                    {#each dashboard.trend as point (`${point.date}-label`)}<li class="min-w-0">{point.label}<span class="block font-medium text-wg-text tabular-nums">{point.uptime_percentage === null ? "—" : formatPercentage(Math.floor(point.uptime_percentage * 10) / 10, point.uptime_percentage === 100 ? 0 : 1)}</span></li>{/each}
                                </ol>
                            </div>
                    </div>
                </section>

                <section class="wg-panel min-w-0 overflow-hidden" aria-labelledby="maintenance-heading">
                    <h2 id="maintenance-heading" class="m-0 border-b border-wg-border px-5 py-4 text-base font-semibold">{text("Upcoming maintenance")}</h2>
                    <div class="grid content-start gap-5 px-5 pb-5 pt-1">
                        {#if dashboard.maintenance.length === 0}
                            <p class="m-0 pt-4 text-sm text-wg-text-muted">{text("No maintenance windows are scheduled.")}</p>
                        {:else}
                            <ul class="m-0 divide-y divide-wg-border p-0">
                                {#each dashboard.maintenance.slice(0, 4) as maintenance (`${maintenance.monitoring_id}-${maintenance.starts_at}`)}
                                    <li><a class="block py-2 text-wg-text no-underline hover:bg-wg-surface-muted" href={`/monitorings/${maintenance.monitoring_id}`}><span class="block font-medium">{maintenance.monitoring_name}</span><span class="mt-1 block text-xs text-wg-text-muted">{maintenance.status === "active" ? text("Active") : text("Upcoming")} · {formatDateTime(maintenance.starts_at, "—")}</span></a></li>
                                {/each}
                            </ul>
                        {/if}

                        {#if dashboard.on_call.on_call_now.length > 0 || dashboard.on_call.my_next_shift}
                            <section class="border-t border-wg-border pt-4" aria-labelledby="on-call-heading">
                                <h3 id="on-call-heading" class="mb-2 text-sm font-semibold">{text("On call")}</h3>
                            {#if dashboard.on_call.on_call_now.length > 0}
                                <ul class="m-0 divide-y divide-wg-border p-0">
                                    {#each dashboard.on_call.on_call_now.slice(0, 3) as shift (`${shift.schedule_id}-${shift.user_id}`)}
                                        <li><a class="block py-2 text-sm text-wg-text no-underline hover:bg-wg-surface-muted" href={`/teams/${shift.team_id}`}><span class="font-medium">{shift.team_name} · {shift.user_name}</span><span class="ml-2 text-xs text-wg-text-muted">{shift.schedule_name}</span></a></li>
                                    {/each}
                                </ul>
                            {/if}
                            {#if dashboard.on_call.my_next_shift}
                                <a class="mt-2 block border-t border-wg-border py-2 text-sm text-wg-text no-underline hover:bg-wg-surface-muted" href={`/teams/${dashboard.on_call.my_next_shift.team_id}`}><span class="font-medium">{text("My next shift")} · {dashboard.on_call.my_next_shift.team_name} · {dashboard.on_call.my_next_shift.schedule_name}</span><span class="mt-1 block text-xs text-wg-text-muted">{formatDateTime(dashboard.on_call.my_next_shift.starts_at, "—")} – {formatDateTime(dashboard.on_call.my_next_shift.ends_at, "—")}</span></a>
                            {/if}
                            </section>
                        {/if}
                    </div>
                </section>

                <section class="wg-panel min-w-0 overflow-hidden xl:col-span-3" aria-labelledby="recent-incidents-heading">
                    <h2 id="recent-incidents-heading" class="m-0 border-b border-wg-border px-5 py-4 text-base font-semibold">{text("Recent incidents")}</h2>
                    {#if dashboard.recent_incidents.length === 0}
                        <p class="m-0 p-5 text-sm text-wg-text-muted">{text("No recent incidents.")}</p>
                    {:else}
                        <ul class="m-0 divide-y divide-wg-border p-0">
                            {#each dashboard.recent_incidents as incident (`${incident.id}`)}
                                <li><a class="grid min-h-12 gap-1 px-5 py-2.5 text-wg-text no-underline hover:bg-wg-surface-muted sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:gap-4" href={`/incidents/${encodeURIComponent(incident.id)}`}><span class="min-w-0 truncate font-medium">{incident.monitoring_name ?? text("Monitoring")}</span><span class="text-xs text-wg-text-muted">{incident.resolved ? text("Resolved") : text("Open incident")} · {formatDateTime(incident.down_at, "—")}</span></a></li>
                            {/each}
                        </ul>
                    {/if}
                </section>
            </div>
        {/if}
    {/if}
</PageContainer>

<Dialog bind:open={createOpen} onclose={handleCreateDialogClose} title={createdMonitoring ? (createdMonitoring.lifecycle_status === "active" ? "Website monitoring started" : "Website saved") : "Add your website"} description={createdMonitoring ? (createdMonitoring.lifecycle_status === "active" ? "WebGuard is checking your website. The first results may take a few minutes." : "Monitoring is paused. Start it from the website details page to receive checks.") : "Enter a website address to start a standard availability check."} size="wide">
    {#if createdMonitoring}
        {@const createdMonitoringId = createdMonitoring.id}
        {@const createdLifecycleStatus = createdMonitoring.lifecycle_status}
        <div class="grid gap-5">
            <Card title={createdMonitoring.name} description={createdLifecycleStatus === "active" ? "WebGuard is monitoring this website." : "Monitoring is paused. Start it from the website details page to receive checks."}>
                {#snippet actions()}<StatusBadge tone={createdLifecycleStatus === "active" ? "healthy" : "paused"} label={createdLifecycleStatus === "active" ? "Monitoring is active" : "Paused"} />{/snippet}
            </Card>
            <div class="flex flex-wrap justify-end gap-3">
                <Button variant="secondary" type="button" onclick={finishCreate}>Done</Button>
                <Button type="button" onclick={() => goto(`/monitorings/${createdMonitoringId}`)}>View website details</Button>
            </div>
        </div>
    {:else if createForm}
        <MonitoringForm options={createForm} action="/api/monitorings" method="POST" presentation="first-website" onSuccess={handleCreateSuccess} onCancel={() => (createOpen = false)} />
    {/if}
</Dialog>
