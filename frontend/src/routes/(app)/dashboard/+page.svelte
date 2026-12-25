<script lang="ts">
    import PageContainer from "#lib/components/PageContainer.svelte";
    import PageHeader from "#lib/components/PageHeader.svelte";
    import { Button as LinkButton } from "#lib/components/ui/button/index.ts";
    import * as Empty from "#lib/components/ui/empty/index.ts";
    import { Card as Surface } from "#lib/components/ui/card/index.ts";
    import { Field, FieldLabel } from "#lib/components/ui/field/index.ts";
    import { Alert } from "#lib/components/ui/alert/index.ts";
    import { goto, invalidateAll } from "$app/navigation";
    import { FirstPartyApiError, requestFirstPartyApi } from "#lib/api/client.ts";
    import { appRoutes } from "#lib/routes.ts";
    import { formatDateTime, formatNumber } from "#lib/i18n/format.ts";
    import { translate, type TranslationMessages } from "#lib/i18n/localize.ts";
    import Button from "#lib/components/Button.svelte";
    import Card from "#lib/components/Card.svelte";
    import Dialog from "#lib/components/Dialog.svelte";
    import EmptyState from "#lib/components/EmptyState.svelte";
    import Input from "#lib/components/Input.svelte";
    import FirstRunOnboarding from "#lib/components/FirstRunOnboarding.svelte";
    import MonitoringForm from "#lib/components/MonitoringForm.svelte";
    import Pagination from "#lib/components/Pagination.svelte";
    import StatusBadge from "#lib/components/StatusBadge.svelte";
    import type { DashboardResponse, DashboardService, MonitoringFormOptions, MonitoringMutationResult } from "#lib/api/monitoring.ts";
    import type { FirstPartySession } from "#lib/api/models.ts";

    interface Props {
        data: {
            locale: string;
            messages: TranslationMessages;
            streamed: { dashboard: Promise<DashboardResponse | null> };
            session: FirstPartySession;
        };
    }

    let { data }: Props = $props();
    let dashboardResponse = $state<DashboardResponse | null>(null);
    const dashboard = $derived(dashboardResponse?.data ?? null);
    let dashboardLoadFailed = $state(false);
    let serviceQuery = $state("");
    let activeFilter = $state<"all" | "attention" | "maintenance" | "paused">("all");
    let createOpen = $state(false);
    let createForm = $state<MonitoringFormOptions | null>(null);
    let createdMonitoring = $state<MonitoringMutationResult | null>(null);
    let createLoading = $state(false);
    let createError = $state("");
    const pagination = $derived(dashboardResponse?.meta.service_pagination ?? { current_page: 1, last_page: 1, total: 0, from: null, to: null });
    const services = $derived(dashboard?.services.filter((service) => matchesService(service, serviceQuery, activeFilter)) ?? []);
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

    function matchesService(service: DashboardService, query: string, filter: typeof activeFilter): boolean {
        const normalizedQuery = query.trim().toLocaleLowerCase();
        const queryMatches = normalizedQuery === "" || `${service.name} ${service.target} ${service.group}`.toLocaleLowerCase().includes(normalizedQuery);
        const filterMatches = filter === "all"
            || (filter === "attention" && ["down", "unknown"].includes(service.status))
            || service.status === filter;

        return queryMatches && filterMatches;
    }

    function statusTone(status: string): "healthy" | "degraded" | "danger" | "neutral" | "paused" {
        if (status === "up") return "healthy";
        if (status === "down") return "danger";
        if (status === "unknown") return "degraded";
        if (status === "paused") return "paused";

        return "neutral";
    }

    function statusLabel(status: string): string {
        return status === "up" ? "Working"
            : status === "down" ? "Down"
                : status === "unknown" ? "Needs a check"
                    : status === "paused" ? "Paused"
                        : status === "maintenance" ? "Maintenance"
                            : status;
    }

    function healthTone(): "healthy" | "degraded" | "danger" | "neutral" {
        if (dashboard === null) return "neutral";
        if (dashboard.summary.down > 0) return "danger";
        if (dashboard.summary.unknown > 0) return "degraded";
        if (dashboard.summary.healthy > 0) return "healthy";

        return "neutral";
    }

    function healthBadgeLabel(): string {
        if (dashboard === null) return "Loading";
        if (dashboard.summary.down > 0) return "Action needed";
        if (dashboard.summary.unknown > 0) return "Needs a check";
        if (dashboard.summary.healthy > 0) return "Working";
        if (dashboard.summary.maintenance > 0) return "Maintenance";

        return "Paused";
    }

    function statusDotClass(status: string): string {
        if (status === "up") return "bg-wg-status-up-solid";
        if (status === "down") return "bg-wg-status-down-solid";
        if (status === "unknown") return "bg-wg-status-degraded-solid";
        if (status === "maintenance") return "bg-wg-status-maintenance-foreground";

        return "bg-wg-status-no-data-solid";
    }

    function attentionStatusLabel(type: string): string {
        if (type === "down" || type === "incident") return "Website is down";
        if (type === "delivery") return "Notification delivery issue";

        return "No recent check";
    }

    function attentionTone(type: string): "danger" | "degraded" {
        return type === "down" || type === "incident" ? "danger" : "degraded";
    }

    function dateTime(value: string | null): string {
        if (value === null) return "Not checked yet";

        return formatDateTime(value, "—");
    }

    function paginationHref(page: number): string {
        return page === 1 ? appRoutes.dashboard : `${appRoutes.dashboard}?service_page=${page}`;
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
            createError = exception instanceof FirstPartyApiError ? exception.message : "The monitoring form could not be loaded.";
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
        if (createdMonitoring) {
            void finishCreate();
        }
    }
</script>

<svelte:head><title>Dashboard | WebGuard</title></svelte:head>

<PageContainer width="wide">
    <PageHeader title="Monitoring overview" description="Check which websites are working, which need attention, and when they were last checked.">
        {#snippet actions()}
            <div class="flex flex-wrap gap-2 sm:justify-end">
                {#if dashboard?.capabilities.can_create_monitoring && dashboard.summary.total > 0 && !onboardingVisible}<Button class="min-h-9" type="button" loading={createLoading} onclick={openCreateModal}>Add your website</Button>{/if}
                {#if dashboard?.capabilities.can_manage_maintenance}<LinkButton variant="outline" href={appRoutes.maintenance}>{translate("Schedule maintenance", data.locale, data.messages)}</LinkButton>{/if}
                <LinkButton variant="outline" href={appRoutes.statusPages}>{translate("Post a status update", data.locale, data.messages)}</LinkButton>
                <LinkButton variant="outline" href={appRoutes.incidents}>{translate("Review incidents", data.locale, data.messages)}</LinkButton>
                <LinkButton variant="outline" href={appRoutes.profile}>{translate("Connect an AI assistant", data.locale, data.messages)}</LinkButton>
            </div>
        {/snippet}
    </PageHeader>

    {#if createError}<Alert variant="destructive" class="mb-6 text-sm font-bold">{createError}</Alert>{/if}

    {#if dashboard === null}
        <Surface as="section" class="p-6 text-sm text-wg-text-muted" aria-busy={!dashboardLoadFailed}>
            <Alert variant="inline" role={dashboardLoadFailed ? "alert" : "status"} aria-live="polite">
                {dashboardLoadFailed ? "Dashboard data could not be loaded. Refresh to try again." : "Loading your website health and recent activity…"}
            </Alert>
        </Surface>
    {:else}
    {#if onboardingVisible}
        <FirstRunOnboarding
            onboarding={data.session.user.onboarding}
            hasActiveMonitoring={dashboard.summary.total > dashboard.summary.paused}
            firstMonitoringId={dashboard.services[0]?.id ?? null}
            onAddWebsite={openCreateModal}
        />
    {/if}

    {#if dashboard.summary.total === 0}
        {#if !onboardingVisible}
            <EmptyState title="No websites yet" description="Add your website and WebGuard will check it automatically.">
                {#snippet action()}<Button type="button" loading={createLoading} onclick={openCreateModal}>Add your website</Button>{/snippet}
            </EmptyState>
        {/if}
    {:else}
        <section class="mb-5 flex flex-wrap items-center gap-x-5 gap-y-2 border-y border-wg-border py-3" aria-label="Website health">
            <StatusBadge tone={healthTone()} label={healthBadgeLabel()} />
            <p class="m-0 text-sm text-wg-text-muted" aria-live="polite">{formatNumber(dashboard.summary.total)} websites</p>
            <dl class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                <div class="inline-flex gap-1"><dt class="text-wg-text-muted">Working</dt><dd class="font-semibold tabular-nums">{formatNumber(dashboard.summary.healthy)}</dd></div>
                <div class="inline-flex gap-1"><dt class="text-wg-text-muted">Down</dt><dd class={`font-semibold tabular-nums ${dashboard.summary.down > 0 ? "text-wg-status-down-foreground" : ""}`}>{formatNumber(dashboard.summary.down)}</dd></div>
                <div class="inline-flex gap-1"><dt class="text-wg-text-muted">Needs a check</dt><dd class={`font-semibold tabular-nums ${dashboard.summary.unknown > 0 ? "text-wg-status-degraded-foreground" : ""}`}>{formatNumber(dashboard.summary.unknown)}</dd></div>
                <div class="inline-flex gap-1"><dt class="text-wg-text-muted">Paused</dt><dd class="font-semibold tabular-nums">{formatNumber(dashboard.summary.paused)}</dd></div>
                <div class="inline-flex gap-1"><dt class="text-wg-text-muted">Maintenance</dt><dd class="font-semibold tabular-nums">{formatNumber(dashboard.summary.maintenance)}</dd></div>
            </dl>
        </section>

        <section class="mb-5" aria-labelledby="attention-heading">
            <h2 id="attention-heading" class="mb-2 text-base font-semibold">Needs attention</h2>
            {#if dashboard.attention.length === 0}
                <p class="m-0 text-sm text-wg-text-muted">No websites need attention.</p>
            {:else}
                <ul class="m-0 grid list-none divide-y divide-wg-border border-y border-wg-border p-0">
                    {#each dashboard.attention as item}
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            {#if item.monitoring_id}<a class="font-medium text-wg-text underline-offset-4 hover:underline" href={`/monitorings/${item.monitoring_id}`}>{item.monitoring_name ?? "Website"}<span class="text-wg-text-muted"> · {item.monitoring_target}</span></a>
                            {:else}<span class="font-medium">{formatNumber(item.count ?? 0)} notification deliveries</span>{/if}
                            <StatusBadge tone={attentionTone(item.type)} label={attentionStatusLabel(item.type)} />
                        </li>
                    {/each}
                </ul>
            {/if}
        </section>

        <section aria-labelledby="services-heading">
            <div class="mb-3">
                <h2 id="services-heading" class="m-0 text-lg font-semibold">Your websites</h2>
                <p class="mt-1 text-sm text-wg-text-muted">Current status and last check for each website.</p>
            </div>
            <div class="mb-3 flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <Field class="min-w-0 lg:w-80">
                    <FieldLabel for="dashboard-website-search">Search websites</FieldLabel>
                    <Input id="dashboard-website-search" bind:value={serviceQuery} type="search" placeholder="Search by name or address" />
                </Field>
                <div class="flex flex-wrap gap-2" role="group" aria-label="Website status filters">
                    {#each [["all", "All"], ["attention", "Needs attention"], ["maintenance", "Maintenance"], ["paused", "Paused"]] as [filter, label]}
                        <Button class={`min-h-9 rounded-full px-3 py-1 text-sm ${activeFilter === filter ? "" : "border-wg-border bg-wg-surface text-wg-text hover:bg-wg-surface-muted"}`} variant={activeFilter === filter ? "primary" : "secondary"} aria-pressed={activeFilter === filter} type="button" onclick={() => (activeFilter = filter as typeof activeFilter)}>{label}</Button>
                    {/each}
                </div>
            </div>
                <p class="sr-only" role="status" aria-live="polite">{formatNumber(services.length)} websites shown</p>
                {#if services.length === 0}
                    <Empty.Root class="items-start border-y border-wg-border p-3 text-left [text-wrap:wrap]"><Empty.Description class="text-sm text-wg-text-muted">No websites match your search or filters.</Empty.Description></Empty.Root>
                {:else}
                    <div class="divide-y divide-wg-border border-y border-wg-border">
                        <div class="hidden grid-cols-[minmax(12rem,1.3fr)_minmax(8rem,1fr)_7rem_12rem] items-center gap-4 py-2 text-xs font-medium text-wg-text-muted sm:grid" aria-hidden="true"><span>Website</span><span>Status</span><span class="text-right">{translate("Response", data.locale, data.messages)}</span><span class="whitespace-nowrap text-right">{translate("Last check", data.locale, data.messages)}</span></div>
                        {#each services as service (service.id)}
                            <a class="grid min-h-0 grid-cols-1 items-center gap-2 px-0 py-3 text-base leading-normal text-wg-text no-underline transition-colors hover:bg-wg-surface-muted sm:grid-cols-[minmax(12rem,1.3fr)_minmax(8rem,1fr)_7rem_12rem] sm:gap-4" href={`/monitorings/${service.id}`}>
                                <div class="min-w-0">
                                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                                        <span class={`size-2.5 shrink-0 rounded-full ${statusDotClass(service.status)}`} aria-hidden="true"></span>
                                        <span class="sr-only">Current status: {statusLabel(service.status)}</span>
                                        <h3 class="truncate text-base font-bold">{service.name}</h3>
                                        <StatusBadge class="sm:hidden" tone={statusTone(service.status)} label={statusLabel(service.status)} />
                                        {#if service.open_incident}<StatusBadge tone="danger" label="Incident" />{/if}
                                    </div>
                                    <p class="mt-1 truncate text-sm text-wg-text-muted">{service.target} · {service.group}</p>
                                </div>
                                <div class="hidden min-w-0 sm:block"><StatusBadge tone={statusTone(service.status)} label={statusLabel(service.status)} /></div>
                                <div class="grid grid-cols-2 gap-2 sm:contents">
                                    <div class="text-sm tabular-nums text-wg-text sm:text-right"><span class="mr-1 text-xs text-wg-text-muted sm:hidden">{translate("Response", data.locale, data.messages)}</span>{service.response_time_ms === null ? "—" : `${formatNumber(Math.round(service.response_time_ms))} ms`}</div>
                                    <div class="whitespace-nowrap text-right text-sm tabular-nums text-wg-text-muted"><span class="mr-1 text-xs sm:hidden">{translate("Last check", data.locale, data.messages)}</span><span class="sm:hidden">{service.last_checked_at ? formatDateTime(service.last_checked_at, "—", { hour: "2-digit", minute: "2-digit" }) : "—"}</span><span class="hidden sm:inline">{dateTime(service.last_checked_at)}</span></div>
                                </div>
                            </a>
                        {/each}
                    </div>
                {/if}
                <div class="mt-4"><Pagination page={pagination.current_page} pages={pagination.last_page} href={paginationHref} /></div>
        </section>

        {#if dashboard.on_call.on_call_now.length > 0 || dashboard.on_call.my_next_shift}
            <section class="mt-6">
                <Card title={translate("On call", data.locale, data.messages)} description={translate("Current coverage across your teams", data.locale, data.messages)}>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <section aria-labelledby="on-call-now-heading">
                            <h2 id="on-call-now-heading" class="text-sm font-semibold">{translate("On call now", data.locale, data.messages)}</h2>
                            {#if dashboard.on_call.on_call_now.length === 0}<p class="mt-2 text-sm text-wg-text-muted">{translate("No active on-call shifts", data.locale, data.messages)}</p>
                            {:else}<ul class="mt-2 grid gap-2 p-0">{#each dashboard.on_call.on_call_now as shift (`${shift.schedule_id}-${shift.user_id}`)}<li class="list-none rounded-lg border border-wg-border px-3 py-2"><p class="m-0 font-medium">{shift.user_name}</p><p class="mt-1 text-sm text-wg-text-muted">{shift.team_name} · {shift.schedule_name}</p></li>{/each}</ul>{/if}
                        </section>
                        <section aria-labelledby="my-next-shift-heading">
                            <h2 id="my-next-shift-heading" class="text-sm font-semibold">{translate("My next shift", data.locale, data.messages)}</h2>
                            {#if dashboard.on_call.my_next_shift}<LinkButton variant="link" class="mt-2 min-h-0 border-0 p-0 text-left" href={`/teams/${dashboard.on_call.my_next_shift.team_id}`}><span>{dashboard.on_call.my_next_shift.team_name} · {dashboard.on_call.my_next_shift.schedule_name}</span></LinkButton><p class="mt-1 text-sm text-wg-text-muted">{formatDateTime(dashboard.on_call.my_next_shift.starts_at, "—")} – {formatDateTime(dashboard.on_call.my_next_shift.ends_at, "—")}</p>
                            {:else}<p class="mt-2 text-sm text-wg-text-muted">{translate("No upcoming shifts assigned", data.locale, data.messages)}</p>{/if}
                        </section>
                    </div>
                </Card>
            </section>
        {/if}

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section aria-labelledby="maintenance-heading">
            <h2 id="maintenance-heading" class="m-0 text-lg font-semibold">Maintenance</h2>
            <p class="mt-1 text-sm text-wg-text-muted">Scheduled and active maintenance windows.</p>
                {#if dashboard.maintenance.length === 0}
                    <p class="m-0 border-y border-wg-border py-3 text-sm text-wg-text-muted">No maintenance windows are scheduled.</p>
                {:else}
                    <ul class="m-0 mt-3 divide-y divide-wg-border border-y border-wg-border p-0">
                        {#each dashboard.maintenance as maintenance}
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div><p class="m-0 font-semibold">{maintenance.monitoring_name}</p><p class="mt-1 text-sm text-wg-text-muted">{translate("Starts", data.locale, data.messages)} {dateTime(maintenance.starts_at)}</p></div>
                                <StatusBadge tone="neutral" label={maintenance.status === "active" ? "Active" : "Upcoming"} />
                            </li>
                        {/each}
                    </ul>
                {/if}
        </section>
        <section aria-labelledby="recent-incidents-heading">
            <h2 id="recent-incidents-heading" class="m-0 text-lg font-semibold">Recent incidents</h2>
            <p class="mt-1 text-sm text-wg-text-muted">Latest incidents for monitorings you can access.</p>
            {#if dashboard.recent_incidents.length === 0}
                <p class="m-0 border-y border-wg-border py-3 text-sm text-wg-text-muted">No recent incidents.</p>
            {:else}
                <ul class="m-0 mt-3 divide-y divide-wg-border border-y border-wg-border p-0">
                    {#each dashboard.recent_incidents as incident}
                        <li class="list-none">
                            {#if incident.monitoring_id}<a class="block py-3 text-wg-text no-underline hover:bg-wg-surface-muted" href={`/incidents/${encodeURIComponent(incident.id)}`}><p class="m-0 font-semibold">{incident.monitoring_name ?? "Monitoring"}</p><p class="mt-1 text-sm text-wg-text-muted">{translate("Started", data.locale, data.messages)} {dateTime(incident.down_at)} · {translate(incident.resolved ? "Resolved incident" : "Open incident", data.locale, data.messages)}</p></a>
                            {:else}<div class="py-3"><p class="m-0 font-semibold">{incident.monitoring_name ?? "Monitoring"}</p><p class="mt-1 text-sm text-wg-text-muted">{translate("Started", data.locale, data.messages)} {dateTime(incident.down_at)} · {translate(incident.resolved ? "Resolved incident" : "Open incident", data.locale, data.messages)}</p></div>{/if}
                        </li>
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
